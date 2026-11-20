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
     *
     * @param array<int, array{type: string, garments: array<int, Garment>}> $candidates
     * @return array<int, array{
     *     garments: array<int, Garment>,
     *     reasons: array<int, string>,
     *     missing_data: array<int, array<string, mixed>>,
     *     internal_score: int
     * }>
     */
    public function rank(array $candidates, ?ComfortProfile $profile): array
    {
        $evaluated = [];

        foreach ($candidates as $candidate) {
            $totalScore = 0;
            $allReasons = [];
            $allMissingData = [];
            $allCompatible = true;

            foreach ($candidate['garments'] as $garment) {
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

            $evaluated[] = [
                'garments' => $candidate['garments'],
                'reasons' => $allReasons,
                'missing_data' => $allMissingData,
                'internal_score' => $totalScore,
            ];
        }

        // Sort descending by internal score
        usort($evaluated, fn ($a, $b) => $b['internal_score'] <=> $a['internal_score']);

        return $evaluated;
    }
}
