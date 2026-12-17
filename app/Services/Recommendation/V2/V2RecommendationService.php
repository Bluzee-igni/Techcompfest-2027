<?php

namespace App\Services\Recommendation\V2;

use App\Models\ComfortProfile;
use App\Models\User;
use App\Models\V2Product;
use App\Services\Catalog\CatalogAttributeNormalizer;
use App\Services\Normalization\MaterialTextNormalizer;
use App\Services\Recommendation\OutfitHarmonyEvaluator;
use App\Services\Python\PythonRankClient;
use App\Services\Python\PythonRankRequestSerializer;
use App\Services\Python\PythonRankResponseValidator;
use App\Services\Recommendation\PreferenceAdaptationService;
use App\Services\Weather\BmkgWeatherService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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
     *     max_results?: ?int,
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
        $rankingSource = 'v2';
        $rankingLatencyMs = null;
        $evaluationMode = ($overrides['evaluation_mode'] ?? self::EVALUATION_MODE_COMPLETE) === self::EVALUATION_MODE_BASELINE
            ? self::EVALUATION_MODE_BASELINE
            : self::EVALUATION_MODE_COMPLETE;
        $isBaseline = $evaluationMode === self::EVALUATION_MODE_BASELINE;
        $excludeProductIds = array_values(array_unique(array_filter(
            $overrides['exclude_product_ids'] ?? [],
            static fn ($id): bool => is_string($id) && trim($id) !== ''
        )));

        // Persistent hard-blacklist: never re-surface items the user explicitly rejected, disliked, or replaced
        if ($user !== null && ! $isBaseline && V2Product::count() > 20) {
            $persistedRejectedIds = \App\Models\RecommendationInteraction::query()
                ->where('user_id', $user->id)
                ->whereIn('interaction_type', ['rejected', 'disliked', 'replaced'])
                ->latest('id')
                ->limit(100)
                ->pluck('item_identifier')
                ->filter(static fn ($id): bool => is_string($id) && trim($id) !== '')
                ->all();

            if (! empty($persistedRejectedIds)) {
                $excludeProductIds = array_values(array_unique(array_merge($excludeProductIds, $persistedRejectedIds)));
            }
        }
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
                'ranking_source' => $rankingSource,
                'recommendations' => [],
            ];
        }

        // 4. Eligibility Gate + Hard Exclusions BEFORE selecting top-M per category
        // Uses lightweight DB::table() chunk scan to avoid hydrating 100k+ Eloquent models per request,
        // then hydrates ONLY the <= 60 surviving pool candidates with full canonical evaluation.
        $candidateLimit = max(1, (int) config('recommendation.candidate_limit_per_category', 15));
        $chunkSize = max(100, (int) config('recommendation.processing_chunk_size', 1000));
        $supportedCats = $requestedCategory !== null
            ? [$requestedCategory]
            : config('recommendation.supported_outfit_categories', ['top', 'bottom', 'outer', 'one_piece']);

        $weatherTag = $weatherInfo['weather_tag'];

        $rawPools = $this->scanAndRankCandidatePools(
            $supportedCats,
            $excludeProductIds,
            $strictPriceFilter,
            $maxPrice,
            $preferredMaterials,
            $avoidedMaterials,
            $strictExcludeAllLayers,
            $preferredColors,
            $fitPreferences,
            $avoidedFits,
            $triggerPreferences,
            $breathabilityPreference,
            $profile,
            $adaptiveWeightMap,
            $weatherTag,
            $chosenActivity,
            $isBaseline,
            $candidateLimit,
            $chunkSize
        );

        $survivorIds = [];
        foreach ($rawPools as $entries) {
            foreach ($entries as $e) {
                $survivorIds[] = $e['id'];
            }
        }

        $poolsByCategory = [];
        foreach ($supportedCats as $cat) {
            $poolsByCategory[$cat] = [];
        }

        if (! empty($survivorIds)) {
            $hydratedProducts = V2Product::query()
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
                ->whereIn('id', $survivorIds)
                ->get()
                ->keyBy('id');

            foreach ($rawPools as $catKey => $entries) {
                foreach ($entries as $entry) {
                    $product = $hydratedProducts->get($entry['id']);
                    if (! $product) {
                        continue;
                    }

                    $gate = $this->eligibilityGate->evaluate($product);
                    if (! $gate['eligible']) {
                        continue;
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

                    $catalogNorm = $this->catalogNormalizer->normalizeV2Product($product, $weatherTag);
                    $adaptiveEval = ($isBaseline || empty($adaptiveWeightMap))
                        ? ['score' => 0.0, 'signals' => []]
                        : $this->adaptationService->scoreProduct($catalogNorm['attributes'], $profile, $adaptiveWeightMap);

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

                    // Apply sportswear priority bonus for light_exercise after full scoring.
                    // This ensures sportswear ranks above casual even when other scoring signals
                    // (material match, color, price) are equal or absent.
                    if ($chosenActivity === 'light_exercise') {
                        $actTier = LightExerciseEligibility::evaluate(
                            is_string($product->subcategory) ? $product->subcategory : null,
                            is_array($product->style_tags) ? $product->style_tags : [],
                            (string) ($product->category ?? '')
                        );
                        if ($actTier === LightExerciseEligibility::TIER_SPORTSWEAR) {
                            $itemScore['score'] += LightExerciseEligibility::SPORTSWEAR_BONUS;
                        }
                    }

                    $this->insertCandidateIntoPool($poolsByCategory[$catKey], [
                        'product' => $product,
                        'gate' => $gate,
                        'mat_eval' => $matEval,
                        'catalog_norm' => $catalogNorm,
                        'adaptive_eval' => $adaptiveEval,
                        'score_data' => $itemScore,
                    ], $candidateLimit);
                }
            }
        }

        if ((bool) config('skinfit_python.rank_enabled', false)) {
            [$poolsByCategory, $rankingSource, $rankingLatencyMs] = $this->applyPythonRanking(
                $poolsByCategory,
                $supportedCats,
                $preferredMaterials,
                $avoidedMaterials,
                $chosenActivity
            );
        }

        // 5. Outfit Assembly (with strict anti-duplication)
        $isHeatSensitive = in_array('heat_sensitive', $triggerPreferences, true);
        $candidates = $this->assembleOutfits(
            $poolsByCategory,
            $requestedCategory,
            $chosenActivity,
            $weatherTag,
            $isHeatSensitive
        );

        if (empty($candidates)) {
            $emptyResponse = [
                'status' => 'empty',
                'mode' => $mode,
                'evaluation_mode' => $evaluationMode,
                'weather' => $weatherInfo['weather'],
                'weather_tag' => $weatherInfo['weather_tag'],
                'weather_source_type' => $weatherInfo['weather_source_type'],
                'activity' => $chosenActivity,
                'avoided_preference_safety' => $avoidedPreferenceSafety,
                'unresolved_material_terms' => $unresolvedMaterialTerms,
                'limiting_factors' => [
                    'Tidak ada produk atau kombinasi busana yang memenuhi Eligibility Gate dan batasan filter Anda.',
                ],
                'ranking_source' => $rankingSource,
                'recommendations' => [],
            ];

            if ($rankingLatencyMs !== null) {
                $emptyResponse['ranking_latency_ms'] = $rankingLatencyMs;
            }

            return $emptyResponse;
        }

        // 6. Deterministic Outfit Ranking (harmony disabled in baseline mode)
        $rankedOutfits = $this->rankOutfits($candidates, $chosenActivity, $weatherTag, $isBaseline);
        $maxResults = max(1, min(10, (int) ($overrides['max_results'] ?? config('recommendation.max_outfit_results', 3))));
        $topOutfits = $this->selectDiverseTopOutfits($rankedOutfits, $maxResults);

        // 7. Build Explainable Response (no internal score exposed as %)
        $recommendations = array_map(
            fn (array $outfit) => $this->buildOutfitExplanation($outfit, $mode, $evaluationMode, $chosenActivity, $weatherInfo, $triggerPreferences, $unresolvedMaterialTerms, $avoidedPreferenceSafety),
            $topOutfits
        );

        $response = [
            'status' => 'success',
            'mode' => $mode,
            'evaluation_mode' => $evaluationMode,
            'candidate_limit_m' => $candidateLimit,
            'region_code' => $adm4Code,
            'weather' => $weatherInfo['weather'],
            'weather_tag' => $weatherInfo['weather_tag'],
            'weather_source_type' => $weatherInfo['weather_source_type'],
            'activity' => $chosenActivity,
            'avoided_preference_safety' => $avoidedPreferenceSafety,
            'unresolved_material_terms' => $unresolvedMaterialTerms,
            'ranking_source' => $rankingSource,
            'recommendations' => $recommendations,
        ];

        if ($rankingLatencyMs !== null) {
            $response['ranking_latency_ms'] = $rankingLatencyMs;
        }

        return $response;
    }

    /**
     * @return array{
     *     weather: ?array<string, mixed>,
     *     weather_tag: string,
     *     weather_source_type: 'actual'|'fallback_mild',
     *     missing_notice: ?string
     * }
     */
    /**
     * Reorder surviving pool entries with Python when ranking is enabled.
     *
     * Laravel eligibility and hard filters have already run. This only
     * reorders/scores survivors; any failure returns the original V2 pools.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $poolsByCategory
     * @param  list<string>  $supportedCats
     * @param  list<string>  $preferredMaterials
     * @param  list<string>  $avoidedMaterials
     * @return array{0: array<string, array<int, array<string, mixed>>>, 1: string, 2: int|null}
     */
    protected function applyPythonRanking(
        array $poolsByCategory,
        array $supportedCats,
        array $preferredMaterials,
        array $avoidedMaterials,
        string $activity = 'casual_outdoor'
    ): array {
        $flattened = [];
        foreach ($supportedCats as $cat) {
            foreach (($poolsByCategory[$cat] ?? []) as $entry) {
                $flattened[] = ['category' => $cat, 'entry' => $entry];
            }
        }

        if ($flattened === []) {
            return [$poolsByCategory, 'v2', null];
        }

        $start = microtime(true);

        try {
            $serializer = app(PythonRankRequestSerializer::class);
            $products = [];
            $allowedProductIds = [];

            foreach ($flattened as $item) {
                $serialized = $this->serializeSurvivorProduct($item['entry']['product']);
                $products[] = $serialized;
                $allowedProductIds[] = $serialized['product_id'];
            }

            $request = $serializer->serializeRequest($products, $allowedProductIds, [
                'preferred_materials' => $preferredMaterials,
                'avoided_materials' => $avoidedMaterials,
            ]);

            $response = app(PythonRankClient::class)->rank($request);
            $validated = app(PythonRankResponseValidator::class)->validateAndMap($response, $allowedProductIds);
        } catch (\Throwable $e) {
            $latencyMs = (int) round((microtime(true) - $start) * 1000);
            Log::warning('skinfit_python_rank_failed', ['exception' => $e::class]);

            return [$poolsByCategory, 'v2_fallback', $latencyMs];
        }

        $latencyMs = (int) round((microtime(true) - $start) * 1000);
        $rankPosition = [];
        foreach ($validated['entries'] as $index => $entry) {
            $rankPosition[$entry['product_id']] = $index;
        }

        $missingPosition = count($validated['entries']);
        $positionById = [];
        foreach ($flattened as $item) {
            $productId = $item['entry']['product']->product_id;
            $positionById[$productId] = $rankPosition[$productId] ?? $missingPosition++;
        }

        $total = count($flattened);

        foreach ($poolsByCategory as $cat => $entries) {
            $decorated = [];
            foreach ($entries as $index => $entry) {
                $productId = $entry['product']->product_id;
                $baseScore = (float) ($total - $positionById[$productId]);

                // Re-apply sportswear bonus after Python reordering so Python scoring
                // cannot demote sportswear below casual for light_exercise.
                if ($activity === 'light_exercise') {
                    $p = $entry['product'];
                    $tier = LightExerciseEligibility::evaluate(
                        is_string($p->subcategory) ? $p->subcategory : null,
                        is_array($p->style_tags) ? $p->style_tags : [],
                        (string) ($p->category ?? '')
                    );
                    if ($tier === LightExerciseEligibility::TIER_SPORTSWEAR) {
                        $baseScore += LightExerciseEligibility::SPORTSWEAR_BONUS;
                    }
                }

                $entry['score_data']['score'] = $baseScore;
                $decorated[] = [
                    'entry' => $entry,
                    'position' => $positionById[$productId],
                    'score' => $baseScore,
                    'index' => $index,
                ];
            }

            usort($decorated, static fn (array $a, array $b): int => ($b['score'] <=> $a['score']) ?: ($a['index'] <=> $b['index']));

            $poolsByCategory[$cat] = array_values(array_map(static fn (array $d): array => $d['entry'], $decorated));
        }

        return [$poolsByCategory, 'python', $latencyMs];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeSurvivorProduct(V2Product $product): array
    {
        $sections = [];

        foreach (($product->sections ?? []) as $section) {
            $components = [];
            foreach (($section->components ?? []) as $component) {
                $components[] = [
                    'canonical_material' => $component->canonical_material,
                    'material_class' => $component->material_class,
                    'percentage' => $component->percentage,
                    'base_fiber' => $component->base_fiber,
                    'taxonomy_status' => $component->taxonomy_status,
                    'sourcing_modifier' => $component->sourcing_modifier,
                    'treatment_modifier' => $component->treatment_modifier,
                    'fiber_variant_modifier' => $component->fiber_variant_modifier,
                    'decomposition_status' => $component->decomposition_status,
                    'source_text' => $component->source_text,
                    'provenance' => ['raw_label' => $component->source_text],
                ];
            }

            $sections[] = [
                'contact_likelihood' => $section->contact_likelihood,
                'components' => $components,
            ];
        }

        return [
            'product_id' => $product->product_id,
            'category' => $product->category,
            'subcategory' => $product->subcategory,
            'color_families' => is_array($product->color_families) ? $product->color_families : [],
            'sections' => $sections,
        ];
    }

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
                'fetched_at' => $meta['fetched_at'] ?? null,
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
        string $weatherTag,
        bool $isHeatSensitive = false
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

        $heatSensitiveFormal = $activity === 'formal' && ($weatherTag === 'hot_humid' || $isHeatSensitive);
        $suggestOuter = in_array($weatherTag, ['cool_windy', 'rainy'], true)
            || $activity === 'indoor_ac'
            || ($activity === 'formal' && ! $heatSensitiveFormal);
        $candidates = [];

        $topCount = count($tops);
        $bottomCount = count($bottoms);
        $outerCount = count($outers);
        $outerCursor = 0;

        // 1. Top + Bottom (+ optional Outer)
        foreach ($tops as $tIdx => $top) {
            foreach ($bottoms as $bIdx => $bottom) {
                $combo = [$top, $bottom];
                if ($suggestOuter && $outerCount > 0) {
                    for ($oOffset = 0; $oOffset < $outerCount; $oOffset++) {
                        $outer = $outers[($outerCursor + $oOffset) % $outerCount];
                        if ($this->hasUniqueProductIds([$top, $bottom, $outer])) {
                            $candidates[] = ['type' => 'top_bottom_outer', 'items' => [$top, $bottom, $outer]];
                            $outerCursor++;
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
            if ($suggestOuter && $outerCount > 0) {
                for ($oOffset = 0; $oOffset < $outerCount; $oOffset++) {
                    $outer = $outers[($outerCursor + $oOffset) % $outerCount];
                    if ($this->hasUniqueProductIds([$onePiece, $outer])) {
                        $candidates[] = ['type' => 'one_piece_outer', 'items' => [$onePiece, $outer]];
                        $outerCursor++;
                        break;
                    }
                }
            }
            $candidates[] = ['type' => 'one_piece', 'items' => [$onePiece]];
        }

        // 3. Final eligibility invariant: for light_exercise, every item in every
        //    assembled outfit must still pass the activity eligibility check.
        //    This guards against any item that entered the pool via a path that
        //    did not apply the activity filter (e.g. Python re-ranking fallback).
        if ($activity === 'light_exercise') {
            $candidates = array_values(array_filter($candidates, function (array $outfit): bool {
                foreach ($outfit['items'] as $item) {
                    /** @var V2Product $product */
                    $product = $item['product'];
                    if (! LightExerciseEligibility::isEligible(
                        is_string($product->subcategory) ? $product->subcategory : null,
                        is_array($product->style_tags) ? $product->style_tags : [],
                        (string) ($product->category ?? '')
                    )) {
                        return false;
                    }
                }
                return true;
            }));
        }

        return $candidates;
    }

    /**
     * Lightweight DB::table() chunk scan matching exact V2EligibilityGate, V2MaterialMatcher,
     * scoreSingleProduct, and PreferenceAdaptationService arithmetic without Eloquent model hydration.
     *
     * @param  list<string>  $supportedCats
     * @param  list<string>  $excludeProductIds
     * @param  list<string>  $preferredMaterials
     * @param  list<string>  $avoidedMaterials
     * @param  list<string>  $preferredColors
     * @param  list<string>  $fitPreferences
     * @param  list<string>  $avoidedFits
     * @param  list<string>  $triggerPreferences
     * @param  array<string, float>  $adaptiveWeightMap
     * @return array<string, list<array{id: int, product_id: string, score: float}>>
     */
    protected function scanAndRankCandidatePools(
        array $supportedCats,
        array $excludeProductIds,
        bool $strictPriceFilter,
        ?float $maxPrice,
        array $preferredMaterials,
        array $avoidedMaterials,
        bool $strictExcludeAllLayers,
        array $preferredColors,
        array $fitPreferences,
        array $avoidedFits,
        array $triggerPreferences,
        ?string $breathabilityPreference,
        ?ComfortProfile $profile,
        array $adaptiveWeightMap,
        string $weatherTag,
        string $activity,
        bool $isBaseline,
        int $candidateLimit,
        int $chunkSize
    ): array {
        $eligibleStatuses = config('recommendation.eligible_statuses', ['verified_eligible', 'valid_unverified']);
        $weights = config('recommendation.experimental_weights', []);
        $verifiedBonus = (float) ($weights['verified_tier_bonus'] ?? 1000.0);
        $contactWeights = $weights['contact_weights'] ?? [
            'likely_direct' => 1.0,
            'possible_direct' => 0.75,
            'unknown' => 0.50,
            'unlikely_direct' => 0.25,
        ];
        $matScale = (float) ($weights['material_match_scale'] ?? 20.0);
        $unlikelyPenalty = (float) ($weights['unlikely_direct_avoided_penalty'] ?? -10.0);
        $unknownContactPenalty = (float) ($weights['unknown_contact_penalty'] ?? -2.0);
        $colorBonus = (float) ($weights['color_match_bonus'] ?? 3.0);
        $softPriceWithin = (float) ($weights['soft_price_within_bonus'] ?? 3.0);
        $softPriceOver = (float) ($weights['soft_price_over_penalty'] ?? -5.0);
        $fitBonus = (float) ($weights['fit_match_bonus'] ?? 2.0);

        $prefMatSet = array_flip(array_values(array_unique(array_map('strtolower', $preferredMaterials))));
        $avoidMatSet = array_flip(array_values(array_unique(array_map('strtolower', $avoidedMaterials))));
        $prefColorSet = array_flip(array_values(array_unique(array_map('strtolower', $preferredColors))));
        $fitPrefSet = array_flip(array_values(array_unique(array_map('strtolower', $fitPreferences))));
        $avoidFitSet = array_flip($avoidedFits);
        $hasPrefMat = ! empty($prefMatSet);
        $hasAvoidMat = ! empty($avoidMatSet);
        $hasPrefColor = ! empty($prefColorSet);
        $hasFitPref = ! empty($fitPrefSet);
        $hasAvoidFit = ! empty($avoidFitSet);
        $hasAdaptive = ! $isBaseline && ! empty($adaptiveWeightMap);
        $softMaxPrice = $isBaseline ? null : $maxPrice;
        $heatAware = in_array('heat_sensitive', $triggerPreferences, true) || $breathabilityPreference === 'high';
        $frictionAware = in_array('friction_sensitive', $triggerPreferences, true);

        $pools = [];
        foreach ($supportedCats as $cat) {
            $pools[$cat] = [];
        }

        $excludeDemoLocal = DB::table('v2_products')
            ->where('source_dataset', '!=', 'demo_local')
            ->exists();

        $lastId = 0;

        while (true) {
            $q = DB::table('v2_products')
                ->select([
                    'id',
                    'product_id',
                    'product_name',
                    'category',
                    'subcategory',
                    'style_tags',
                    'price_amount',
                    'color_families',
                    'fit_type',
                    'pattern',
                    'material_eligibility',
                    'formal_verification_status',
                ])
                ->whereIn('material_eligibility', $eligibleStatuses)
                ->whereIn('category', $supportedCats)
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->limit($chunkSize);

            if ($excludeDemoLocal) {
                $q->where('source_dataset', '!=', 'demo_local');
            }

            if (! empty($excludeProductIds)) {
                $q->whereNotIn('product_id', $excludeProductIds);
            }
            if (($profile?->catalog_scope ?? 'all') === 'unisex') {
                $q->where('target_gender', 'unisex');
            }
            if ($strictPriceFilter && $maxPrice !== null) {
                $q->whereNotNull('price_amount')
                    ->where('price_amount', '<=', (float) $maxPrice);
            }

            $rows = $q->get();
            if ($rows->isEmpty()) {
                break;
            }

            $minPid = (int) $rows->first()->id;
            $maxPid = (int) $rows->last()->id;
            $lastId = $maxPid;

            // Fetch sections + components for this contiguous ID window via single indexed range join
            $sectionsByProduct = [];
            $secRows = DB::table('v2_material_sections')
                ->select(['id', 'v2_product_id', 'contact_likelihood'])
                ->whereBetween('v2_product_id', [$minPid, $maxPid])
                ->orderBy('id')
                ->get();
            $minSid = null;
            $maxSid = null;
            foreach ($secRows as $sr) {
                $sid = (int) $sr->id;
                if ($minSid === null || $sid < $minSid) {
                    $minSid = $sid;
                }
                if ($maxSid === null || $sid > $maxSid) {
                    $maxSid = $sid;
                }
                $sectionsByProduct[(int) $sr->v2_product_id][] = $sr;
            }

            $componentsBySection = [];
            if ($minSid !== null && $maxSid !== null) {
                $compRows = DB::table('v2_material_components')
                    ->select([
                        'v2_material_section_id',
                        'canonical_material',
                        'material_class',
                        'percentage',
                        'base_fiber',
                        'taxonomy_status',
                        'decomposition_status',
                    ])
                    ->whereBetween('v2_material_section_id', [$minSid, $maxSid])
                    ->orderBy('id')
                    ->get();
                foreach ($compRows as $cr) {
                    $componentsBySection[(int) $cr->v2_material_section_id][] = $cr;
                }
            }

            foreach ($rows as $row) {
                // 1. Exact V2EligibilityGate check
                $eligStatus = (string) ($row->material_eligibility ?? '');
                $formalStatus = (string) ($row->formal_verification_status ?? 'not_ratified');
                if ($eligStatus === 'verified_eligible' && $formalStatus === 'ratified') {
                    $tierBonus = $verifiedBonus;
                } elseif ($eligStatus === 'valid_unverified') {
                    $tierBonus = 0.0;
                } else {
                    continue;
                }

                // 1a. Light-exercise activity eligibility (hard exclusion + sportswear bonus).
                $activityTier = null;
                if ($activity === 'light_exercise') {
                    $rawStyleTags = $row->style_tags;
                    $decodedTags = [];
                    if (is_string($rawStyleTags) && $rawStyleTags !== '' && $rawStyleTags !== '[]') {
                        $decoded = json_decode($rawStyleTags, true);
                        if (is_array($decoded)) {
                            foreach ($decoded as $t) {
                                if (is_string($t) && $t !== '') {
                                    $decodedTags[] = $t;
                                }
                            }
                        }
                    } elseif (is_array($rawStyleTags)) {
                        foreach ($rawStyleTags as $t) {
                            if (is_string($t) && $t !== '') {
                                $decodedTags[] = $t;
                            }
                        }
                    }
                    $activityTier = LightExerciseEligibility::evaluate(
                        is_string($row->subcategory) ? $row->subcategory : null,
                        $decodedTags,
                        (string) ($row->category ?? '')
                    );
                    if ($activityTier === LightExerciseEligibility::TIER_UNSUITABLE) {
                        continue;
                    }
                }

                // 2. Mandatory fit hard filter (never guesses when fit_type is null)
                $normFit = is_string($row->fit_type) ? strtolower(trim($row->fit_type)) : '';
                if ($hasAvoidFit && $normFit !== '' && isset($avoidFitSet[$normFit])) {
                    continue;
                }

                // 3. Exact V2MaterialMatcher evaluation
                $pSections = $sectionsByProduct[(int) $row->id] ?? [];
                $hardExcluded = false;
                $hasUnknownContact = false;
                $hasUnlikelyAvoided = false;
                $secScoreSum = 0.0;
                $secCount = 0;
                $productMaterials = [];

                foreach ($pSections as $sec) {
                    $contact = V2MaterialMatcher::normalizeContactLikelihood($sec->contact_likelihood);
                    $cWeight = (float) ($contactWeights[$contact] ?? 0.50);
                    if ($contact === 'unknown') {
                        $hasUnknownContact = true;
                    }

                    $secPrefScore = 0.0;
                    $comps = $componentsBySection[(int) $sec->id] ?? [];
                    foreach ($comps as $comp) {
                        if (
                            $comp->taxonomy_status === 'uncertain_review'
                            || $comp->decomposition_status === 'uncertain'
                            || $comp->decomposition_status === 'unsupported'
                            || $comp->material_class === 'uncertain'
                        ) {
                            $hardExcluded = true;
                            break 2;
                        }

                        $canon = is_string($comp->canonical_material) ? strtolower($comp->canonical_material) : '';
                        $base = is_string($comp->base_fiber) ? strtolower($comp->base_fiber) : '';
                        $mClass = is_string($comp->material_class) ? strtolower($comp->material_class) : '';

                        if ($hasAdaptive && $canon !== '') {
                            $productMaterials[] = $canon;
                        }

                        if ($hasAvoidMat && (
                            ($base !== '' && isset($avoidMatSet[$base]))
                            || ($canon !== '' && isset($avoidMatSet[$canon]))
                            || ($mClass !== '' && isset($avoidMatSet[$mClass]))
                        )) {
                            if (! $strictExcludeAllLayers && $contact === 'unlikely_direct') {
                                $hasUnlikelyAvoided = true;
                            } else {
                                $hardExcluded = true;
                                break 2;
                            }
                        }

                        if ($hasPrefMat && (
                            ($base !== '' && isset($prefMatSet[$base]))
                            || ($canon !== '' && isset($prefMatSet[$canon]))
                            || ($mClass !== '' && isset($prefMatSet[$mClass]))
                        )) {
                            $pct = (float) ($comp->percentage ?? 0.0);
                            $pctRatio = max(0.0, min(1.0, $pct / 100.0));
                            $secPrefScore += $pctRatio * $cWeight * $matScale;
                        }
                    }

                    $secScoreSum += $secPrefScore;
                    $secCount++;
                }

                if ($hardExcluded) {
                    continue;
                }

                $matScore = $secCount > 0 ? round($secScoreSum / $secCount, 4) : 0.0;
                $score = $tierBonus
                    + $matScore
                    + ($hasUnknownContact ? $unknownContactPenalty : 0.0)
                    + ($hasUnlikelyAvoided ? $unlikelyPenalty : 0.0);

                // 4a. Sportswear priority bonus for light_exercise.
                // Applied after material scoring but before color/price/fit adjustments
                // so it ranks sportswear above casual without overriding hard exclusions
                // or avoided-material constraints (those already fired above).
                if ($activityTier === LightExerciseEligibility::TIER_SPORTSWEAR) {
                    $score += LightExerciseEligibility::SPORTSWEAR_BONUS;
                }

                // 4. Decode colors once only when needed for color bonus or adaptive weights
                $prodColors = [];
                if (($hasPrefColor || $hasAdaptive) && is_string($row->color_families) && $row->color_families !== '' && $row->color_families !== '[]') {
                    $decoded = json_decode($row->color_families, true);
                    if (is_array($decoded)) {
                        foreach ($decoded as $c) {
                            if (is_string($c) && $c !== '') {
                                $prodColors[] = strtolower($c);
                            }
                        }
                    }
                }

                if ($hasAdaptive) {
                    $adaptiveEval = $this->adaptationService->scoreProduct([
                        'material' => $productMaterials,
                        'color_family' => $prodColors,
                        'pattern' => is_string($row->pattern) ? strtolower(trim($row->pattern)) : 'unknown',
                        'fit_type' => $normFit !== '' ? $normFit : 'unknown',
                    ], $profile, $adaptiveWeightMap);
                    $score += $adaptiveEval['score'];
                }

                if ($hasPrefColor) {
                    foreach ($prodColors as $pc) {
                        if (isset($prefColorSet[$pc])) {
                            $score += $colorBonus;
                            break;
                        }
                    }
                }

                if ($softMaxPrice !== null && ! $strictPriceFilter && $row->price_amount !== null) {
                    $score += ((float) $row->price_amount <= $softMaxPrice) ? $softPriceWithin : $softPriceOver;
                }

                if ($hasFitPref && $normFit !== '' && isset($fitPrefSet[$normFit])) {
                    $score += $fitBonus;
                }

                $cat = (string) $row->category;
                if ($heatAware && $weatherTag === 'hot_humid' && strtolower($cat) === 'outer') {
                    $score -= 2.0;
                }
                if ($frictionAware && $normFit === 'fitted') {
                    $score -= 2.0;
                }

                $subcat = is_string($row->subcategory ?? null) ? $row->subcategory : null;
                $prodName = is_string($row->product_name ?? null) ? $row->product_name : null;
                $score += $this->scoreActivitySuitability($cat, $subcat, $activity, $weatherTag, $prodName)['score'];

                if (isset($pools[$cat])) {
                    $this->insertRawCandidateIntoPool($pools[$cat], [
                        'id' => (int) $row->id,
                        'product_id' => (string) $row->product_id,
                        'score' => $score,
                    ], $candidateLimit);
                }
            }
        }

        return $pools;
    }

    /**
     * @param  list<array{id: int, product_id: string, score: float}>  $pool
     * @param  array{id: int, product_id: string, score: float}  $candidate
     */
    protected function insertRawCandidateIntoPool(array &$pool, array $candidate, int $limit): void
    {
        $count = count($pool);
        if ($count >= $limit) {
            $worst = $pool[$count - 1];
            $diff = $candidate['score'] - $worst['score'];
            if (abs($diff) >= 1e-9 ? $diff <= 0 : strcmp($candidate['product_id'], $worst['product_id']) >= 0) {
                return;
            }
        }

        $low = 0;
        $high = $count - 1;
        $pos = $count;

        while ($low <= $high) {
            $mid = (int) (($low + $high) / 2);
            $diff = $candidate['score'] - $pool[$mid]['score'];
            $better = abs($diff) >= 1e-9 ? $diff > 0 : strcmp($candidate['product_id'], $pool[$mid]['product_id']) < 0;
            if ($better) {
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
     * Evaluate deterministic activity-suitability bonus/penalty from catalog subcategory.
     * Returns 0.0 cleanly when subcategory is null/unknown so existing behavior stays unchanged.
     *
     * @return array{score: float, matched: bool, reason: ?string}
     */
    protected function scoreActivitySuitability(
        ?string $category,
        ?string $subcategory,
        string $activity,
        string $weatherTag = 'mild',
        ?string $productName = null
    ): array {
        $sub = strtolower(trim((string) $subcategory));
        $name = strtolower(trim((string) $productName));
        $haystack = trim($sub.' '.$name);
        if ($haystack === '') {
            return ['score' => 0.0, 'matched' => false, 'reason' => null];
        }

        $officePositive = config('activity_keywords.office_positive', [
            'blazer', 'suit', 'tailored', 'trouser', 'trousers',
            'chino', 'oxford', 'shirt', 'blouse', 'polo', 'cardigan',
        ]);
        $officeNegative = config('activity_keywords.office_negative', [
            't-shirt', 't-shirts', 'jogger', 'joggers', 'beach',
            'scoop back', 'checkerboard', 'satin maxi', 'slip', 'mini',
        ]);
        $dressParty = config('activity_keywords.dress_party', ['maxi', 'midi', 'satin', 'slip', 'mini']);
        $officeDressExceptions = config('activity_keywords.office_dress_exceptions', ['shirt dress', 'blazer dress']);

        // Longest tokens first so "t-shirt" does not match "shirt" and "shirt dress" precedes "dress".
        $activityTokens = [
            'formal' => [
                'strong' => $officePositive,
                'mild' => array_merge($officeDressExceptions, ['skirt', 'skirts', 'coat', 'coats']),
                'mismatch' => array_merge($officeNegative, [
                    't-shirt dress', 'legging shorts', 'sports top', 'sports', 'sport',
                    'activewear', 'leggings', 'legging', 'hoodie', 'sweatshirt', 'shorts',
                    'crop tops', 'crop', 'vest', 'cami',
                ]),
                'strong_score' => 9.0,
                'mismatch_score' => -10.0,
                'reason' => 'Siluet dan potongan busana selaras untuk pertemuan formal.',
            ],
            'campus_work' => [
                'strong' => $officePositive,
                'mild' => array_merge($officeDressExceptions, ['shacket', 'jumper', 'jeans', 'skirt', 'skirts']),
                'mismatch' => array_merge($officeNegative, [
                    'legging shorts', 'sports top', 'sports', 'sport', 'activewear',
                    'crop tops', 'crop', 'cami top', 'cami', 'vest',
                ]),
                'strong_score' => 6.0,
                'mismatch_score' => -6.0,
                'reason' => 'Potongan rapi dan nyaman dipakai untuk mobilitas kerja atau kampus.',
            ],
            'indoor_ac' => [
                'strong' => ['coats & jackets', 'midi dress', 'maxi dress', 'cardigan', 'jumper', 'blazer', 'jacket', 'jackets', 'shacket', 'coat', 'coats', 'sweater', 'trousers', 'flares', 'jeans', 'blouse', 'shirt'],
                'mild' => ['t-shirts', 't-shirt', 'joggers', 'dress', 'dresses', 'tops', 'top'],
                'mismatch' => ['legging shorts', 'mini skirt', 'shorts', 'crop tops', 'crop', 'cami top', 'cami'],
                'strong_score' => 6.0,
                'mismatch_score' => -5.0,
                'reason' => 'Potongan tertutup dan lapisan nyaman cocok untuk ruangan ber-AC.',
            ],
            'light_exercise' => [
                'strong' => [],
                'mild' => [],
                'mismatch' => ['shirt dress', 'maxi dress', 'midi dress', 'blazer', 'suit', 'coat', 'coats'],
                'strong_score' => 0.0,
                'mismatch_score' => -6.0,
                'reason' => 'Potongan aktif mendukung ruang gerak bebas untuk olahraga ringan.',
            ],
            'casual_outdoor' => [
                'strong' => ['t-shirt dress', 't-shirts', 't-shirt', 'mini dress', 'midi dress', 'mini skirt', 'shorts', 'jeans', 'shacket', 'vest', 'cami top', 'cami', 'tops', 'top'],
                'mild' => ['shirt dress', 'cardigan', 'skirt', 'skirts', 'shirt', 'blouse', 'jumpsuit', 'dress', 'dresses', 'flares'],
                'mismatch' => ['suit', 'blazer', 'coat', 'coats', 'sports top', 'sports', 'joggers', 'jogger', 'leggings', 'legging'],
                'strong_score' => 6.0,
                'mismatch_score' => -6.0,
                'reason' => 'Model santai mendukung sirkulasi udara dan aktivitas kasual di luar ruangan.',
            ],
        ];

        $rules = $activityTokens[$activity] ?? null;
        if ($rules === null) {
            return ['score' => 0.0, 'matched' => false, 'reason' => null];
        }

        $score = 0.0;
        $matched = false;
        $reason = null;

        $checkList = static function (string $target, array $tokens): bool {
            foreach ($tokens as $token) {
                $t = strtolower(trim((string) $token));
                if ($t === '') {
                    continue;
                }
                if ($target === $t || preg_match('/(?<![a-z0-9-])'.preg_quote($t, '/').'(?![a-z0-9-])/i', $target) === 1) {
                    return true;
                }
            }

            return false;
        };

        if (in_array($activity, ['formal', 'campus_work'], true)) {
            $isOfficeDressException = $checkList($haystack, $officeDressExceptions);
            $isOnePieceParty = strtolower((string) $category) === 'one_piece'
                && ! $isOfficeDressException
                && $checkList($haystack, $dressParty);

            if ($isOnePieceParty) {
                $score = -12.0;
            } elseif ($checkList($haystack, $rules['mismatch'])) {
                $score = (float) $rules['mismatch_score'];
            } elseif ($checkList($haystack, $rules['strong'])) {
                $score = (float) $rules['strong_score'];
                $matched = true;
                $reason = $rules['reason'];
            } elseif ($checkList($haystack, $rules['mild'])) {
                $score = 2.0;
                $matched = true;
                $reason = $rules['reason'];
            }
        } elseif ($sub !== '') {
            if ($checkList($sub, $rules['strong'])) {
                $score = (float) $rules['strong_score'];
                $matched = true;
                $reason = $rules['reason'];
            } elseif ($checkList($sub, $rules['mismatch'])) {
                $score = (float) $rules['mismatch_score'];
            } elseif ($checkList($sub, $rules['mild'])) {
                $score = 2.0;
                $matched = true;
                $reason = $rules['reason'];
            }
        }

        if ($activity === 'casual_outdoor' && $weatherTag === 'hot_humid' && strtolower((string) $category) === 'outer') {
            $score -= 2.0;
        }

        return ['score' => $score, 'matched' => $matched, 'reason' => $reason];
    }

    /**
     * Select up to $maxResults diverse outfits, avoiding repeating the exact same primary garment first.
     * Falls back to remaining ranked combinations if catalog variety is smaller than $maxResults.
     *
     * @param  array<int, array<string, mixed>>  $rankedOutfits
     * @return array<int, array<string, mixed>>
     */
    protected function selectDiverseTopOutfits(array $rankedOutfits, int $maxResults): array
    {
        if (count($rankedOutfits) <= $maxResults) {
            return $rankedOutfits;
        }

        $selected = [];
        $usedKeys = [];
        $usedAnyProductIds = [];
        $usedPrimaryIds = [];

        foreach ($rankedOutfits as $idx => $outfit) {
            $items = $outfit['items'] ?? [];
            $conflict = false;
            foreach ($items as $it) {
                $pid = $it['product']->product_id ?? null;
                if ($pid !== null && isset($usedAnyProductIds[$pid])) {
                    $conflict = true;
                    break;
                }
            }
            if ($conflict) {
                continue;
            }

            $selected[] = $outfit;
            $usedKeys[$idx] = true;
            $primaryId = $items[0]['product']->product_id ?? null;
            if ($primaryId !== null) {
                $usedPrimaryIds[$primaryId] = true;
            }
            foreach ($items as $it) {
                $pid = $it['product']->product_id ?? null;
                if ($pid !== null) {
                    $usedAnyProductIds[$pid] = true;
                }
            }

            if (count($selected) >= $maxResults) {
                return $selected;
            }
        }

        foreach ($rankedOutfits as $idx => $outfit) {
            if (isset($usedKeys[$idx])) {
                continue;
            }
            $primaryId = $outfit['items'][0]['product']->product_id ?? null;
            if ($primaryId !== null && isset($usedPrimaryIds[$primaryId])) {
                continue;
            }

            $selected[] = $outfit;
            $usedKeys[$idx] = true;
            if ($primaryId !== null) {
                $usedPrimaryIds[$primaryId] = true;
            }

            if (count($selected) >= $maxResults) {
                return $selected;
            }
        }

        foreach ($rankedOutfits as $idx => $outfit) {
            if (isset($usedKeys[$idx])) {
                continue;
            }
            $selected[] = $outfit;
            if (count($selected) >= $maxResults) {
                break;
            }
        }

        return $selected;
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

            $activityScores = [];
            $activityReasons = [];
            foreach ($items as $it) {
                $prod = $it['product'];
                if ($activity === 'light_exercise') {
                    $lightTier = LightExerciseEligibility::evaluate(
                        is_string($prod->subcategory) ? $prod->subcategory : null,
                        is_array($prod->style_tags) ? $prod->style_tags : [],
                        (string) ($prod->category ?? '')
                    );
                    if ($lightTier === LightExerciseEligibility::TIER_SPORTSWEAR) {
                        $activityScores[] = LightExerciseEligibility::SPORTSWEAR_BONUS;
                        $activityReasons[] = 'Potongan aktif mendukung ruang gerak bebas untuk olahraga ringan.';
                        continue;
                    }
                }
                $actEval = $this->scoreActivitySuitability($prod->category, $prod->subcategory ?? null, $activity, $weatherTag, $prod->product_name ?? null);
                $activityScores[] = $actEval['score'];
                if ($actEval['reason'] !== null) {
                    $activityReasons[] = $actEval['reason'];
                }
            }
            $avgActivityScore = ! empty($activityScores) ? (array_sum($activityScores) / count($activityScores)) * 1.5 : 0.0;

            $hasOuter = in_array($cand['type'], ['top_bottom_outer', 'one_piece_outer'], true);
            $contextBonus = 0.0;
            if ($suggestOuter && $hasOuter) {
                $contextBonus = $layerBonus;
            } elseif (! $suggestOuter && $weatherTag === 'hot_humid' && ! $hasOuter) {
                $contextBonus = $layerBonus;
            }

            if (in_array($activity, ['formal', 'campus_work'], true)) {
                if ($cand['type'] === 'top_bottom_outer') {
                    $contextBonus += ($activity === 'formal' && $suggestOuter) ? 8.0 : 5.0;
                } elseif ($cand['type'] === 'top_bottom') {
                    $contextBonus += 5.0;
                } else {
                    $contextBonus -= 5.0;
                }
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
                'activity_reasons' => array_values(array_unique($activityReasons)),
                'internal_score' => $avgScore + $avgActivityScore + $contextBonus + (float) $harmonyEval['harmony_score'],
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
        foreach ($outfit['activity_reasons'] ?? [] as $ar) {
            $reasons[] = $ar;
        }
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
                'subcategory' => $p->subcategory,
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

        $activityLabels = [
            'casual_outdoor' => 'Kasual Luar Ruangan',
            'campus_work' => 'Kerja / Kampus',
            'indoor_ac' => 'Ruangan Ber-AC',
            'light_exercise' => 'Olahraga Ringan',
            'formal' => 'Pertemuan Formal',
        ];
        $activityLabel = $activityLabels[$activity] ?? ucwords(str_replace('_', ' ', $activity));

        return [
            'outfit_type' => $outfit['type'],
            'evaluation_mode' => $evaluationMode,
            'products' => $productsPayload,
            'headline' => $mode === 'browse'
                ? "Pilihan Katalog untuk Aktivitas {$activityLabel}"
                : "Rekomendasi Outfit untuk Aktivitas {$activityLabel}",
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
