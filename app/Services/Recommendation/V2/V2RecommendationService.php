<?php

namespace App\Services\Recommendation\V2;

use App\Models\ComfortProfile;
use App\Models\User;
use App\Models\V2Product;
use App\Services\Catalog\CatalogAttributeNormalizer;
use App\Services\Normalization\MaterialTextNormalizer;
use App\Services\Recommendation\OutfitHarmonyEvaluator;
use App\Services\Recommendation\PreferenceAdaptationService;
use App\Services\Weather\BmkgWeatherService;

class V2RecommendationService
{
    public const EVALUATION_MODE_COMPLETE = 'complete';

    public const EVALUATION_MODE_BASELINE = 'baseline_weather_activity';

    public function __construct(
        protected BmkgWeatherService $weatherService,
        protected V2EligibilityGate $eligibilityGate,
        protected V2MaterialMatcher $materialMatcher,
        protected MaterialTextNormalizer $textNormalizer,
        protected CatalogAttributeNormalizer $catalogNormalizer,
        protected OutfitHarmonyEvaluator $harmonyEvaluator,
        protected PreferenceAdaptationService $adaptationService
    ) {}

    /**
     * Generate deterministic, explainable V2 outfit recommendations.
     *
     * @param  array{
     *     category?: ?string,
     *     max_price?: ?float,
     *     strict_price_filter?: ?bool,
     *     preferred_colors?: array<int, string>,
     *     preferred_materials?: array<int, string>,
     *     avoided_materials?: array<int, string>,
     *     exclude_product_ids?: array<int, string>,
     *     evaluation_mode?: 'complete'|'baseline_weather_activity'
     * }  $overrides
     * @return array<string, mixed>
     */
    public function getRecommendations(
        ?User $user = null,
        ?string $adm4Code = null,
        ?string $activity = null,
        array $overrides = []
    ): array {
        $profile = $user?->comfortProfile;
        $chosenActivity = $activity ?: 'casual_outdoor';
        $evaluationMode = ($overrides['evaluation_mode'] ?? self::EVALUATION_MODE_COMPLETE) === self::EVALUATION_MODE_BASELINE
            ? self::EVALUATION_MODE_BASELINE
            : self::EVALUATION_MODE_COMPLETE;
        $isBaseline = $evaluationMode === self::EVALUATION_MODE_BASELINE;
        $excludeProductIds = array_values(array_unique(array_filter(
            $overrides['exclude_product_ids'] ?? [],
            static fn ($id): bool => is_string($id) && trim($id) !== ''
        )));
        $requestedCategory = $overrides['category'] ?? null;
        if (is_string($requestedCategory)) {
            $normCat = strtolower(trim($requestedCategory));
            $requestedCategory = $normCat === 'outerwear' ? 'outer' : ($normCat !== '' ? $normCat : null);
        }

        // 1. Determine mode: 'personalized' vs 'browse' (with runtime material text normalization)
        // Baseline mode NEVER disables safety validations or mandatory hard filters (avoided_materials, avoided_fits, strict_price_filter).
        $rawPreferredMaterials = $isBaseline ? [] : ($overrides['preferred_materials'] ?? ($profile?->preferred_materials ?? []));
        $rawAvoidedMaterials = $overrides['avoided_materials'] ?? ($profile?->avoided_materials ?? []);
        $prefNorm = $this->textNormalizer->normalizeList($rawPreferredMaterials);
        $avoidNorm = $this->textNormalizer->normalizeList($rawAvoidedMaterials);

        $preferredMaterials = $prefNorm['effective_terms'];
        $avoidedMaterials = $avoidNorm['effective_terms'];
        $prefUnresolved = array_map(
            static fn (array $t): array => array_merge($t, ['source_field' => 'preferred_materials']),
            $prefNorm['unresolved_terms']
        );
        $avoidUnresolved = array_map(
            static fn (array $t): array => array_merge($t, ['source_field' => 'avoided_materials']),
            $avoidNorm['unresolved_terms']
        );
        $unresolvedMaterialTerms = array_merge($prefUnresolved, $avoidUnresolved);
        $avoidedPreferenceSafety = ! empty($avoidUnresolved)
            ? 'unsafe_unresolved_avoided_terms'
            : 'guaranteed';
        $preferredColors = $isBaseline ? [] : ($overrides['preferred_colors'] ?? ($profile?->preferred_colors ?? []));
        $fitPreferences = $isBaseline ? [] : ($profile?->fit_preferences ?? []);
        $avoidedFits = array_values(array_unique(array_map('strtolower', $profile?->avoided_fits ?? [])));
        $breathabilityPreference = $isBaseline ? null : $profile?->breathability_preference;
        $triggerPreferences = $isBaseline ? [] : ($profile?->trigger_preferences ?? []);
        $maxPrice = array_key_exists('max_price', $overrides)
            ? $overrides['max_price']
            : $profile?->max_price;
        $strictPriceFilter = array_key_exists('strict_price_filter', $overrides)
            ? (bool) $overrides['strict_price_filter']
            : (bool) ($profile?->strict_price_filter ?? false);
        $strictExcludeAllLayers = (bool) ($profile?->strict_exclude_all_layers ?? false);

        // Preload adaptive weights once per request (0 queries in baseline mode)
        $adaptiveWeightMap = $isBaseline ? [] : $this->adaptationService->loadUserWeightMap($user);

        $hasAnyPersonalization = ! $isBaseline && (
            ! empty($preferredMaterials)
            || ! empty($avoidedMaterials)
            || ! empty($preferredColors)
            || ! empty($fitPreferences)
            || ! empty($avoidedFits)
            || $breathabilityPreference !== null
            || ! empty($triggerPreferences)
            || ! empty($adaptiveWeightMap)
            || $maxPrice !== null
        );

        $mode = $hasAnyPersonalization ? 'personalized' : 'browse';

        // 2. Weather context (distinguish actual weather observation vs fallback mild)
        $weatherInfo = $this->resolveWeatherContext($adm4Code);

        // 3. Guard unsupported categories (hijab excluded from MVP active recommendations; shoes = 3 in V2)
        if ($requestedCategory !== null && ! in_array($requestedCategory, config('recommendation.supported_outfit_categories', ['top', 'bottom', 'outer', 'one_piece']), true)) {
            return [
                'status' => 'empty',
                'mode' => $mode,
                'evaluation_mode' => $evaluationMode,
                'weather' => $weatherInfo['weather'],
                'weather_tag' => $weatherInfo['weather_tag'],
                'weather_source_type' => $weatherInfo['weather_source_type'],
                'activity' => $chosenActivity,
                'limiting_factors' => [
                    "Kategori '{$requestedCategory}' tidak termasuk kategori rekomendasi aktif pada katalog V2 MVP saat ini (hijab di luar scope rekomendasi aktif MVP; shoes hanya 3 produk).",
                ],
                'recommendations' => [],
            ];
        }

        // 4. Eligibility Gate + Hard Exclusions BEFORE selecting top-M per category
        $candidateLimit = max(1, (int) config('recommendation.candidate_limit_per_category', 15));
        $chunkSize = max(100, (int) config('recommendation.processing_chunk_size', 1000));
        $supportedCats = $requestedCategory !== null
            ? [$requestedCategory]
            : config('recommendation.supported_outfit_categories', ['top', 'bottom', 'outer', 'one_piece']);

        $eligibleQuery = V2Product::eligible()
            ->select([
                'id',
                'product_id',
                'product_name',
                'category',
                'subcategory',
                'brand',
                'price_amount',
                'price_currency',
                'color_families',
                'fit_type',
                'pattern',
                'style_tags',
                'material_eligibility',
                'formal_verification_status',
                'source_url',
                'image_urls',
            ])
            ->with([
                'sections' => function ($q) {
                    $q->select([
                        'id',
                        'v2_product_id',
                        'section_id',
                        'section_name',
                        'section_role',
                        'contact_likelihood',
                    ])->orderBy('id');
                },
                'sections.components' => function ($q) {
                    $q->select([
                        'id',
                        'v2_material_section_id',
                        'canonical_material',
                        'material_class',
                        'percentage',
                        'base_fiber',
                        'sourcing_modifier',
                        'treatment_modifier',
                        'fiber_variant_modifier',
                        'source_text',
                        'taxonomy_status',
                        'decomposition_status',
                    ])->orderBy('id');
                },
            ])
            ->whereIn('category', $supportedCats);

        if (! empty($excludeProductIds)) {
            $eligibleQuery->whereNotIn('product_id', $excludeProductIds);
        }

        // Strict price hard filter vs soft price preference
        if ($strictPriceFilter && $maxPrice !== null) {
            $eligibleQuery->whereNotNull('price_amount')
                ->where('price_amount', '<=', (float) $maxPrice);
        }

        $poolsByCategory = [];
        foreach ($supportedCats as $cat) {
            $poolsByCategory[$cat] = [];
        }

        $weatherTag = $weatherInfo['weather_tag'];

        // Stream through candidates in bounded chunks to avoid loading all 28k+ records at once
        $eligibleQuery->chunkById($chunkSize, function ($products) use (
            &$poolsByCategory,
            $preferredMaterials,
            $avoidedMaterials,
            $strictExcludeAllLayers,
            $preferredColors,
            $maxPrice,
            $strictPriceFilter,
            $fitPreferences,
            $avoidedFits,
            $triggerPreferences,
            $breathabilityPreference,
            $profile,
            $adaptiveWeightMap,
            $weatherTag,
            $isBaseline,
            $candidateLimit
        ): void {
            foreach ($products as $product) {
                $gate = $this->eligibilityGate->evaluate($product);
                if (! $gate['eligible']) {
                    continue;
                }

                // Mandatory fit hard filter (never bypassed in baseline mode; never guesses when fit_type is null)
                if (! empty($avoidedFits) && is_string($product->fit_type)) {
                    $normFit = strtolower(trim($product->fit_type));
                    if ($normFit !== '' && in_array($normFit, $avoidedFits, true)) {
                        continue;
                    }
                }

                $matEval = $this->materialMatcher->evaluate(
                    $product,
                    $preferredMaterials,
                    $avoidedMaterials,
                    $strictExcludeAllLayers
                );
                if ($matEval['hard_excluded']) {
                    continue;
                }

                $catalogNorm = (! $isBaseline && ! empty($adaptiveWeightMap))
                    ? $this->catalogNormalizer->normalizeV2Product($product, $weatherTag)
                    : null;
                $adaptiveEval = ($catalogNorm !== null)
                    ? $this->adaptationService->scoreProduct($catalogNorm['attributes'], $profile, $adaptiveWeightMap)
                    : ['score' => 0.0, 'signals' => []];

                $itemScore = $this->scoreSingleProduct(
                    $product,
                    $gate,
                    $matEval,
                    $preferredColors,
                    $isBaseline ? null : $maxPrice,
                    $strictPriceFilter,
                    $fitPreferences,
                    $triggerPreferences,
                    $breathabilityPreference,
                    $weatherTag,
                    $adaptiveEval
                );

                $cat = (string) $product->category;
                if (isset($poolsByCategory[$cat])) {
                    $this->insertCandidateIntoPool($poolsByCategory[$cat], [
                        'product' => $product,
                        'gate' => $gate,
                        'mat_eval' => $matEval,
                        'catalog_norm' => $catalogNorm,
                        'adaptive_eval' => $adaptiveEval,
                        'score_data' => $itemScore,
                    ], $candidateLimit);
                }
            }
        }, 'id');

        // Normalize full 12-attribute AI-3 contract for pool survivors (<= 60 products) if not yet computed
        foreach ($poolsByCategory as $catKey => $poolItems) {
            foreach ($poolItems as $idx => $entry) {
                if ($entry['catalog_norm'] === null) {
                    $poolsByCategory[$catKey][$idx]['catalog_norm'] = $this->catalogNormalizer->normalizeV2Product($entry['product'], $weatherTag);
                }
            }
        }

        // 5. Outfit Assembly (with strict anti-duplication)
        $candidates = $this->assembleOutfits(
            $poolsByCategory,
            $requestedCategory,
            $chosenActivity,
            $weatherTag
        );

        if (empty($candidates)) {
            return [
                'status' => 'empty',
                'mode' => $mode,
                'evaluation_mode' => $evaluationMode,
                'weather' => $weatherInfo['weather'],
                'weather_tag' => $weatherTag,
                'weather_source_type' => $weatherInfo['weather_source_type'],
                'activity' => $chosenActivity,
                'avoided_preference_safety' => $avoidedPreferenceSafety,
                'unresolved_material_terms' => $unresolvedMaterialTerms,
                'limiting_factors' => [
                    'Tidak ada produk atau kombinasi busana yang memenuhi Eligibility Gate dan batasan filter Anda.',
                ],
                'recommendations' => [],
            ];
        }

        // 6. Deterministic Outfit Ranking (harmony disabled in baseline mode)
        $rankedOutfits = $this->rankOutfits($candidates, $chosenActivity, $weatherTag, $isBaseline);
        $maxResults = max(1, (int) config('recommendation.max_outfit_results', 3));
        $topOutfits = array_slice($rankedOutfits, 0, $maxResults);

        // 7. Build Explainable Response (no internal score exposed as %)
        $recommendations = array_map(
            fn (array $outfit) => $this->buildOutfitExplanation($outfit, $mode, $evaluationMode, $chosenActivity, $weatherInfo, $triggerPreferences, $unresolvedMaterialTerms, $avoidedPreferenceSafety),
            $topOutfits
        );

        return [
            'status' => 'success',
            'mode' => $mode,
            'evaluation_mode' => $evaluationMode,
            'candidate_limit_m' => $candidateLimit,
            'region_code' => $adm4Code,
            'weather' => $weatherInfo['weather'],
            'weather_tag' => $weatherTag,
            'weather_source_type' => $weatherInfo['weather_source_type'],
            'activity' => $chosenActivity,
            'avoided_preference_safety' => $avoidedPreferenceSafety,
            'unresolved_material_terms' => $unresolvedMaterialTerms,
            'recommendations' => $recommendations,
        ];
    }

    /**
     * @return array{
     *     weather: ?array<string, mixed>,
     *     weather_tag: string,
     *     weather_source_type: 'actual'|'fallback_mild',
     *     missing_notice: ?string
     * }
     */
    protected function resolveWeatherContext(?string $adm4Code): array
    {
        if (! $adm4Code) {
            return [
                'weather' => null,
                'weather_tag' => 'mild',
                'weather_source_type' => 'fallback_mild',
                'missing_notice' => 'Lokasi cuaca tidak dipilih; konteks menggunakan fallback default mild (bukan pengamatan cuaca aktual).',
            ];
        }

        $meta = $this->weatherService->getWeatherWithMeta($adm4Code);
        $isActual = in_array($meta['source_status'], ['live', 'cached_fresh'], true) && ! $meta['is_stale'];

        return [
            'weather' => [
                'region_code' => $adm4Code,
                'temperature' => $meta['temperature'],
                'humidity' => $meta['humidity'],
                'weather_desc' => $meta['weather_desc'],
                'wind_speed' => $meta['wind_speed'],
                'source_status' => $meta['source_status'],
                'is_stale' => $meta['is_stale'],
                'attribution' => $meta['attribution'],
            ],
            'weather_tag' => $isActual ? $meta['weather_tag'] : 'mild',
            'weather_source_type' => $isActual ? 'actual' : 'fallback_mild',
            'missing_notice' => $isActual
                ? null
                : 'Data cuaca aktual BMKG tidak tersedia atau kedaluwarsa; konteks menggunakan fallback mild (bukan pengamatan aktual).',
        ];
    }

    /**
     * @param  array<string, mixed>  $gate
     * @param  array<string, mixed>  $matEval
     * @param  array<int, string>  $preferredColors
     * @param  array<int, string>  $fitPreferences
     * @param  array<int, string>  $triggerPreferences
     * @param  array{score: float, signals: list<array{attribute_type: string, attribute_value: string, weight: float}>}  $adaptiveEval
     * @return array{score: float, reasons: array<int, string>, warnings: array<int, string>, missing_data_notices: array<int, string>}
     */
    protected function scoreSingleProduct(
        V2Product $product,
        array $gate,
        array $matEval,
        array $preferredColors,
        ?float $maxPrice,
        bool $strictPriceFilter,
        array $fitPreferences,
        array $triggerPreferences = [],
        ?string $breathabilityPreference = null,
        string $weatherTag = 'mild',
        array $adaptiveEval = ['score' => 0.0, 'signals' => []]
    ): array {
        $weights = config('recommendation.experimental_weights', []);
        $score = (float) $gate['tier_bonus']
            + (float) $matEval['material_score']
            + (float) $matEval['unknown_contact_penalty']
            + (float) $matEval['unlikely_avoided_penalty']
            + (float) ($adaptiveEval['score'] ?? 0.0);

        $reasons = $matEval['reasons'];
        $warnings = $matEval['warnings'];
        $missingNotices = [];

        if (! empty($adaptiveEval['signals'])) {
            $reasons[] = 'Peringkat mempertimbangkan penyesuaian bobot adaptif terbatas dari riwayat interaksi Anda.';
        }

        // Color preference (soft)
        if (! empty($preferredColors)) {
            $prodColors = array_map('strtolower', $product->color_families ?? []);
            $prefColorsLow = array_map('strtolower', $preferredColors);
            if (! empty(array_intersect($prefColorsLow, $prodColors))) {
                $score += (float) ($weights['color_match_bonus'] ?? 3.0);
                $reasons[] = 'Warna produk sesuai dengan preferensi warna Anda.';
            }
        }

        // Soft price preference (when max_price is set and not strict_price_filter)
        if ($maxPrice !== null) {
            if ($product->price_amount === null) {
                $missingNotices[] = "Informasi harga untuk {$product->product_name} tidak tersedia.";
            } elseif (! $strictPriceFilter) {
                if ($product->price_amount <= $maxPrice) {
                    $score += (float) ($weights['soft_price_within_bonus'] ?? 3.0);
                    $reasons[] = 'Harga berada dalam batas anggaran preferensi Anda.';
                } else {
                    $score += (float) ($weights['soft_price_over_penalty'] ?? -5.0);
                    $warnings[] = 'Harga melebihi batas preferensi lunak Anda.';
                }
            }
        }

        // Fit preference (optional WFC-only; neutral 0 penalty when null on ASOS)
        if (! empty($fitPreferences)) {
            if ($product->fit_type === null) {
                $missingNotices[] = "Atribut potongan (fit_type) tidak tersedia untuk {$product->product_name}.";
            } elseif (in_array(strtolower($product->fit_type), array_map('strtolower', $fitPreferences), true)) {
                $score += (float) ($weights['fit_match_bonus'] ?? 2.0);
                $reasons[] = "Potongan {$product->fit_type} selaras dengan preferensi potongan Anda.";
            }
        }

        // Connect trigger_preferences & breathability_preference to V2 guidance without guessing fabric physics
        $heatAware = in_array('heat_sensitive', $triggerPreferences, true) || $breathabilityPreference === 'high';
        if ($heatAware && $weatherTag === 'hot_humid' && strtolower((string) $product->category) === 'outer') {
            $score -= 2.0;
            $warnings[] = "Lapisan luar ({$product->product_name}) kurang diutamakan saat cuaca panas lembap untuk preferensi anti-gerah.";
        }
        if (in_array('friction_sensitive', $triggerPreferences, true) && strtolower((string) ($product->fit_type ?? '')) === 'fitted') {
            $score -= 2.0;
            $warnings[] = "Potongan fitted pada {$product->product_name} berpotensi meningkatkan gesekan bagi kulit sensitif gesekan.";
        }

        return [
            'score' => $score,
            'reasons' => $reasons,
            'warnings' => $warnings,
            'missing_data_notices' => $missingNotices,
        ];
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $poolsByCategory
     * @return array<int, array{type: string, items: array<int, array<string, mixed>>}>
     */
    protected function assembleOutfits(
        array $poolsByCategory,
        ?string $requestedCategory,
        string $activity,
        string $weatherTag
    ): array {
        if ($requestedCategory !== null) {
            return array_map(
                fn (array $item) => ['type' => $requestedCategory, 'items' => [$item]],
                $poolsByCategory[$requestedCategory] ?? []
            );
        }

        $tops = $poolsByCategory['top'] ?? [];
        $bottoms = $poolsByCategory['bottom'] ?? [];
        $outers = $poolsByCategory['outer'] ?? [];
        $onePieces = $poolsByCategory['one_piece'] ?? [];

        $suggestOuter = in_array($weatherTag, ['cool_windy', 'rainy'], true) || $activity === 'indoor_ac';
        $candidates = [];

        // 1. Top + Bottom (+ optional Outer)
        foreach ($tops as $top) {
            foreach ($bottoms as $bottom) {
                $combo = [$top, $bottom];
                if ($suggestOuter && ! empty($outers)) {
                    foreach ($outers as $outer) {
                        if ($this->hasUniqueProductIds([$top, $bottom, $outer])) {
                            $candidates[] = ['type' => 'top_bottom_outer', 'items' => [$top, $bottom, $outer]];
                            break;
                        }
                    }
                }
                if ($this->hasUniqueProductIds($combo)) {
                    $candidates[] = ['type' => 'top_bottom', 'items' => $combo];
                }
            }
        }

        // 2. One Piece (+ optional Outer)
        foreach ($onePieces as $onePiece) {
            if ($suggestOuter && ! empty($outers)) {
                foreach ($outers as $outer) {
                    if ($this->hasUniqueProductIds([$onePiece, $outer])) {
                        $candidates[] = ['type' => 'one_piece_outer', 'items' => [$onePiece, $outer]];
                        break;
                    }
                }
            }
            $candidates[] = ['type' => 'one_piece', 'items' => [$onePiece]];
        }

        return $candidates;
    }

    /**
     * Compare two candidate items deterministically:
     * 1. Higher score wins.
     * 2. Tie-break: alphabetically smaller product_id wins.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    protected function isCandidateBetter(array $a, array $b): bool
    {
        $diff = $a['score_data']['score'] - $b['score_data']['score'];
        if (abs($diff) >= 1e-9) {
            return $diff > 0;
        }

        return strcmp((string) $a['product']->product_id, (string) $b['product']->product_id) < 0;
    }

    /**
     * Deterministically insert a candidate into a category pool of at most $limit items.
     * The pool is always kept sorted in descending order of preference.
     *
     * @param  array<int, array<string, mixed>>  $pool  Passed by reference
     * @param  array<string, mixed>  $candidate
     */
    protected function insertCandidateIntoPool(array &$pool, array $candidate, int $limit): void
    {
        $count = count($pool);

        // If the pool is full, compare candidate against the current worst (last) candidate.
        // If candidate cannot beat the worst candidate, discard immediately in O(1).
        if ($count >= $limit) {
            if (! $this->isCandidateBetter($candidate, $pool[$count - 1])) {
                return;
            }
        }

        // Find insertion position using binary search (pool size <= 15).
        $low = 0;
        $high = $count - 1;
        $pos = $count;

        while ($low <= $high) {
            $mid = (int) (($low + $high) / 2);
            if ($this->isCandidateBetter($candidate, $pool[$mid])) {
                $pos = $mid;
                $high = $mid - 1;
            } else {
                $low = $mid + 1;
            }
        }

        array_splice($pool, $pos, 0, [$candidate]);

        if (count($pool) > $limit) {
            array_pop($pool);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function hasUniqueProductIds(array $items): bool
    {
        $ids = array_map(fn (array $item) => $item['product']->product_id, $items);

        return count(array_unique($ids)) === count($ids);
    }

    /**
     * @param  array<int, array{type: string, items: array<int, array<string, mixed>>}>  $candidates
     * @return array<int, array<string, mixed>>
     */
    protected function rankOutfits(array $candidates, string $activity, string $weatherTag, bool $isBaseline = false): array
    {
        $layerBonus = (float) config('recommendation.experimental_weights.context_layering_bonus', 5.0);
        $suggestOuter = in_array($weatherTag, ['cool_windy', 'rainy'], true) || $activity === 'indoor_ac';

        $ranked = [];
        foreach ($candidates as $cand) {
            $items = $cand['items'];
            $itemScores = array_map(fn (array $it) => $it['score_data']['score'], $items);
            $avgScore = ! empty($itemScores) ? array_sum($itemScores) / count($itemScores) : 0.0;

            $hasOuter = in_array($cand['type'], ['top_bottom_outer', 'one_piece_outer'], true);
            $contextBonus = 0.0;
            if ($suggestOuter && $hasOuter) {
                $contextBonus = $layerBonus;
            } elseif (! $suggestOuter && $weatherTag === 'hot_humid' && ! $hasOuter) {
                $contextBonus = $layerBonus;
            }

            $harmonyEval = $isBaseline
                ? ['harmony_score' => 0.0, 'reasons' => [], 'warnings' => []]
                : $this->harmonyEvaluator->evaluate(
                    array_map(fn (array $it): array => $it['catalog_norm']['attributes'] ?? [], $items)
                );

            $productIds = array_map(fn (array $it) => $it['product']->product_id, $items);
            sort($productIds);

            $ranked[] = [
                'type' => $cand['type'],
                'items' => $items,
                'harmony_eval' => $harmonyEval,
                'internal_score' => $avgScore + $contextBonus + (float) $harmonyEval['harmony_score'],
                'sort_key' => implode('-', $productIds),
            ];
        }

        usort($ranked, function (array $a, array $b): int {
            if (abs($a['internal_score'] - $b['internal_score']) < 1e-9) {
                return strcmp($a['sort_key'], $b['sort_key']);
            }

            return $b['internal_score'] <=> $a['internal_score'];
        });

        return $ranked;
    }

    /**
     * @param  array<string, mixed>  $outfit
     * @param  array<string, mixed>  $weatherInfo
     * @param  array<int, string>  $triggerPreferences
     * @param  array<int, array<string, string>>  $unresolvedMaterialTerms
     * @return array<string, mixed>
     */
    protected function buildOutfitExplanation(
        array $outfit,
        string $mode,
        string $evaluationMode,
        string $activity,
        array $weatherInfo,
        array $triggerPreferences,
        array $unresolvedMaterialTerms = [],
        string $avoidedPreferenceSafety = 'guaranteed'
    ): array {
        $reasons = [];
        $warnings = [];
        $missingNotices = [];
        $missingData = [];
        $adaptiveSignalsUsed = [];
        $evidence = [];
        $productsPayload = [];
        $allVerified = true;

        $harmonyEval = $outfit['harmony_eval'] ?? ['reasons' => [], 'warnings' => []];
        $harmonyReasons = $harmonyEval['reasons'] ?? [];
        foreach ($harmonyReasons as $hr) {
            $reasons[] = $hr;
        }
        foreach ($harmonyEval['warnings'] ?? [] as $hw) {
            $warnings[] = $hw;
        }

        foreach ($unresolvedMaterialTerms as $unres) {
            if (($unres['source_field'] ?? '') === 'avoided_materials') {
                $warnings[] = "PERINGATAN KESELAMATAN: Istilah hindari '{$unres['raw_input']}' berstatus {$unres['normalization_status']} ({$unres['taxonomy_status']}) dan tidak dapat dipetakan otomatis; sistem TIDAK dapat menjamin produk bebas dari bahan yang Anda maksud.";
            } else {
                $warnings[] = "Istilah material '{$unres['raw_input']}' berstatus {$unres['normalization_status']} ({$unres['taxonomy_status']}) dan tidak dipetakan otomatis ke bahan lain; verifikasi komposisi produk secara manual.";
            }
        }

        if ($evaluationMode === self::EVALUATION_MODE_BASELINE) {
            $reasons[] = 'Mode pembanding baseline (cuaca dan aktivitas saja; preferensi lunak & adaptif dinonaktifkan, hard filter keamanan tetap aktif).';
        } elseif ($mode === 'browse') {
            $reasons[] = 'Ditampilkan dalam mode jelajah umum (tanpa personalisasi profil).';
        }

        if ($weatherInfo['missing_notice'] !== null) {
            $missingNotices[] = $weatherInfo['missing_notice'];
        } else {
            $w = $weatherInfo['weather'];
            $reasons[] = "Konteks cuaca aktual BMKG: {$w['weather_desc']} ({$w['temperature']}°C, kelembapan {$w['humidity']}%).";
        }

        if (! empty($triggerPreferences)) {
            $warnings[] = 'Data bobot kain (GSM), kerapatan tenunan, dan pengujian laboratorium tidak tersedia pada katalog e-commerce; preferensi kenyamanan bersifat subjektif non-medis.';
        }

        foreach ($outfit['items'] as $item) {
            /** @var V2Product $p */
            $p = $item['product'];
            if (! $item['gate']['is_verified']) {
                $allVerified = false;
            }

            foreach ($item['score_data']['reasons'] as $r) {
                $reasons[] = $r;
            }
            foreach ($item['score_data']['warnings'] as $w) {
                $warnings[] = $w;
            }
            foreach ($item['score_data']['missing_data_notices'] as $mn) {
                $missingNotices[] = $mn;
            }
            foreach ($item['mat_eval']['evidence'] as $ev) {
                $evidence[] = $ev;
            }
            foreach ($item['catalog_norm']['missing_data'] ?? [] as $md) {
                $missingData[] = $md;
            }
            foreach ($item['adaptive_eval']['signals'] ?? [] as $sig) {
                $adaptiveSignalsUsed[] = array_merge(['product_id' => $p->product_id], $sig);
            }

            // Always include primary section evidence if no preferred/avoided evidence was collected
            if (empty($item['mat_eval']['evidence'])) {
                foreach ($p->sections as $sec) {
                    foreach ($sec->components as $comp) {
                        $evidence[] = V2MaterialMatcher::buildEvidenceItem($p, $sec, $comp);
                    }
                }
            }

            $productsPayload[] = [
                'product_id' => $p->product_id,
                'product_name' => $p->product_name,
                'category' => $p->category,
                'brand' => $p->brand,
                'price_amount' => $p->price_amount,
                'price_currency' => $p->price_currency,
                'material_eligibility' => $p->material_eligibility,
                'formal_verification_status' => $p->formal_verification_status,
                'source_url' => $p->source_url,
                'image_urls' => $p->image_urls,
                'normalized_attributes' => $item['catalog_norm']['attributes'] ?? null,
                'attribute_sources' => $item['catalog_norm']['attribute_sources'] ?? null,
            ];
        }

        $verificationNotice = $allVerified
            ? [
                'status' => 'verified_eligible',
                'formal_verification' => 'ratified',
                'message' => 'Seluruh produk dalam kombinasi telah diverifikasi secara formal.',
            ]
            : [
                'status' => 'valid_unverified',
                'formal_verification' => 'not_ratified',
                'message' => 'Komposisi diekstrak otomatis dari sumber vendor dan belum diverifikasi secara formal/laboratorium.',
            ];

        return [
            'outfit_type' => $outfit['type'],
            'evaluation_mode' => $evaluationMode,
            'products' => $productsPayload,
            'headline' => $mode === 'browse'
                ? "Pilihan katalog umum untuk aktivitas {$activity}"
                : "Rekomendasi terkurasi untuk aktivitas {$activity}",
            'reasons' => array_values(array_unique($reasons)),
            'harmony_reasons' => array_values(array_unique($harmonyReasons)),
            'warnings' => array_values(array_unique($warnings)),
            'missing_data' => $missingData,
            'missing_data_notices' => array_values(array_unique($missingNotices)),
            'adaptive_signals_used' => $adaptiveSignalsUsed,
            'avoided_preference_safety' => $avoidedPreferenceSafety,
            'verification_notice' => $verificationNotice,
            'evidence' => $evidence,
        ];
    }
}
