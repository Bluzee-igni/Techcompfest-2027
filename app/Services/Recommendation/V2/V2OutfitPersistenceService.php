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

    private const SLOT_SORT_ORDER = [
        'one_piece' => 1,
        'top' => 1,
        'bottom' => 2,
        'outer' => 3,
    ];

    private const ACTIVITY_LABELS = [
        'casual_outdoor' => 'Kasual Luar Ruangan',
        'campus_work' => 'Kerja / Kampus',
        'indoor_ac' => 'Ruangan Ber-AC',
        'light_exercise' => 'Olahraga Ringan',
        'formal' => 'Pertemuan Formal',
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
        $prepared = $this->validateAndPreparePayload($user, $regionCode, $activity, $productIds, $context);
        $sortedProductIds = $prepared['sorted_product_ids'];
        $v2Context = $prepared['v2_context'];
        $fingerprint = $prepared['fingerprint'];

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

    /**
     * Update an existing V2 saved outfit combination after fail-closed validation and fingerprint collision check.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws ValidationException
     */
    public function updateOutfit(User $user, Outfit $outfit, array $payload): Outfit
    {
        if (($outfit->catalog_version ?? 'v0') !== 'v2') {
            throw ValidationException::withMessages([
                'outfit' => ['Hanya kombinasi outfit katalog V2 yang mendukung Mix & Match.'],
            ]);
        }

        $regionCode = array_key_exists('region_code', $payload)
            ? ($payload['region_code'] !== null ? (string) $payload['region_code'] : null)
            : $outfit->region_code;
        $activity = (string) ($payload['activity'] ?? $outfit->activity);
        $productIds = is_array($payload['v2_product_ids'] ?? null) ? $payload['v2_product_ids'] : [];
        $existingContext = is_array($outfit->v2_context) ? $outfit->v2_context : [];

        $prepared = $this->validateAndPreparePayload(
            $user,
            $regionCode,
            $activity,
            $productIds,
            [
                'outfit_type' => $payload['outfit_type'] ?? ($existingContext['outfit_type'] ?? ''),
                'mode' => $payload['mode'] ?? ($existingContext['mode'] ?? 'personalized'),
                'weather_source_type' => $payload['weather_source_type'] ?? ($existingContext['weather_source_type'] ?? 'fallback_mild'),
                'weather_tag' => array_key_exists('weather_tag', $payload)
                    ? $payload['weather_tag']
                    : ($existingContext['weather_tag'] ?? null),
            ]
        );

        $sortedProductIds = $prepared['sorted_product_ids'];
        $v2Context = $prepared['v2_context'];
        $fingerprint = $prepared['fingerprint'];
        $reasons = array_key_exists('recommendation_reasons', $payload) && is_array($payload['recommendation_reasons'])
            ? $payload['recommendation_reasons']
            : ($outfit->recommendation_reasons ?? []);
        $missingData = array_key_exists('missing_data', $payload) && is_array($payload['missing_data'])
            ? $payload['missing_data']
            : ($outfit->missing_data ?? []);
        $weatherSnapshotId = array_key_exists('weather_snapshot_id', $payload) && $payload['weather_snapshot_id'] !== null
            ? (int) $payload['weather_snapshot_id']
            : $outfit->weather_snapshot_id;

        return DB::transaction(function () use (
            $user,
            $outfit,
            $regionCode,
            $activity,
            $sortedProductIds,
            $weatherSnapshotId,
            $reasons,
            $missingData,
            $v2Context,
            $fingerprint
        ): Outfit {
            $duplicateExists = Outfit::where('user_id', $user->id)
                ->where('v2_fingerprint', $fingerprint)
                ->where('id', '!=', $outfit->id)
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'v2_product_ids' => ['Kombinasi outfit yang persis sama sudah ada di riwayatmu.'],
                ]);
            }

            try {
                $outfit->update([
                    'region_code' => $regionCode,
                    'activity' => $activity,
                    'selected_v2_product_ids' => $sortedProductIds,
                    'weather_snapshot_id' => $weatherSnapshotId,
                    'recommendation_reasons' => $reasons,
                    'missing_data' => $missingData,
                    'v2_context' => $v2Context,
                    'v2_fingerprint' => $fingerprint,
                ]);
            } catch (UniqueConstraintViolationException|QueryException $e) {
                $raceConflict = Outfit::where('user_id', $user->id)
                    ->where('v2_fingerprint', $fingerprint)
                    ->where('id', '!=', $outfit->id)
                    ->exists();

                if ($raceConflict) {
                    throw ValidationException::withMessages([
                        'v2_product_ids' => ['Kombinasi outfit yang persis sama sudah ada di riwayatmu.'],
                    ]);
                }

                throw $e;
            }

            return $outfit->fresh() ?? $outfit;
        });
    }

    /**
     * Collect eligible, safe V2 wardrobe items from the authenticated user's saved outfits grouped by slot category.
     *
     * @return array{
     *     top: array<int, array<string, mixed>>,
     *     bottom: array<int, array<string, mixed>>,
     *     outer: array<int, array<string, mixed>>,
     *     one_piece: array<int, array<string, mixed>>
     * }
     */
    public function getSavedWardrobeCandidates(User $user, ?int $excludeOutfitId = null): array
    {
        $grouped = [
            'top' => [],
            'bottom' => [],
            'outer' => [],
            'one_piece' => [],
        ];

        $profile = $user->comfortProfile;
        $avoidNorm = $this->textNormalizer->normalizeList($profile?->avoided_materials ?? []);
        if (! empty($avoidNorm['unresolved_terms'])) {
            return $grouped;
        }

        $avoidedMaterials = $avoidNorm['effective_terms'];
        $strictExcludeAllLayers = (bool) ($profile?->strict_exclude_all_layers ?? false);

        $outfitsQuery = Outfit::where('user_id', $user->id)
            ->where('catalog_version', 'v2')
            ->latest('id');

        if ($excludeOutfitId !== null) {
            $outfitsQuery->where('id', '!=', $excludeOutfitId);
        }

        $savedOutfits = $outfitsQuery->get(['id', 'activity', 'selected_v2_product_ids']);
        $sourceMetaByProductId = [];

        foreach ($savedOutfits as $savedOutfit) {
            foreach (($savedOutfit->selected_v2_product_ids ?? []) as $rawPid) {
                $pid = trim((string) $rawPid);
                if ($pid === '' || isset($sourceMetaByProductId[$pid])) {
                    continue;
                }
                $sourceMetaByProductId[$pid] = [
                    'outfit_id' => $savedOutfit->id,
                    'activity' => (string) $savedOutfit->activity,
                ];
            }
        }

        if (empty($sourceMetaByProductId)) {
            return $grouped;
        }

        $products = V2Product::with('sections.components')
            ->whereIn('product_id', array_keys($sourceMetaByProductId))
            ->get()
            ->keyBy('product_id');

        foreach ($sourceMetaByProductId as $pid => $meta) {
            $product = $products->get($pid);
            if (! $product) {
                continue;
            }

            $category = $this->normalizeCategory($product->category);
            if (! array_key_exists($category, $grouped)) {
                continue;
            }

            $gate = $this->eligibilityGate->evaluate($product);
            if (! $gate['eligible']) {
                continue;
            }

            $matEval = $this->materialMatcher->evaluate(
                $product,
                [],
                $avoidedMaterials,
                $strictExcludeAllLayers
            );
            if ($matEval['hard_excluded']) {
                continue;
            }

            $grouped[$category][] = [
                'product' => $this->serializeProductSummary($product),
                'reasons' => [],
                'evidence' => $this->buildProductEvidence($product),
                'materials' => $this->extractKnownMaterials($product),
                'source_outfit_id' => $meta['outfit_id'],
                'source_activity' => $meta['activity'],
            ];
        }

        return $grouped;
    }

    /**
     * Hydrate a saved V2 outfit into a Customize-V2 compatible recommendation item structure.
     *
     * @return array<string, mixed>
     */
    public function hydrateCustomizeOption(Outfit $outfit): array
    {
        $products = $outfit->v2_products
            ->sortBy(fn (V2Product $p): int => self::SLOT_SORT_ORDER[$this->normalizeCategory($p->category)] ?? 99)
            ->values();

        $productsPayload = [];
        $evidence = [];
        $actualCategories = [];
        $allVerified = $products->isNotEmpty();

        foreach ($products as $product) {
            $productsPayload[] = $this->serializeProductSummary($product);
            $actualCategories[] = $this->normalizeCategory($product->category);

            foreach ($this->buildProductEvidence($product) as $ev) {
                $evidence[] = $ev;
            }

            if ($product->formal_verification_status !== 'ratified') {
                $allVerified = false;
            }
        }

        sort($actualCategories);
        $context = is_array($outfit->v2_context) ? $outfit->v2_context : [];
        $outfitType = (string) ($context['outfit_type'] ?? '');
        if ($outfitType === '' || ! array_key_exists($outfitType, self::OUTFIT_TYPE_CATEGORIES)) {
            $outfitType = $this->inferOutfitTypeFromCategories($actualCategories);
        }

        $activity = (string) ($outfit->activity ?: 'casual_outdoor');
        $activityLabel = self::ACTIVITY_LABELS[$activity] ?? ucwords(str_replace('_', ' ', $activity));

        $missingDataNotices = [];
        foreach (($outfit->missing_data ?? []) as $entry) {
            if (is_string($entry) && trim($entry) !== '') {
                $missingDataNotices[] = trim($entry);
            } elseif (is_array($entry) && ! empty($entry['message'])) {
                $missingDataNotices[] = (string) $entry['message'];
            }
        }

        return [
            'outfit_type' => $outfitType,
            'products' => $productsPayload,
            'headline' => "Kombinasi Tersimpan · {$activityLabel}",
            'reasons' => array_values(array_filter(
                $outfit->recommendation_reasons ?? [],
                static fn ($r): bool => is_string($r) && trim($r) !== ''
            )),
            'warnings' => [],
            'missing_data_notices' => array_values(array_unique($missingDataNotices)),
            'avoided_preference_safety' => 'guaranteed',
            'verification_notice' => $allVerified
                ? [
                    'status' => 'verified_eligible',
                    'formal_verification' => 'ratified',
                    'message' => 'Seluruh produk dalam kombinasi telah diverifikasi secara formal.',
                ]
                : [
                    'status' => 'valid_unverified',
                    'formal_verification' => 'not_ratified',
                    'message' => 'Komposisi diekstrak otomatis dari sumber vendor dan belum diverifikasi secara formal/laboratorium.',
                ],
            'evidence' => $evidence,
        ];
    }

    /**
     * Validate product IDs, user safety rules, category composition, and build context + fingerprint.
     *
     * @param  array<int, string>  $productIds
     * @param  array<string, mixed>  $context
     * @return array{
     *     sorted_product_ids: array<int, string>,
     *     v2_context: array<string, mixed>,
     *     fingerprint: string
     * }
     *
     * @throws ValidationException
     */
    protected function validateAndPreparePayload(
        User $user,
        ?string $regionCode,
        string $activity,
        array $productIds,
        array $context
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
            $actualCategories[] = $this->normalizeCategory($product->category);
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

        return [
            'sorted_product_ids' => $sortedProductIds,
            'v2_context' => $v2Context,
            'fingerprint' => $fingerprint,
        ];
    }

    protected function normalizeCategory(?string $category): string
    {
        $norm = strtolower(trim((string) $category));

        return $norm === 'outerwear' ? 'outer' : $norm;
    }

    /**
     * @param  array<int, string>  $sortedCategories
     */
    protected function inferOutfitTypeFromCategories(array $sortedCategories): string
    {
        foreach (self::OUTFIT_TYPE_CATEGORIES as $type => $expected) {
            if ($sortedCategories === $expected) {
                return $type;
            }
        }

        return 'top_bottom';
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeProductSummary(V2Product $product): array
    {
        return [
            'product_id' => $product->product_id,
            'product_name' => $product->product_name,
            'category' => $this->normalizeCategory($product->category),
            'subcategory' => $product->subcategory,
            'brand' => $product->brand,
            'price_amount' => $product->price_amount,
            'price_currency' => $product->price_currency,
            'material_eligibility' => $product->material_eligibility,
            'formal_verification_status' => $product->formal_verification_status,
            'source_url' => $product->source_url,
            'image_urls' => $product->image_urls ?? [],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildProductEvidence(V2Product $product): array
    {
        $evidence = [];
        foreach ($product->sections as $section) {
            foreach ($section->components as $comp) {
                $evidence[] = V2MaterialMatcher::buildEvidenceItem($product, $section, $comp);
            }
        }

        return $evidence;
    }

    /**
     * @return array<int, string>
     */
    protected function extractKnownMaterials(V2Product $product): array
    {
        return $product->sections
            ->flatMap(fn ($s) => $s->components->pluck('canonical_material'))
            ->filter(fn ($m): bool => is_string($m) && trim($m) !== '' && strtolower(trim($m)) !== 'unknown')
            ->map(fn (string $m): string => trim($m))
            ->unique(fn (string $m): string => strtolower($m))
            ->values()
            ->all();
    }
}
