<?php

namespace App\Services\Recommendation;

use App\Models\ComfortProfile;
use App\Models\Garment;
use App\Services\Material\MaterialMatchingService;
use Illuminate\Database\Eloquent\Collection;

class OutfitFilterService
{
    public function __construct(
        protected MaterialMatchingService $materialMatcher
    ) {}

    /**
     * Filter garment catalog and assemble valid outfit combinations.
     * Hard Filter applies comfort triggers (avoid_recommended) while keeping
     * candidates when weather or activity is null or broad.
     *
     * @return array<int, array{
     *     type: string,
     *     garments: array<int, Garment>
     * }>
     */
    public function generateCandidateOutfits(?string $activity, ?string $weatherTag, ?ComfortProfile $profile): array
    {
        $allGarments = Garment::with('material')->get();

        // 1. HARD FILTER: Comfort Profile Triggers (avoid_recommended)
        // Pakaian yang bahannya nyata bertentangan keras dengan sensitivitas pengguna disisihkan
        $comfortSafeGarments = $allGarments->filter(function (Garment $garment) use ($profile) {
            $eval = $this->materialMatcher->evaluate($garment, $profile);
            return ! $eval['avoid_recommended'];
        });

        // Fallback: jika filter profil menyisakan terlalu sedikit item (< 4), kembalikan opsi lengkap agar pengguna tetap memiliki pilihan busana
        $pool = $comfortSafeGarments->count() >= 4 ? $comfortSafeGarments : $allGarments;

        // 2. SOFT FILTER: Activity (Tidak membuang kandidat secara kaku)
        if ($activity) {
            $activityMatches = $pool->filter(function (Garment $garment) use ($activity) {
                $activities = $garment->suitable_activities ?? [];
                return in_array($activity, $activities, true);
            });

            // Hanya batasi pool jika item cocok tersedia cukup banyak (>= 3)
            if ($activityMatches->count() >= 3) {
                $pool = $activityMatches;
            }
        }

        // 3. SOFT FILTER: Weather (Tidak membuang kandidat jika cuaca null atau minim kecocokan)
        if ($weatherTag) {
            $weatherMatches = $pool->filter(function (Garment $garment) use ($weatherTag) {
                $tags = $garment->weather_tags ?? [];
                return in_array($weatherTag, $tags, true);
            });

            if ($weatherMatches->count() >= 3) {
                $pool = $weatherMatches;
            }
        }

        // 4. Partition by Category
        $tops = $pool->where('category', 'top')->values();
        $bottoms = $pool->where('category', 'bottom')->values();
        $outerwears = $pool->where('category', 'outerwear')->values();
        $onePieces = $pool->where('category', 'one_piece')->values();

        // Ensure category pools are not empty
        if ($tops->isEmpty()) {
            $tops = $allGarments->where('category', 'top')->values();
        }
        if ($bottoms->isEmpty()) {
            $bottoms = $allGarments->where('category', 'bottom')->values();
        }

        $candidates = [];
        $needOuterwear = ($weatherTag && in_array($weatherTag, ['cool_windy', 'rainy'], true)) || $activity === 'indoor_ac';

        // Combination Type A: Top + Bottom (+ optional Outerwear)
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
