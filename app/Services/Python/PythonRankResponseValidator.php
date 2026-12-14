<?php

namespace App\Services\Python;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Validates a Python RankResponse and maps it to storage-ready reason entries.
 *
 * Harness-scope (Stage 4.2.5): no persistence here — the returned entries are
 * the approved storage shape (decision B-4): each ranked product becomes
 * {product_id, source:"python", algorithm_version, codes:[...]} with Python
 * reason codes preserved verbatim alongside (never replacing) Laravel reasons.
 * Reason codes are explanations, not laboratory verification facts.
 */
class PythonRankResponseValidator
{
    /**
     * @param  array<string, mixed>  $response  Decoded RankResponse JSON.
     * @param  list<string>  $submittedIds  Inline candidate ids sent in the request.
     * @return array{taxonomy_version: string, entries: list<array{product_id: string, source: string, algorithm_version: string, codes: list<string>}>}
     */
    public function validateAndMap(array $response, array $submittedIds, ?string $expectedTaxonomyVersion = null): array
    {
        foreach (['request_id', 'algorithm', 'algorithm_version', 'taxonomy_version', 'ranked'] as $key) {
            if (! array_key_exists($key, $response)) {
                throw new InvalidArgumentException("RankResponse is missing '{$key}'.");
            }
        }

        $actualVersion = (string) $response['taxonomy_version'];
        $expected = $expectedTaxonomyVersion ?? config('skinfit_python.python_taxonomy_version');
        if (is_string($expected) && trim($expected) !== '' && trim($expected) !== $actualVersion) {
            Log::warning('skinfit.taxonomy_version_mismatch', [
                'expected_taxonomy_version' => trim($expected),
                'actual_taxonomy_version' => $actualVersion,
                'algorithm' => (string) $response['algorithm'],
                'algorithm_version' => (string) $response['algorithm_version'],
                'request_id' => (string) $response['request_id'],
            ]);
            throw new TaxonomyVersionMismatchException(trim($expected), $actualVersion);
        }

        $ranked = $response['ranked'];
        if (! is_array($ranked)) {
            throw new InvalidArgumentException('RankResponse.ranked must be an array.');
        }

        $entries = [];
        $seenProductIds = [];
        foreach ($ranked as $index => $item) {
            if (! is_array($item) || ! isset($item['product_id'], $item['score'], $item['rank'])) {
                throw new InvalidArgumentException('RankedCandidate is missing required fields.');
            }
            if (! in_array((string) $item['product_id'], $submittedIds, true)) {
                throw new InvalidArgumentException("Ranked product {$item['product_id']} was not submitted.");
            }
            if (isset($seenProductIds[(string) $item['product_id']])) {
                throw new InvalidArgumentException("Duplicate ranked product {$item['product_id']}.");
            }
            $seenProductIds[(string) $item['product_id']] = true;
            if ((int) $item['rank'] !== $index + 1) {
                throw new InvalidArgumentException('RankedCandidate ranks must be sequential from 1.');
            }
            $score = $item['score'];
            if (! is_numeric($score) || ! is_finite((float) $score)) {
                throw new InvalidArgumentException('RankedCandidate score must be finite.');
            }
            $codes = $item['reason_codes'] ?? [];
            $entries[] = [
                'product_id' => (string) $item['product_id'],
                'source' => 'python',
                'algorithm_version' => (string) $response['algorithm_version'],
                'codes' => is_array($codes) ? array_values(array_map(static fn ($c): string => (string) $c, $codes)) : [],
            ];
        }

        return [
            'taxonomy_version' => $actualVersion,
            'entries' => $entries,
        ];
    }
}
