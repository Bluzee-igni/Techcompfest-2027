<?php

namespace App\Services\Recommendation;

use App\Models\Garment;
use App\Models\Outfit;
use App\Models\User;
use App\Services\Weather\BmkgWeatherService;

class OutfitRecommendationService
{
    public function __construct(
        protected BmkgWeatherService $weatherService,
        protected OutfitFilterService $filterService,
        protected OutfitRankingService $rankingService,
        protected RecommendationExplanationService $explanationService
    ) {}

    /**
     * Generate explainable, comfort-aware outfit recommendations for a user.
     *
     * @return array{
     *     region_code: string,
     *     weather: array<string, mixed>,
     *     weather_tag: string,
     *     activity: string,
     *     recommendations: array<int, array{
     *         garments: array<int, Garment>,
     *         headline: string,
     *         reasons: array<int, string>,
     *         missing_data: array<int, array<string, mixed>>,
     *         missing_data_notices: array<int, string>
     *     }>
     * }
     */
    public function getRecommendations(User $user, string $adm4Code, string $activity): array
    {
        // 1. Weather Snapshot from BMKG
        $weatherSnapshot = $this->weatherService->getWeatherSnapshot($adm4Code);
        $weatherTag = $this->weatherService->deriveWeatherTag($weatherSnapshot);

        // 2. Load User Comfort Profile
        $profile = $user->comfortProfile;

        // 3. Filter & build outfit candidates
        $candidates = $this->filterService->generateCandidateOutfits($activity, $weatherTag, $profile);

        // 4. Rank candidates based on comfort alignment
        $ranked = $this->rankingService->rank($candidates, $profile);

        // 5. Build rich explainable recommendations for top candidates
        $topRecommendations = [];
        $selectedCandidates = array_slice($ranked, 0, 3);

        foreach ($selectedCandidates as $item) {
            $explanation = $this->explanationService->buildExplanation(
                $item['garments'],
                $weatherSnapshot,
                $activity,
                $profile,
                $item['reasons'],
                $item['missing_data']
            );

            $topRecommendations[] = [
                'garments' => $item['garments'],
                'headline' => $explanation['headline'],
                'reasons' => $explanation['reasons'],
                'missing_data' => $item['missing_data'],
                'missing_data_notices' => $explanation['missing_data_notices'],
            ];
        }

        return [
            'region_code' => $adm4Code,
            'weather' => [
                'id' => $weatherSnapshot->id,
                'temperature' => $weatherSnapshot->temperature,
                'humidity' => $weatherSnapshot->humidity,
                'weather_desc' => $weatherSnapshot->weather_desc,
                'wind_speed' => $weatherSnapshot->wind_speed,
                'forecast_time' => $weatherSnapshot->forecast_time?->toIso8601String(),
                'fetched_at' => $weatherSnapshot->fetched_at?->toIso8601String(),
            ],
            'weather_tag' => $weatherTag,
            'activity' => $activity,
            'recommendations' => $topRecommendations,
        ];
    }

    /**
     * Persist a selected recommendation as an Outfit record.
     *
     * @param array<int, int> $garmentIds
     * @param array<int, string> $reasons
     * @param array<int, mixed> $missingData
     */
    public function saveSelectedOutfit(
        User $user,
        string $adm4Code,
        string $activity,
        array $garmentIds,
        ?int $weatherSnapshotId,
        array $reasons,
        array $missingData
    ): Outfit {
        return Outfit::create([
            'user_id' => $user->id,
            'region_code' => $adm4Code,
            'activity' => $activity,
            'selected_garment_ids' => $garmentIds,
            'weather_snapshot_id' => $weatherSnapshotId,
            'recommendation_reasons' => $reasons,
            'missing_data' => $missingData,
        ]);
    }
}
