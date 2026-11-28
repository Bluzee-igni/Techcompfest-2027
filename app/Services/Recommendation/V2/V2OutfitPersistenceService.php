<?php

namespace App\Services\Recommendation\V2;

use App\Models\Outfit;
use App\Models\User;
use App\Models\V2Product;
use App\Services\Normalization\MaterialTextNormalizer;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class V2OutfitPersistenceService
{
    private const OUTFIT_TYPE_CATEGORIES = [
        'top_bottom' => ['bottom', 'top'],
        'top_bottom_outer' => ['bottom', 'outer', 'top'],
        'one_piece' => ['one_piece'],
        'one_piece_outer' => ['one_piece', 'outer'],
        'top' => ['top'],
        'bottom' => ['bottom'],
        'outer' => ['outer'],
    ];

    public function __construct(
        protected V2EligibilityGate $eligibilityGate,
        protected V2MaterialMatcher $materialMatcher,
        protected MaterialTextNormalizer $textNormalizer
    ) {}

    /**
     * Persist a V2 outfit combination idempotently after server-side eligibility and composition verification.
     *
     * @param  array<int, string>  $productIds
     * @param  array<string, mixed>  $context
     * @param  array<int, string>  $reasons
     * @param  array<int, mixed>  $missingData
     * @return array{outfit: Outfit, created: bool}
     *
     * @throws ValidationException
     */
    public function saveOutfit(
        User $user,
        ?string $regionCode,
        string $activity,
        array $productIds,
        array $context,
        ?int $weatherSnapshotId,
        array $reasons,
        array $missingData = []
    ): array {
        $sortedProductIds = array_values(array_unique(array_map('strval', $productIds)));
        sort($sortedProductIds);

        // 0. Server-side fail-closed avoided_materials check from user's ComfortProfile
        $profile = $user->comfortProfile;
        $avoidNorm = $this->textNormalizer->normalizeList($profile?->avoided_materials ?? []);
        if (! empty($avoidNorm['unresolved_terms'])) {
            $unresolvedLabels = array_map(
                static fn (array $t): string => (string) ($t['raw_input'] ?? $t['normalized_input'] ?? ''),
                $avoidNorm['unresolved_terms']
            );
            throw ValidationException::withMessages([
                'v2_product_ids' => [
                    'Istilah avoided_materials pada profil kenyamanan tidak dapat diselesaikan secara aman ('
                    .implode(', ', $unresolvedLabels)
                    .'); outfit tidak dapat dijamin aman untuk disimpan.',
                ],
            ]);
        }

        $avoidedMaterials = $avoidNorm['effective_terms'];
        $strictExcludeAllLayers = (bool) ($profile?->strict_exclude_all_layers ?? false);

        $products = V2Product::with('sections.components')
            ->whereIn('product_id', $sortedProductIds)
            ->get()
            ->keyBy('product_id');
        if ($products->count() !== count($sortedProductIds)) {
            throw ValidationException::withMessages([
                'v2_product_ids' => ['Sebagian produk V2 tidak ditemukan di katalog.'],
            ]);
        }

        // 1. Server-side fail-closed Eligibility Gate + avoided material check (never trust client claims)
        $actualCategories = [];
        $allVerified = true;
        foreach ($sortedProductIds as $pid) {
            /** @var V2Product $product */
            $product = $products->get($pid);
            $gate = $this->eligibilityGate->evaluate($product);
            if (! $gate['eligible']) {
                throw ValidationException::withMessages([
                    'v2_product_ids' => ["Produk '{$pid}' tidak memenuhi Eligibility Gate ({$gate['status']})."],
                ]);
            }
            $matEval = $this->materialMatcher->evaluate(
                $product,
                [],
                $avoidedMaterials,
                $strictExcludeAllLayers
            );
            if ($matEval['hard_excluded']) {
                $reason = $matEval['exclude_reasons'][0] ?? 'mengandung material yang dihindari pada profil kenyamanan Anda.';
                throw ValidationException::withMessages([
                    'v2_product_ids' => ["Produk '{$pid}' ditolak: {$reason}"],
                ]);
            }
            if (! $gate['is_verified']) {
                $allVerified = false;
            }
            $actualCategories[] = (string) $product->category;
        }

        // 2. Validate category composition against outfit_type
        $outfitType = (string) ($context['outfit_type'] ?? '');
        $expectedCategories = self::OUTFIT_TYPE_CATEGORIES[$outfitType] ?? null;
        sort($actualCategories);

        if ($expectedCategories === null || $actualCategories !== $expectedCategories) {
            throw ValidationException::withMessages([
                'outfit_type' => ["Komposisi kategori produk tidak sesuai dengan outfit_type '{$outfitType}'."],
            ]);
        }

        $v2Context = [
            'outfit_type' => $outfitType,
            'mode' => (string) ($context['mode'] ?? 'browse'),
            'weather_source_type' => (string) ($context['weather_source_type'] ?? 'fallback_mild'),
            'weather_tag' => $context['weather_tag'] ?? null,
            'verification_status' => $allVerified ? 'verified_eligible' : 'valid_unverified',
        ];

        $fingerprint = hash('sha256', json_encode([
            'user_id' => $user->id,
            'product_ids' => $sortedProductIds,
            'activity' => $activity,
            'region_code' => $regionCode,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use (
            $user,
            $regionCode,
            $activity,
            $sortedProductIds,
            $weatherSnapshotId,
            $reasons,
            $missingData,
            $v2Context,
            $fingerprint
        ): array {
            $existing = Outfit::where('user_id', $user->id)
                ->where('v2_fingerprint', $fingerprint)
                ->first();

            if ($existing !== null) {
                return ['outfit' => $existing, 'created' => false];
            }

            try {
                $outfit = Outfit::create([
                    'user_id' => $user->id,
                    'catalog_version' => 'v2',
                    'region_code' => $regionCode,
                    'activity' => $activity,
                    'selected_garment_ids' => [],
                    'selected_v2_product_ids' => $sortedProductIds,
                    'weather_snapshot_id' => $weatherSnapshotId,
                    'recommendation_reasons' => $reasons,
                    'missing_data' => $missingData,
                    'v2_context' => $v2Context,
                    'v2_fingerprint' => $fingerprint,
                ]);

                return ['outfit' => $outfit, 'created' => true];
            } catch (UniqueConstraintViolationException|QueryException $e) {
                $raceExisting = Outfit::where('user_id', $user->id)
                    ->where('v2_fingerprint', $fingerprint)
                    ->first();

                if ($raceExisting !== null) {
                    return ['outfit' => $raceExisting, 'created' => false];
                }

                throw $e;
            }
        });
    }
}
