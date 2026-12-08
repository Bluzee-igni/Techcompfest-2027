<?php

namespace App\Services\Recommendation;

use App\Models\ComfortProfile;
use App\Models\RecommendationInteraction;
use App\Models\User;
use App\Models\UserAdaptiveWeight;
use App\Models\V2Product;
use App\Services\Catalog\CatalogAttributeNormalizer;
use Illuminate\Support\Facades\DB;

class PreferenceAdaptationService
{
    private const TRACKED_ATTRIBUTE_TYPES = [
        'material',
        'color_family',
        'pattern',
        'fit_type',
        'outfit_type',
    ];

    public function __construct(
        protected CatalogAttributeNormalizer $catalogNormalizer
    ) {}

    /**
     * Record a user interaction (selected, replaced, rejected, liked, disliked) and
     * atomically update bounded adaptive weights without touching comfort_profiles or hard filters.
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *     interaction: RecommendationInteraction,
     *     updated_weights: list<array{attribute_type: string, attribute_value: string, weight: float, positive_count: int, negative_count: int, consecutive_negative_count: int}>
     * }
     */
    public function recordInteraction(User $user, array $payload): array
    {
        $catalogVersion = (string) ($payload['catalog_version'] ?? 'v2');
        $type = (string) $payload['interaction_type'];
        $itemIdentifier = (string) $payload['item_identifier'];
        $replacementIdentifier = isset($payload['replacement_item_identifier'])
            ? (string) $payload['replacement_item_identifier']
            : null;
        $outfitType = isset($payload['outfit_type']) ? (string) $payload['outfit_type'] : null;

        $sourceSnapshot = $this->resolveAttributeSnapshot(
            $catalogVersion,
            $itemIdentifier,
            $payload['attribute_snapshot'] ?? null,
            $outfitType
        );

        $replacementSnapshot = ($type === 'replaced' && $replacementIdentifier !== null)
            ? $this->resolveAttributeSnapshot(
                $catalogVersion,
                $replacementIdentifier,
                $payload['replacement_attribute_snapshot'] ?? null,
                $outfitType
            )
            : null;

        return DB::transaction(function () use (
            $user,
            $catalogVersion,
            $type,
            $payload,
            $itemIdentifier,
            $replacementIdentifier,
            $outfitType,
            $sourceSnapshot,
            $replacementSnapshot
        ): array {
            $interaction = RecommendationInteraction::create([
                'user_id' => $user->id,
                'catalog_version' => $catalogVersion,
                'interaction_type' => $type,
                'outfit_id' => $payload['outfit_id'] ?? null,
                'item_identifier' => $itemIdentifier,
                'replacement_item_identifier' => $replacementIdentifier,
                'outfit_type' => $outfitType,
                'context_snapshot' => $payload['context_snapshot'] ?? null,
                'attribute_snapshot' => $sourceSnapshot,
                'replacement_attribute_snapshot' => $replacementSnapshot,
            ]);

            $deltas = config('recommendation.adaptive_weights.deltas', [
                'selected' => 0.50,
                'liked' => 0.75,
                'replaced_source' => -0.50,
                'replaced_target' => 0.50,
                'rejected' => -0.50,
                'disliked' => -0.75,
            ]);

            $updatedWeights = [];

            if ($type === 'replaced') {
                $updatedWeights = array_merge(
                    $updatedWeights,
                    $this->applySnapshotDelta($user, $sourceSnapshot, (float) ($deltas['replaced_source'] ?? -0.50))
                );
                if ($replacementSnapshot !== null) {
                    $updatedWeights = array_merge(
                        $updatedWeights,
                        $this->applySnapshotDelta($user, $replacementSnapshot, (float) ($deltas['replaced_target'] ?? 0.50))
                    );
                }
            } else {
                $delta = (float) ($deltas[$type] ?? 0.0);
                if ($delta !== 0.0) {
                    $updatedWeights = $this->applySnapshotDelta($user, $sourceSnapshot, $delta);
                }
            }

            return [
                'interaction' => $interaction,
                'updated_weights' => $updatedWeights,
            ];
        });
    }

    /**
     * Preload all adaptive weights for a user in a single query (avoids N+1 in ranking loop).
     *
     * @return array<string, float> Keyed by "{attribute_type}:{attribute_value}"
     */
    public function loadUserWeightMap(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $rows = UserAdaptiveWeight::where('user_id', $user->id)
            ->get(['attribute_type', 'attribute_value', 'weight']);

        $map = [];
        foreach ($rows as $row) {
            $key = strtolower($row->attribute_type).':'.strtolower($row->attribute_value);
            $map[$key] = (float) $row->weight;
        }

        return $map;
    }

    /**
     * Compute bounded adaptive contribution for a single product using normalized attributes.
     * Explicit user preferences ALWAYS override conflicting negative adaptive weights.
     *
     * @param  array<string, mixed>  $normalizedAttributes
     * @param  array<string, float>  $weightMap
     * @return array{score: float, signals: list<array{attribute_type: string, attribute_value: string, weight: float}>}
     */
    public function scoreProduct(
        array $normalizedAttributes,
        ?ComfortProfile $profile,
        array $weightMap
    ): array {
        if (empty($weightMap)) {
            return ['score' => 0.0, 'signals' => []];
        }

        $explicitPreferred = [
            'material' => array_map('strtolower', $profile?->preferred_materials ?? []),
            'color_family' => array_map('strtolower', $profile?->preferred_colors ?? []),
            'fit_type' => array_map('strtolower', $profile?->fit_preferences ?? []),
        ];

        $pairs = $this->extractAttributePairs($normalizedAttributes);
        $rawTotal = 0.0;
        $signals = [];

        foreach ($pairs as [$attrType, $attrVal]) {
            $key = $attrType.':'.$attrVal;
            if (! isset($weightMap[$key])) {
                continue;
            }

            $w = (float) $weightMap[$key];
            if (abs($w) < 1e-9) {
                continue;
            }

            // Explicit preference override: negative adaptive weight never overrides explicit user preference
            if ($w < 0.0 && isset($explicitPreferred[$attrType]) && in_array($attrVal, $explicitPreferred[$attrType], true)) {
                continue;
            }

            $rawTotal += $w;
            $signals[] = [
                'attribute_type' => $attrType,
                'attribute_value' => $attrVal,
                'weight' => round($w, 2),
            ];
        }

        $minContrib = (float) config('recommendation.adaptive_weights.min_product_contribution', -3.0);
        $maxContrib = (float) config('recommendation.adaptive_weights.max_product_contribution', 3.0);
        $clamped = round(max($minContrib, min($maxContrib, $rawTotal)), 4);

        return [
            'score' => $clamped,
            'signals' => $signals,
        ];
    }

    /**
     * Reset all adaptive weights for a user (manual user control per PRD AI-2).
     */
    public function resetUserWeights(User $user): int
    {
        return UserAdaptiveWeight::where('user_id', $user->id)->delete();
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<array{attribute_type: string, attribute_value: string, weight: float, positive_count: int, negative_count: int, consecutive_negative_count: int}>
     */
    protected function applySnapshotDelta(User $user, array $snapshot, float $delta): array
    {
        $minW = (float) config('recommendation.adaptive_weights.min_weight', -3.0);
        $maxW = (float) config('recommendation.adaptive_weights.max_weight', 3.0);
        $repeatThreshold = max(2, (int) config('recommendation.adaptive_weights.repeated_negative_threshold', 3));
        $repeatStep = (float) config('recommendation.adaptive_weights.repeated_negative_step', -1.0);

        $pairs = $this->extractAttributePairs($snapshot);
        $updated = [];
        $now = now();

        foreach ($pairs as [$attrType, $attrVal]) {
            $record = UserAdaptiveWeight::firstOrNew([
                'user_id' => $user->id,
                'attribute_type' => $attrType,
                'attribute_value' => $attrVal,
            ]);

            $currentWeight = (float) ($record->weight ?? 0.0);
            $posCount = (int) ($record->positive_count ?? 0);
            $negCount = (int) ($record->negative_count ?? 0);
            $consecNeg = (int) ($record->consecutive_negative_count ?? 0);

            if ($delta < 0.0) {
                $negCount++;
                $consecNeg++;
                $effectiveStep = $consecNeg >= $repeatThreshold ? min($delta, $repeatStep) : $delta;
            } else {
                $posCount++;
                // Positive interaction resets negative streak and smoothly recovers weight
                $consecNeg = 0;
                $effectiveStep = $delta;
            }

            $newWeight = round(max($minW, min($maxW, $currentWeight + $effectiveStep)), 2);

            $record->weight = $newWeight;
            $record->positive_count = $posCount;
            $record->negative_count = $negCount;
            $record->consecutive_negative_count = $consecNeg;
            $record->last_interacted_at = $now;
            $record->save();

            $updated[] = [
                'attribute_type' => $attrType,
                'attribute_value' => $attrVal,
                'weight' => $newWeight,
                'positive_count' => $posCount,
                'negative_count' => $negCount,
                'consecutive_negative_count' => $consecNeg,
            ];
        }

        return $updated;
    }

    /**
     * @param  ?array<string, mixed>  $providedSnapshot
     * @return array<string, mixed>
     */
    protected function resolveAttributeSnapshot(
        string $catalogVersion,
        string $itemIdentifier,
        ?array $providedSnapshot,
        ?string $outfitType
    ): array {
        $snapshot = is_array($providedSnapshot) ? $providedSnapshot : [];

        if (empty($snapshot) && $catalogVersion === 'v2') {
            $product = V2Product::with('sections.components')
                ->where('product_id', $itemIdentifier)
                ->first();

            if ($product !== null) {
                $norm = $this->catalogNormalizer->normalizeV2Product($product);
                $attrs = $norm['attributes'];
                $snapshot = [
                    'category' => $attrs['category'],
                    'color_families' => $attrs['color_family'],
                    'pattern' => $attrs['pattern'],
                    'fit_type' => $attrs['fit_type'],
                    'canonical_materials' => is_array($attrs['material']) ? $attrs['material'] : [],
                ];
            }
        }

        if ($outfitType !== null && ! isset($snapshot['outfit_type'])) {
            $snapshot['outfit_type'] = $outfitType;
        }

        return $snapshot;
    }

    /**
     * Extract valid, non-unknown (attribute_type, attribute_value) pairs from an attribute snapshot or normalized attributes.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{0: string, 1: string}>
     */
    protected function extractAttributePairs(array $data): array
    {
        $pairs = [];

        $materials = $data['canonical_materials'] ?? $data['material'] ?? [];
        if (is_array($materials)) {
            foreach ($materials as $m) {
                $v = $this->cleanKnown($m);
                if ($v !== null) {
                    $pairs[] = ['material', $v];
                }
            }
        }

        $colors = $data['color_families'] ?? $data['color_family'] ?? [];
        if (is_array($colors)) {
            foreach ($colors as $c) {
                $v = $this->cleanKnown($c);
                if ($v !== null) {
                    $pairs[] = ['color_family', $v];
                }
            }
        }

        foreach (['pattern', 'fit_type', 'outfit_type'] as $scalarAttr) {
            if (isset($data[$scalarAttr])) {
                $v = $this->cleanKnown($data[$scalarAttr]);
                if ($v !== null) {
                    $pairs[] = [$scalarAttr, $v];
                }
            }
        }

        // Deduplicate while keeping only tracked types
        $unique = [];
        $seen = [];
        foreach ($pairs as [$t, $v]) {
            if (! in_array($t, self::TRACKED_ATTRIBUTE_TYPES, true)) {
                continue;
            }
            $k = $t.':'.$v;
            if (! isset($seen[$k])) {
                $seen[$k] = true;
                $unique[] = [$t, $v];
            }
        }

        return $unique;
    }

    protected function cleanKnown(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $norm = strtolower(trim($value));

        return ($norm === '' || $norm === CatalogAttributeNormalizer::UNKNOWN) ? null : $norm;
    }
}
