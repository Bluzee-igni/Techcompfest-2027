<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecommendationRequest;
use App\Http\Requests\SaveOutfitRequest;
use App\Models\Region;
use App\Services\Recommendation\OutfitRecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $regionCode = (string) $request->input('region_code', '33.74.10.1001'); // Default to Tembalang, Semarang
        $activity = (string) $request->input('activity', 'casual_outdoor');

        $recommendationData = null;
        if ($regionCode && Region::where('adm4_code', $regionCode)->exists()) {
            $recommendationData = $this->recommendationService->getRecommendations($user, $regionCode, $activity);
        }

        return Inertia::render('outfits/recommend', [
            'regions' => $regions,
            'selectedRegionCode' => $regionCode,
            'selectedActivity' => $activity,
            'recommendationData' => $recommendationData,
            'hasComfortProfile' => $user->comfortProfile !== null,
        ]);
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
            $validated['activity']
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

        return redirect()->route('outfits.show', $outfit->id)
            ->with('status', 'Kombinasi busana berhasil disimpan ke riwayat.');
    }
}
