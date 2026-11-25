<?php

namespace App\Services\Recommendation;

use App\Models\ComfortProfile;
use App\Models\Garment;
use App\Services\Material\MaterialMatchingService;

class OutfitRankingService
{
    public function __construct(
        protected MaterialMatchingService $materialMatcher
    ) {}

    /**
     * Rank candidate outfit combinations based on comfort preferences and material alignment.
     * Note: Produces an internal score for ordering only. Never outputs fake percentage scores.
     * Enforces 100% deterministic ordering (tie-breaking with garment IDs).
     *
     * @param  array<int, array{type: string, garments: array<int, Garment>}>  $candidates
     * @param  array<int, int>  $excludeGarmentIds
     * @return array<int, array{
     *     garments: array<int, Garment>,
     *     reasons: array<int, string>,
     *     missing_data: array<int, array<string, mixed>>,
     *     internal_score: int,
     *     sort_key: string
     * }>
     */
    public function rank(array $candidates, ?ComfortProfile $profile, array $excludeGarmentIds = []): array
    {
        $evaluated = [];

        foreach ($candidates as $candidate) {
            // Guard: filter out candidate if it contains any excluded garment ID
            if (! empty($excludeGarmentIds)) {
                foreach ($candidate['garments'] as $garment) {
                    if (in_array($garment->id, $excludeGarmentIds, false)) {
                        continue 2;
                    }
                }
            }

            $totalScore = 0;
            $allReasons = [];
            $allMissingData = [];
            $allCompatible = true;
            $garmentIds = [];

            foreach ($candidate['garments'] as $garment) {
                $garmentIds[] = $garment->id;
                $eval = $this->materialMatcher->evaluate($garment, $profile);
                $totalScore += $eval['alignment_weight'];

                foreach ($eval['reasons'] as $reason) {
                    if (! in_array($reason, $allReasons, true)) {
                        $allReasons[] = $reason;
                    }
                }

                foreach ($eval['missing_data'] as $missing) {
                    $allMissingData[] = $missing;
                }

                if (! $eval['is_compatible']) {
                    $allCompatible = false;
                }
            }

            // Bonus if all garments are compatible
            if ($allCompatible) {
                $totalScore += 5;
            }

            sort($garmentIds);
            $sortKey = implode('-', $garmentIds);

            $evaluated[] = [
                'garments' => $candidate['garments'],
                'reasons' => $allReasons,
                'missing_data' => $allMissingData,
                'internal_score' => $totalScore,
                'sort_key' => $sortKey,
            ];
        }

        // Deterministic sort: score desc, then sort_key asc
        usort($evaluated, function ($a, $b) {
            if ($a['internal_score'] === $b['internal_score']) {
                return strcmp($a['sort_key'], $b['sort_key']);
            }

            return $b['internal_score'] <=> $a['internal_score'];
        });

        return $evaluated;
    }
}
