<?php

namespace App\Services\Recommendation;

use App\Models\ComfortProfile;
use App\Models\Garment;
use Illuminate\Database\Eloquent\Collection;

class OutfitFilterService
{
    /**
     * Filter garment catalog and group into valid outfit combinations.
     *
     * @return array<int, array{
     *     type: string,
     *     garments: array<int, Garment>
     * }>
     */
    public function generateCandidateOutfits(string $activity, string $weatherTag, ?ComfortProfile $profile): array
    {
        // 1. Fetch garments suitable for the chosen activity
        $allGarments = Garment::with('material')->get();

        $activityMatches = $allGarments->filter(function (Garment $garment) use ($activity) {
            $activities = $garment->suitable_activities ?? [];
            return in_array($activity, $activities, true);
        });

        // If activity matches are sparse, use full catalog to prevent empty options
        $pool = $activityMatches->count() >= 3 ? $activityMatches : $allGarments;

        // 2. Weather prioritization filter
        $weatherFiltered = $pool->filter(function (Garment $garment) use ($weatherTag) {
            $tags = $garment->weather_tags ?? [];
            return in_array($weatherTag, $tags, true);
        });

        $finalPool = $weatherFiltered->count() >= 3 ? $weatherFiltered : $pool;

        // 3. Partition by category
        $tops = $finalPool->where('category', 'top')->values();
        $bottoms = $finalPool->where('category', 'bottom')->values();
        $outerwears = $finalPool->where('category', 'outerwear')->values();
        $onePieces = $finalPool->where('category', 'one_piece')->values();

        // Fallbacks if partition is empty
        if ($tops->isEmpty()) {
            $tops = $allGarments->where('category', 'top')->values();
        }
        if ($bottoms->isEmpty()) {
            $bottoms = $allGarments->where('category', 'bottom')->values();
        }

        $candidates = [];

        // Combination Type A: Top + Bottom (+ optional Outerwear if weather is cool/rainy or indoor AC)
        $needOuterwear = in_array($weatherTag, ['cool_windy', 'rainy'], true) || $activity === 'indoor_ac';

        foreach ($tops->take(4) as $top) {
            foreach ($bottoms->take(3) as $bottom) {
                $comboGarments = [$top, $bottom];

                if ($needOuterwear && $outerwears->isNotEmpty()) {
                    $outer = $outerwears->first();
                    $comboGarments[] = $outer;
                }

                $candidates[] = [
                    'type' => 'top_bottom',
                    'garments' => $comboGarments,
                ];
            }
        }

        // Combination Type B: One Piece (+ optional Outerwear)
        foreach ($onePieces->take(3) as $onePiece) {
            $comboGarments = [$onePiece];

            if ($needOuterwear && $outerwears->isNotEmpty()) {
                $comboGarments[] = $outerwears->first();
            }

            $candidates[] = [
                'type' => 'one_piece',
                'garments' => $comboGarments,
            ];
        }

        return $candidates;
    }
}
