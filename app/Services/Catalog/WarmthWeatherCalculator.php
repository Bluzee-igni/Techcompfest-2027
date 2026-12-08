<?php

namespace App\Services\Catalog;

class WarmthWeatherCalculator
{
    public const WARMTH_VALUES = ['light', 'moderate', 'warm', 'unknown'];

    public const WEATHER_SUITABILITY_VALUES = ['suitable', 'caution', 'unsuitable', 'unknown'];

    /**
     * Deterministically compute garment warmth strictly from verified fabric attributes.
     * Never guesses warmth from photos or fiber names alone.
     *
     * @return 'light'|'moderate'|'warm'|'unknown'
     */
    public function calculateWarmth(?string $weightClass, ?string $breathability, ?string $category = null): string
    {
        $w = $this->normalizeKnown($weightClass);
        $b = $this->normalizeKnown($breathability);

        if ($w === null || $b === null) {
            return 'unknown';
        }

        $isOuter = in_array(strtolower((string) $category), ['outer', 'outerwear'], true);

        if ($w === 'heavy') {
            return 'warm';
        }

        if ($w === 'light') {
            if ($b === 'high' && ! $isOuter) {
                return 'light';
            }

            return $b === 'low' ? 'moderate' : ($isOuter ? 'moderate' : 'light');
        }

        // medium weight_class
        if ($b === 'low' || $isOuter) {
            return 'warm';
        }

        return 'moderate';
    }

    /**
     * Deterministically evaluate weather suitability from computed warmth and weather_tag.
     *
     * @return 'suitable'|'caution'|'unsuitable'|'unknown'
     */
    public function calculateWeatherSuitability(string $warmth, ?string $weatherTag): string
    {
        $tag = $this->normalizeKnown($weatherTag);
        if ($warmth === 'unknown' || $tag === null) {
            return 'unknown';
        }

        return match ($tag) {
            'hot_humid' => match ($warmth) {
                'light' => 'suitable',
                'moderate' => 'caution',
                'warm' => 'unsuitable',
                default => 'unknown',
            },
            'mild' => match ($warmth) {
                'light', 'moderate' => 'suitable',
                'warm' => 'caution',
                default => 'unknown',
            },
            'cool_windy', 'rainy' => match ($warmth) {
                'warm', 'moderate' => 'suitable',
                'light' => 'caution',
                default => 'unknown',
            },
            default => 'unknown',
        };
    }

    protected function normalizeKnown(?string $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $norm = strtolower(trim($value));

        return ($norm === '' || $norm === 'unknown') ? null : $norm;
    }
}
