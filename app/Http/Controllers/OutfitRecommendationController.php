<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecommendationRequest;
use App\Http\Requests\SaveOutfitRequest;
use App\Http\Requests\SaveV2OutfitRequest;
use App\Models\ComfortProfile;
use App\Models\Outfit;
use App\Models\Region;
use App\Services\Recommendation\OutfitRecommendationService;
use App\Services\Recommendation\V2\V2OutfitPersistenceService;
use App\Services\Recommendation\V2\V2RecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OutfitRecommendationController extends Controller
{
    public function __construct(
        protected OutfitRecommendationService $recommendationService
    ) {}

    /**
     * Show recommendation workspace page with live weather and suggestions.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $regions = Region::orderBy('province_name')->orderBy('city_name')->get();
        $comfortProfile = $user->comfortProfile()->first();

        $regionCode = $this->resolveRegionCode($request, $comfortProfile?->default_region_code);
        $activity = (string) $request->input('activity', 'casual_outdoor');

        $excludeGarmentIds = $request->input('exclude_garment_ids', []);
        if (is_string($excludeGarmentIds)) {
            $excludeGarmentIds = array_filter(array_map('intval', explode(',', $excludeGarmentIds)));
        }

        $recommendationData = null;
        if ($regionCode && Region::where('adm4_code', $regionCode)->exists()) {
            $recommendationData = $this->recommendationService->getRecommendations($user, $regionCode, $activity, $excludeGarmentIds);
        }

        return Inertia::render('outfits/recommend', [
            'regions' => $regions,
            'selectedRegionCode' => $regionCode,
            'selectedActivity' => $activity,
            'recommendationData' => $recommendationData,
            'hasComfortProfile' => $comfortProfile !== null,
        ]);
    }

    /**
     * Show V2 recommendation workspace page (AJAX-driven planner).
     */
    public function plannerV2(Request $request): Response
    {
        $user = $request->user();
        $regions = Region::orderBy('province_name')->orderBy('city_name')->get();
        $comfortProfile = $user->comfortProfile()->first();
        $profileDefaultRegion = $comfortProfile?->default_region_code;
        $regionCode = $this->resolveRegionCode($request, $profileDefaultRegion);
        $activity = (string) $request->input('activity', 'casual_outdoor');

        return Inertia::render('outfits/planner-v2', [
            'regions' => $regions,
            'selectedRegionCode' => $regionCode,
            'profileDefaultRegionCode' => $profileDefaultRegion,
            'selectedActivity' => $activity,
            'hasComfortProfile' => $comfortProfile !== null,
        ]);
    }

    /**
     * Show single-slot outfit customization workspace for a selected V2 option.
     */
    public function customizeV2(
        Request $request,
        V2OutfitPersistenceService $persistenceService
    ): Response {
        $user = $request->user();
        $regions = Region::orderBy('province_name')->orderBy('city_name')->get();
        $comfortProfile = $user->comfortProfile()->first();
        $profileDefaultRegion = $comfortProfile?->default_region_code;
        $regionCode = $this->resolveRegionCode($request, $profileDefaultRegion);
        $activity = (string) $request->input('activity', 'casual_outdoor');

        return Inertia::render('outfits/customize-v2', [
            'regions' => $regions,
            'selectedRegionCode' => $regionCode,
            'selectedActivity' => $activity,
            'hasComfortProfile' => $comfortProfile !== null,
            'profileSummary' => $this->serializeProfileSummary($comfortProfile),
            'initialOption' => null,
            'editingOutfit' => null,
            'savedWardrobeCandidates' => $persistenceService->getSavedWardrobeCandidates($user),
        ]);
    }

    /**
     * Show unified Mix & Match customization workspace hydrated from a saved V2 outfit.
     */
    public function customizeSavedV2(
        Request $request,
        Outfit $outfit,
        V2OutfitPersistenceService $persistenceService
    ): Response|RedirectResponse {
        Gate::authorize('update', $outfit);

        if (($outfit->catalog_version ?? 'v0') !== 'v2') {
            $message = 'Outfit katalog lama (V0) belum mendukung Mix & Match per bagian.';
            Inertia::flash('toast', ['type' => 'warning', 'message' => $message]);

            return redirect()->route('outfits.show', $outfit->id)
                ->with('status', $message);
        }

        $outfit->load(['weatherSnapshot']);
        $user = $request->user();
        $regions = Region::orderBy('province_name')->orderBy('city_name')->get();
        $comfortProfile = $user->comfortProfile()->first();
        $profileDefaultRegion = $comfortProfile?->default_region_code;
        $regionCode = $outfit->region_code ?: $this->resolveRegionCode($request, $profileDefaultRegion);
        $activity = (string) ($outfit->activity ?: 'casual_outdoor');
        $context = is_array($outfit->v2_context) ? $outfit->v2_context : [];

        return Inertia::render('outfits/customize-v2', [
            'regions' => $regions,
            'selectedRegionCode' => $regionCode,
            'selectedActivity' => $activity,
            'hasComfortProfile' => $comfortProfile !== null,
            'profileSummary' => $this->serializeProfileSummary($comfortProfile),
            'initialOption' => $persistenceService->hydrateCustomizeOption($outfit),
            'editingOutfit' => [
                'id' => $outfit->id,
                'activity' => $activity,
                'region_code' => $regionCode,
                'has_feedback' => $outfit->feedback()->exists(),
                'updated_at' => $outfit->updated_at?->toIso8601String(),
                'mode' => (string) ($context['mode'] ?? 'personalized'),
                'weather_source_type' => (string) ($context['weather_source_type'] ?? 'fallback_mild'),
                'weather_tag' => $context['weather_tag'] ?? null,
                'weather_snapshot_id' => $outfit->weather_snapshot_id,
                'weather' => $outfit->weatherSnapshot ? [
                    'temperature' => $outfit->weatherSnapshot->temperature,
                    'humidity' => $outfit->weatherSnapshot->humidity,
                    'weather_desc' => $outfit->weatherSnapshot->weather_desc,
                ] : null,
            ],
            'savedWardrobeCandidates' => $persistenceService->getSavedWardrobeCandidates($user, $outfit->id),
        ]);
    }

    private function serializeProfileSummary(?ComfortProfile $profile): ?array
    {
        if (! $profile) {
            return null;
        }

        return [
            'trigger_preferences' => $profile->trigger_preferences ?? [],
            'fit_preferences' => $profile->fit_preferences ?? [],
            'breathability_preference' => $profile->breathability_preference,
            'preferred_materials' => $profile->preferred_materials ?? [],
            'avoided_materials' => $profile->avoided_materials ?? [],
            'default_region_code' => $profile->default_region_code,
            'catalog_scope' => $profile->catalog_scope ?? 'all',
            'updated_at' => $profile->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Resolve active region code with explicit query override taking precedence over saved profile default.
     */
    private function resolveRegionCode(Request $request, ?string $profileDefaultRegion): string
    {
        if ($request->filled('region_code')) {
            return (string) $request->input('region_code');
        }

        if ($profileDefaultRegion && Region::where('adm4_code', $profileDefaultRegion)->exists()) {
            return $profileDefaultRegion;
        }

        return '33.74.10.1001';
    }

    /**
     * JSON API endpoint for generating recommendations dynamically.
     */
    public function recommend(RecommendationRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $data = $this->recommendationService->getRecommendations(
            $user,
            $validated['region_code'],
            $validated['activity'],
            $validated['exclude_garment_ids'] ?? []
        );

        return response()->json($data);
    }

    /**
     * JSON API endpoint for V2 Material Schema recommendations (personalized or browse mode).
     */
    public function recommendV2(Request $request, V2RecommendationService $v2Service): JsonResponse
    {
        $validated = $request->validate([
            'region_code' => ['nullable', 'string', 'exists:regions,adm4_code'],
            'activity' => [
                'nullable',
                'string',
                Rule::in(['campus_work', 'casual_outdoor', 'indoor_ac', 'light_exercise', 'formal']),
            ],
            'category' => ['nullable', 'string', 'max:64'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'strict_price_filter' => ['nullable', 'boolean'],
            'preferred_colors' => ['nullable', 'array'],
            'preferred_colors.*' => ['string', 'max:64'],
            'preferred_materials' => ['nullable', 'array'],
            'preferred_materials.*' => ['string', 'max:64'],
            'avoided_materials' => ['nullable', 'array'],
            'avoided_materials.*' => ['string', 'max:64'],
            'exclude_product_ids' => ['nullable', 'array'],
            'exclude_product_ids.*' => ['string', 'max:128'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:10'],
            'evaluation_mode' => ['nullable', 'string', Rule::in([
                V2RecommendationService::EVALUATION_MODE_COMPLETE,
                V2RecommendationService::EVALUATION_MODE_BASELINE,
            ])],
        ]);

        $overrides = array_filter([
            'category' => $validated['category'] ?? null,
            'max_price' => $validated['max_price'] ?? null,
            'strict_price_filter' => $validated['strict_price_filter'] ?? null,
            'preferred_colors' => $validated['preferred_colors'] ?? null,
            'preferred_materials' => $validated['preferred_materials'] ?? null,
            'avoided_materials' => $validated['avoided_materials'] ?? null,
            'exclude_product_ids' => $validated['exclude_product_ids'] ?? null,
            'max_results' => $validated['limit'] ?? null,
            'evaluation_mode' => $validated['evaluation_mode'] ?? null,
        ], static fn ($v) => $v !== null);

        $data = $v2Service->getRecommendations(
            $request->user(),
            $validated['region_code'] ?? null,
            $validated['activity'] ?? null,
            $overrides
        );

        return response()->json($data);
    }

    /**
     * Save the chosen outfit combination.
     */
    public function store(SaveOutfitRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $outfit = $this->recommendationService->saveSelectedOutfit(
            $user,
            $validated['region_code'],
            $validated['activity'],
            $validated['garment_ids'],
            $validated['weather_snapshot_id'] ?? null,
            $validated['recommendation_reasons'],
            $validated['missing_data'] ?? []
        );

        $message = 'Kombinasi busana berhasil disimpan ke riwayat.';
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('outfits.show', $outfit->id)
            ->with('status', $message);
    }

    /**
     * Persist a selected V2 recommendation combination idempotently.
     */
    public function storeV2(
        SaveV2OutfitRequest $request,
        V2OutfitPersistenceService $persistenceService
    ): JsonResponse {
        $validated = $request->validated();

        $result = $persistenceService->saveOutfit(
            $request->user(),
            $validated['region_code'] ?? null,
            $validated['activity'],
            $validated['v2_product_ids'],
            [
                'outfit_type' => $validated['outfit_type'],
                'mode' => $validated['mode'],
                'weather_source_type' => $validated['weather_source_type'],
                'weather_tag' => $validated['weather_tag'] ?? null,
            ],
            $validated['weather_snapshot_id'] ?? null,
            $validated['recommendation_reasons'],
            $validated['missing_data'] ?? []
        );

        /** @var \App\Models\Outfit $outfit */
        $outfit = $result['outfit'];
        $created = $result['created'];

        return response()->json([
            'status' => $created ? 'created' : 'existing',
            'outfit_id' => $outfit->id,
            'catalog_version' => $outfit->catalog_version,
            'selected_v2_product_ids' => $outfit->selected_v2_product_ids ?? [],
            'v2_context' => $outfit->v2_context,
        ], $created ? 201 : 200);
    }

    /**
     * Update an existing saved V2 outfit combination via Mix & Match.
     */
    public function updateV2(
        SaveV2OutfitRequest $request,
        Outfit $outfit,
        V2OutfitPersistenceService $persistenceService
    ): JsonResponse {
        Gate::authorize('update', $outfit);

        $validated = $request->validated();
        $updated = $persistenceService->updateOutfit($request->user(), $outfit, $validated);

        return response()->json([
            'outfit_id' => $updated->id,
            'status' => 'updated',
            'message' => 'Perubahan kombinasi outfit berhasil disimpan.',
            'catalog_version' => $updated->catalog_version,
            'selected_v2_product_ids' => $updated->selected_v2_product_ids ?? [],
            'v2_context' => $updated->v2_context,
        ]);
    }
}
