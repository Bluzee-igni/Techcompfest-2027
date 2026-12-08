<?php

namespace App\Services\Recommendation;

use App\Services\Catalog\CatalogAttributeNormalizer;

class OutfitHarmonyEvaluator
{
    private const NEUTRAL_COLORS = [
        'black',
        'white',
        'gray',
        'neutral',
        'brown',
    ];

    private const SOLID_PATTERNS = [
        'solid',
        'plain',
    ];

    /**
     * Evaluate inter-item color and pattern combination harmony for an assembled outfit.
     * Always runs AFTER V2EligibilityGate and hard filters, with bounded weights subordinate
     * to explicit material and context rules. Never penalizes 'unknown' attributes.
     *
     * @param  list<array<string, mixed>>  $itemsNormalizedAttributes
     * @return array{
     *     harmony_score: float,
     *     reasons: list<string>,
     *     warnings: list<string>
     * }
     */
    public function evaluate(array $itemsNormalizedAttributes): array
    {
        if (count($itemsNormalizedAttributes) < 2) {
            return [
                'harmony_score' => 0.0,
                'reasons' => [],
                'warnings' => [],
            ];
        }

        $weights = config('recommendation.harmony_weights', [
            'color_harmony_bonus' => 1.5,
            'color_clash_penalty' => -1.5,
            'pattern_harmony_bonus' => 1.0,
            'pattern_clash_penalty' => -1.5,
        ]);

        $score = 0.0;
        $reasons = [];
        $warnings = [];

        // 1. Inter-item Color Combination
        $hasUnknownColor = false;
        $accentColors = [];
        $multicolorCount = 0;

        foreach ($itemsNormalizedAttributes as $attrs) {
            $families = is_array($attrs['color_family'] ?? null) ? $attrs['color_family'] : [];
            $known = array_values(array_filter(
                array_map(static fn ($c) => is_string($c) ? strtolower(trim($c)) : '', $families),
                static fn (string $c): bool => $c !== '' && $c !== CatalogAttributeNormalizer::UNKNOWN
            ));

            if (empty($known)) {
                $hasUnknownColor = true;

                continue;
            }

            foreach ($known as $color) {
                if ($color === 'multicolor') {
                    $multicolorCount++;
                    $accentColors[] = $color;
                } elseif (! in_array($color, self::NEUTRAL_COLORS, true)) {
                    $accentColors[] = $color;
                }
            }
        }

        if (! $hasUnknownColor) {
            $uniqueAccents = array_values(array_unique($accentColors));
            if ($multicolorCount >= 2 || count($uniqueAccents) >= 3) {
                $score += (float) ($weights['color_clash_penalty'] ?? -1.5);
                $warnings[] = 'Kombinasi memuat beberapa warna aksen/multicolor yang berpotensi kurang selaras.';
            } elseif (count($uniqueAccents) <= 1) {
                $score += (float) ($weights['color_harmony_bonus'] ?? 1.5);
                $reasons[] = empty($uniqueAccents)
                    ? 'Kombinasi warna netral antar item selaras dan mudah dipadukan.'
                    : "Kombinasi warna netral dengan satu aksen ({$uniqueAccents[0]}) tampil seimbang.";
            }
        }

        // 2. Inter-item Pattern Combination
        $hasUnknownPattern = false;
        $patternedCount = 0;
        $solidCount = 0;

        foreach ($itemsNormalizedAttributes as $attrs) {
            $pattern = is_string($attrs['pattern'] ?? null)
                ? strtolower(trim($attrs['pattern']))
                : CatalogAttributeNormalizer::UNKNOWN;

            if ($pattern === '' || $pattern === CatalogAttributeNormalizer::UNKNOWN) {
                $hasUnknownPattern = true;

                continue;
            }

            if (in_array($pattern, self::SOLID_PATTERNS, true)) {
                $solidCount++;
            } else {
                $patternedCount++;
            }
        }

        if (! $hasUnknownPattern) {
            if ($patternedCount >= 2) {
                $score += (float) ($weights['pattern_clash_penalty'] ?? -1.5);
                $warnings[] = 'Terdapat lebih dari satu item bermotif dalam kombinasi yang berpotensi saling bertabrakan.';
            } elseif ($patternedCount === 1 && $solidCount >= 1) {
                $score += (float) ($weights['pattern_harmony_bonus'] ?? 1.0);
                $reasons[] = 'Perpaduan satu item bermotif dengan item polos menjaga keseimbangan visual.';
            } elseif ($patternedCount === 0 && $solidCount >= 2) {
                $score += (float) ($weights['pattern_harmony_bonus'] ?? 1.0);
                $reasons[] = 'Kombinasi item polos antar bagian tampil rapi dan seimbang.';
            }
        }

        return [
            'harmony_score' => round($score, 4),
            'reasons' => $reasons,
            'warnings' => $warnings,
        ];
    }
}
