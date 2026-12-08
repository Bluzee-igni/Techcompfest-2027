<?php

namespace App\Services\Normalization;

class IndonesianTextPreprocessor
{
    /**
     * Perform basic deterministic normalization on Indonesian/Javanese preference text
     * while preserving clause delimiters (comma, period, semicolon) for polarity scoping.
     */
    public function preprocess(string $rawInput): string
    {
        $cleaned = str_replace(['™', '®', '&'], ['', '', ' dan '], $rawInput);
        $lower = mb_strtolower(trim($cleaned));

        // Normalize clause separators and strip non-alphanumeric punctuation except separators & hyphen
        $withSeparators = (string) preg_replace('/[,;.!?]+/', ' , ', $lower);
        $stripped = (string) preg_replace('/[^a-z0-9,\-\s]/u', ' ', $withSeparators);
        $collapsed = trim((string) preg_replace('/\s+/', ' ', $stripped));

        if ($collapsed === '') {
            return '';
        }

        $tokenMap = config('preference_lexicon.token_normalizations', []);
        $tokens = explode(' ', $collapsed);
        $normalized = [];

        foreach ($tokens as $tok) {
            if ($tok === ',') {
                $normalized[] = ',';

                continue;
            }
            $normalized[] = $tokenMap[$tok] ?? $tok;
        }

        return trim((string) preg_replace('/\s+/', ' ', implode(' ', $normalized)));
    }

    /**
     * Split preprocessed text into polarity-scoped clauses (on commas or contrastive conjunctions).
     *
     * @return list<string>
     */
    public function splitClauses(string $preprocessed): array
    {
        if ($preprocessed === '') {
            return [];
        }

        $parts = preg_split('/\s*,\s*|\s+\btapi\b\s+|\s+\btetapi\b\s+|\s+\bnamun\b\s+/u', $preprocessed) ?: [];
        $clauses = [];

        foreach ($parts as $part) {
            $trimmed = trim($part);
            if ($trimmed !== '') {
                $clauses[] = $trimmed;
            }
        }

        return $clauses;
    }
}
