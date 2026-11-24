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
     * @param  array<int, int>  $excludeGarmentIds
     * @return array{
     *     status: 'success'|'profile_incomplete'|'empty',
     *     message?: string,
     *     missing_profile_questions?: array<string, string>,
     *     limiting_factors?: array<int, string>,
     *     suggestions?: array<int, string>,
     *     region_code?: ?string,
     *     weather?: ?array<string, mixed>,
     *     weather_tag?: string,
     *     activity?: string,
     *     recommendations: array<int, array{
     *         garments: array<int, Garment>,
     *         headline: string,
     *         reasons: array<int, string>,
     *         missing_data: array<int, array<string, mixed>>,
     *         missing_data_notices: array<int, string>
     *     }>
     * }
     */
    public function getRecommendations(
        User $user,
        ?string $adm4Code = null,
        ?string $activity = null,
        array $excludeGarmentIds = []
    ): array {
        $profile = $user->comfortProfile;

        // 1. Mandatory PRD Requirement: Check profile completeness
        // If comfort profile is null or has no preferences at all, return profile_incomplete
        $hasTriggers = ! empty($profile?->trigger_preferences);
        $hasFits = ! empty($profile?->fit_preferences);

        if (! $profile || (! $hasTriggers && ! $hasFits)) {
            return [
                'status' => 'profile_incomplete',
                'message' => 'Profil kenyamanan belum diisi lengkap. Lengkapi profil untuk mendapatkan rekomendasi busana yang akurat.',
                'missing_profile_questions' => [
                    'trigger_preferences' => 'Pemicu sensitivitas suhu, tekstur, atau gesekan pakaian',
                    'fit_preferences' => 'Preferensi potongan busana (longgar, standar, atau berpori)',
                ],
                'recommendations' => [],
            ];
        }

        // 2. Default activity if not supplied (PRD v2.0 Bab 12.1)
        $chosenActivity = $activity ?: 'casual_outdoor';

        // 3. Weather Snapshot resolution
        $weatherSnapshot = null;
        $weatherTag = 'mild';
        $weatherData = null;
        $weatherMissing = false;

        if ($adm4Code) {
            $weatherMeta = $this->weatherService->getWeatherWithMeta($adm4Code);
            $weatherSnapshot = $weatherMeta['snapshot'];
            $weatherTag = $weatherMeta['weather_tag'];

            if ($weatherMeta['is_stale'] || $weatherMeta['source_status'] === 'unavailable') {
                $weatherMissing = true;
            }

            $weatherData = [
                'id' => $weatherSnapshot?->id,
                'temperature' => $weatherMeta['temperature'],
                'humidity' => $weatherMeta['humidity'],
                'weather_desc' => $weatherMeta['weather_desc'],
                'wind_speed' => $weatherMeta['wind_speed'],
                'forecast_time' => $weatherMeta['forecast_time'],
                'analysis_date' => $weatherMeta['analysis_date'],
                'fetched_at' => $weatherMeta['fetched_at'],
                'is_stale' => $weatherMeta['is_stale'],
                'source_status' => $weatherMeta['source_status'],
                'attribution' => $weatherMeta['attribution'],
            ];
        } else {
            $weatherMissing = true;
        }

        // 4. Filter & assemble candidate combinations (with excluded garments removed)
        $candidates = $this->filterService->generateCandidateOutfits($chosenActivity, $weatherTag, $profile, $excludeGarmentIds);

        // 5. Handle empty candidate pool
        if (empty($candidates)) {
            return [
                'status' => 'empty',
                'limiting_factors' => [
                    'Kombinasi preferensi kenyamanan kulit membatasi seluruh pilihan busana yang tersedia.',
                ],
                'suggestions' => [
                    'Coba ganti aktivitas harian Anda atau longgarkan preferensi pemicu pada profil kenyamanan.',
                ],
                'region_code' => $adm4Code,
                'weather' => $weatherData,
                'weather_tag' => $weatherTag,
                'activity' => $chosenActivity,
                'recommendations' => [],
            ];
        }

        // 6. Rank candidates deterministically
        $ranked = $this->rankingService->rank($candidates, $profile, $excludeGarmentIds);

        // 7. Build rich explainable recommendations for top candidates (take 3)
        $topRecommendations = [];
        $selectedCandidates = array_slice($ranked, 0, 3);

        foreach ($selectedCandidates as $item) {
            $missingDataList = $item['missing_data'];

            if ($weatherMissing) {
                $missingDataList[] = [
                    'type' => 'weather',
                    'message' => 'Data prakiraan cuaca riil belum tersedia; rekomendasi difokuskan pada preferensi kenyamanan bahan dan aktivitas.',
                ];
            }

            $explanation = $this->explanationService->buildExplanation(
                $item['garments'],
                $weatherSnapshot,
                $chosenActivity,
                $profile,
                $item['reasons'],
                $missingDataList
            );

            $topRecommendations[] = [
                'garments' => $item['garments'],
                'headline' => $explanation['headline'],
                'reasons' => $explanation['reasons'],
                'missing_data' => $missingDataList,
                'missing_data_notices' => $explanation['missing_data_notices'],
            ];
        }

        return [
            'status' => 'success',
            'region_code' => $adm4Code,
            'weather' => $weatherData,
            'weather_tag' => $weatherTag,
            'activity' => $chosenActivity,
            'recommendations' => $topRecommendations,
        ];
    }

    /**
     * Persist a selected recommendation as an Outfit record.
     *
     * @param  array<int, int>  $garmentIds
     * @param  array<int, string>  $reasons
     * @param  array<int, mixed>  $missingData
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
