<?php

namespace App\Services\Recommendation;

use App\Models\ComfortProfile;
use App\Models\Garment;
use App\Models\WeatherSnapshot;

class RecommendationExplanationService
{
    /**
     * Build explainable, transparent reason statements for an outfit recommendation.
     * Strictly avoids medical assertions and fake suitability percentages.
     *
     * @param  array<int, Garment>  $garments
     * @param  array<int, string>  $materialReasons
     * @param  array<int, array<string, mixed>>  $missingData
     * @return array{
     *     headline: string,
     *     reasons: array<int, string>,
     *     missing_data_notices: array<int, string>
     * }
     */
    public function buildExplanation(
        array $garments,
        ?WeatherSnapshot $weather,
        string $activity,
        ?ComfortProfile $profile,
        array $materialReasons,
        array $missingData
    ): array {
        $reasons = [];

        // 1. Weather context explanation
        if ($weather && empty($weather->raw_payload['notice'])) {
            $temp = round($weather->temperature, 1);
            $humidity = $weather->humidity;
            $desc = $weather->weather_desc;
            $reasons[] = "Kondisi cuaca terkini di wilayah Anda terpantau {$desc} ({$temp}°C, kelembapan {$humidity}%).";
        } else {
            $reasons[] = 'Data cuaca belum tersedia; rekomendasi difokuskan pada preferensi kenyamanan bahan dan aktivitas.';
        }

        // 2. Activity context explanation
        $activityLabel = match ($activity) {
            'campus_work' => 'bekerja atau kuliah di kampus',
            'casual_outdoor' => 'kegiatan kasual di luar ruangan',
            'indoor_ac' => 'aktivitas di ruangan ber-AC',
            'light_exercise' => 'olahraga ringan dan jalan santai',
            'formal' => 'agenda formal atau pertemuan resmi',
            default => 'aktivitas harian Anda',
        };

        $garmentNames = implode(' + ', array_map(fn (Garment $g) => $g->name, $garments));
        $reasons[] = "Kombinasi busana ({$garmentNames}) dirancang fleksibel untuk mendukung kenyamanan gerak saat {$activityLabel}.";

        // 3. User profile alignment reasons
        foreach ($materialReasons as $matReason) {
            if (! in_array($matReason, $reasons, true)) {
                $reasons[] = $matReason;
            }
        }

        // 4. Missing data explicit notice (anti-hallucination)
        $missingDataNotices = [];
        if (! empty($missingData)) {
            foreach ($missingData as $item) {
                $missingDataNotices[] = $item['message'] ?? 'Data bahan belum lengkap.';
            }
        }

        $headline = "Rekomendasi kenyamanan untuk {$activityLabel}";

        return [
            'headline' => $headline,
            'reasons' => $reasons,
            'missing_data_notices' => $missingDataNotices,
        ];
    }
}
