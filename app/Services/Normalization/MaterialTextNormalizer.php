<?php

namespace App\Services\Normalization;

class MaterialTextNormalizer
{
    /**
     * Normalize a single user/runtime material text input against the V2 taxonomy.
     * Conservative by design: never applies aggressive fuzzy correction or guesses unknown terms.
     *
     * @return array{
     *     raw_input: string,
     *     normalized_input: string,
     *     canonical_material: ?string,
     *     base_fiber: ?string,
     *     modifiers: array{
     *         sourcing_modifier: ?string,
     *         treatment_modifier: ?string,
     *         fiber_variant_modifier: ?string
     *     },
     *     taxonomy_status: 'canonical'|'mapped_alias'|'uncertain_review'|'unrecognized'|'invalid',
     *     normalization_status: 'resolved'|'ambiguous'|'unknown'|'invalid'
     * }
     */
    public function normalize(string $rawInput): array
    {
        $cleaned = str_replace(['™', '®'], '', $rawInput);
        $normalizedInput = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $cleaned)));

        $emptyModifiers = [
            'sourcing_modifier' => null,
            'treatment_modifier' => null,
            'fiber_variant_modifier' => null,
        ];

        if ($normalizedInput === '') {
            return [
                'raw_input' => $rawInput,
                'normalized_input' => '',
                'canonical_material' => null,
                'base_fiber' => null,
                'modifiers' => $emptyModifiers,
                'taxonomy_status' => 'invalid',
                'normalization_status' => 'invalid',
            ];
        }

        $aliases = config('material_aliases.aliases', []);
        $indonesianAliases = config('material_aliases.indonesian_aliases', []);
        $canonicalList = config('material_aliases.canonical_taxonomy', []);
        $uncertainTerms = config('material_aliases.uncertain_terms', []);

        if (isset($aliases[$normalizedInput])) {
            return $this->buildResolvedResult($rawInput, $normalizedInput, $aliases[$normalizedInput], 'mapped_alias');
        }

        if (isset($indonesianAliases[$normalizedInput])) {
            return $this->buildResolvedResult($rawInput, $normalizedInput, $indonesianAliases[$normalizedInput], 'mapped_alias');
        }

        if (in_array($normalizedInput, $canonicalList, true)) {
            return $this->buildResolvedResult($rawInput, $normalizedInput, $normalizedInput, 'canonical');
        }

        if (array_key_exists($normalizedInput, $uncertainTerms)) {
            return [
                'raw_input' => $rawInput,
                'normalized_input' => $normalizedInput,
                'canonical_material' => null,
                'base_fiber' => null,
                'modifiers' => $emptyModifiers,
                'taxonomy_status' => 'uncertain_review',
                'normalization_status' => 'ambiguous',
            ];
        }

        return [
            'raw_input' => $rawInput,
            'normalized_input' => $normalizedInput,
            'canonical_material' => null,
            'base_fiber' => null,
            'modifiers' => $emptyModifiers,
            'taxonomy_status' => 'unrecognized',
            'normalization_status' => 'unknown',
        ];
    }

    /**
     * Normalize a list of material preference inputs.
     * Preserves unresolved terms in `effective_terms` so avoided/preferred matching never silently drops them.
     *
     * @param  array<int, string>  $inputs
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     effective_terms: array<int, string>,
     *     unresolved_terms: array<int, array{raw_input: string, normalized_input: string, normalization_status: string, taxonomy_status: string}>
     * }
     */
    public function normalizeList(array $inputs): array
    {
        $items = [];
        $effectiveTerms = [];
        $unresolvedTerms = [];

        foreach ($inputs as $raw) {
            if (! is_string($raw)) {
                $invalidItem = [
                    'raw_input' => is_scalar($raw) ? (string) $raw : get_debug_type($raw),
                    'normalized_input' => '',
                    'canonical_material' => null,
                    'base_fiber' => null,
                    'modifiers' => [
                        'sourcing_modifier' => null,
                        'treatment_modifier' => null,
                        'fiber_variant_modifier' => null,
                    ],
                    'taxonomy_status' => 'invalid',
                    'normalization_status' => 'invalid',
                ];
                $items[] = $invalidItem;
                $unresolvedTerms[] = [
                    'raw_input' => $invalidItem['raw_input'],
                    'normalized_input' => '',
                    'normalization_status' => 'invalid',
                    'taxonomy_status' => 'invalid',
                ];

                continue;
            }
            $result = $this->normalize($raw);
            $items[] = $result;

            if ($result['normalization_status'] === 'resolved' && $result['canonical_material'] !== null) {
                $effectiveTerms[] = $result['canonical_material'];
            } elseif ($result['normalized_input'] !== '') {
                $effectiveTerms[] = $result['normalized_input'];
                $unresolvedTerms[] = [
                    'raw_input' => $result['raw_input'],
                    'normalized_input' => $result['normalized_input'],
                    'normalization_status' => $result['normalization_status'],
                    'taxonomy_status' => $result['taxonomy_status'],
                ];
            }
        }

        return [
            'items' => $items,
            'effective_terms' => array_values(array_unique($effectiveTerms)),
            'unresolved_terms' => $unresolvedTerms,
        ];
    }

    /**
     * @param  'canonical'|'mapped_alias'  $taxonomyStatus
     * @return array<string, mixed>
     */
    protected function buildResolvedResult(
        string $rawInput,
        string $normalizedInput,
        string $canonicalMaterial,
        string $taxonomyStatus
    ): array {
        $decompositions = config('material_aliases.decompositions', []);
        $nonFibers = config('material_aliases.non_fiber_materials', []);
        $uncertainDecomps = config('material_aliases.uncertain_canonical_decompositions', []);

        if (isset($decompositions[$canonicalMaterial])) {
            $spec = $decompositions[$canonicalMaterial];

            return [
                'raw_input' => $rawInput,
                'normalized_input' => $normalizedInput,
                'canonical_material' => $canonicalMaterial,
                'base_fiber' => $spec['base_fiber'] ?? null,
                'modifiers' => [
                    'sourcing_modifier' => $spec['sourcing_modifier'] ?? null,
                    'treatment_modifier' => $spec['treatment_modifier'] ?? null,
                    'fiber_variant_modifier' => $spec['fiber_variant_modifier'] ?? null,
                ],
                'taxonomy_status' => $taxonomyStatus,
                'normalization_status' => 'resolved',
            ];
        }

        $isUncertainOrNonFiber = in_array($canonicalMaterial, $nonFibers, true)
            || in_array($canonicalMaterial, $uncertainDecomps, true);

        return [
            'raw_input' => $rawInput,
            'normalized_input' => $normalizedInput,
            'canonical_material' => $canonicalMaterial,
            'base_fiber' => $isUncertainOrNonFiber ? null : $canonicalMaterial,
            'modifiers' => [
                'sourcing_modifier' => null,
                'treatment_modifier' => null,
                'fiber_variant_modifier' => null,
            ],
            'taxonomy_status' => $taxonomyStatus,
            'normalization_status' => in_array($canonicalMaterial, $uncertainDecomps, true) ? 'ambiguous' : 'resolved',
        ];
    }
}
