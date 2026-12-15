<?php

namespace App\Services\Python;

use InvalidArgumentException;

/**
 * Serializes Laravel product/profile data into the Stage 3/4.2 rank contract.
 *
 * Harness-scope by design (Stage 4.2.5): pure array-in/array-out, no HTTP
 * client and no database access. Sections are flattened into one materials
 * list (contract v1, decision B-2 APPROVED as additive per-material
 * broadcast). Verification/eligibility and provenance blobs are never
 * copied (whitelist construction).
 *
 * B-2 boundary (owner approval 2026-12-13, combination A + null-A): the
 * SERVER-SIDE section contact_likelihood is broadcast to every component of
 * that section as the optional `contact_likelihood` material field, for the
 * Python EXPERIMENTAL ranking path only. This serializer has no production
 * caller (harness/tests only); Laravel production ranking never uses it.
 * Contact is a heuristic internal estimate — never a verification fact.
 * Absent/null/invalid section values emit no field (Python legacy neutral
 * semantics); an explicit `unknown` is preserved verbatim.
 */
class PythonRankRequestSerializer
{
    /**
     * @param  list<array<string, mixed>>  $products  Product arrays (see serializeProduct).
     * @param  list<string>  $allowedProductIds  Eligibility-filtered ids (Laravel-owned).
     * @param  array{preferred_materials?: list<string>, avoided_materials?: list<string>}  $profileTerms
     *                                                                                                     Stored effective terms (decision B-1, approved).
     */
    public function serializeRequest(
        array $products,
        array $allowedProductIds,
        array $profileTerms,
        ?string $requestId = null,
    ): array {
        $allowed = array_values(array_map(static fn ($id): string => trim((string) $id), $allowedProductIds));

        $candidates = [];
        foreach ($products as $product) {
            $candidate = $this->serializeProduct($product);
            if (! in_array($candidate['product_id'], $allowed, true)) {
                throw new InvalidArgumentException(
                    "Candidate {$candidate['product_id']} is not in allowed_product_ids."
                );
            }
            $candidates[] = $candidate;
        }

        $payload = [
            'allowed_product_ids' => $allowed,
            'inline_candidates' => $candidates,
            'preferences' => [
                'preferred_materials' => array_values($profileTerms['preferred_materials'] ?? []),
                'avoided_materials' => array_values($profileTerms['avoided_materials'] ?? []),
            ],
        ];

        if ($requestId !== null && trim($requestId) !== '') {
            $payload = ['request_id' => trim($requestId)] + $payload;
        }

        $expectedVersion = config('skinfit_python.python_taxonomy_version');
        if (is_string($expectedVersion) && trim($expectedVersion) !== '') {
            $payload['expected_taxonomy_version'] = trim($expectedVersion);
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $product  Keys: product_id, category?, subcategory?,
     *                                         color_families?, sections?|materials?
     */
    public function serializeProduct(array $product): array
    {
        $productId = trim((string) ($product['product_id'] ?? ''));
        if ($productId === '' || mb_strlen($productId) > 255) {
            throw new InvalidArgumentException('product_id must be 1..255 characters.');
        }

        $candidate = ['product_id' => $productId];

        $category = $product['category'] ?? null;
        if (is_string($category) && trim($category) !== '') {
            $candidate['category'] = trim($category);
        }
        $subcategory = $product['subcategory'] ?? null;
        if (is_string($subcategory) && trim($subcategory) !== '') {
            $candidate['subcategory'] = trim($subcategory);
        }

        $candidate['materials'] = $this->flattenMaterials($product);

        $colors = $product['color_families'] ?? [];
        if (is_array($colors) && $colors !== []) {
            $candidate['color_families'] = array_values(array_map(
                static fn ($c): string => trim((string) $c),
                $colors,
            ));
        }

        return $candidate;
    }

    /**
     * Flatten section components (or a direct materials list) to contract materials.
     *
     * @param  array<string, mixed>  $product
     * @return list<array<string, mixed>>
     */
    /** Contract enum for contact likelihood (B-1/B-2 wire), with ranking weights for max. */
    private const CONTACT_WEIGHTS = [
        'likely_direct' => 1.0,
        'possible_direct' => 0.75,
        'unknown' => 0.5,
        'unlikely_direct' => 0.25,
    ];

    /**
     * Normalize a server-side contact value to the contract enum, or null
     * when absent/null/invalid (null semantics A: emit no field). An explicit
     * `unknown` is a real value and is preserved.
     */
    private function normalizeContact(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $normalized = strtolower(trim($raw));

        return isset(self::CONTACT_WEIGHTS[$normalized]) ? $normalized : null;
    }

    private function flattenMaterials(array $product): array
    {
        $entries = []; // list of ['component' => array, 'contact' => ?string]
        if (isset($product['sections']) && is_array($product['sections'])) {
            foreach ($product['sections'] as $section) {
                $contact = $this->normalizeContact($section['contact_likelihood'] ?? null);
                foreach ((array) ($section['components'] ?? []) as $component) {
                    $entries[] = ['component' => (array) $component, 'contact' => $contact];
                }
            }
        } elseif (isset($product['materials']) && is_array($product['materials'])) {
            foreach ($product['materials'] as $component) {
                $component = (array) $component;
                $entries[] = [
                    'component' => $component,
                    'contact' => $this->normalizeContact($component['contact_likelihood'] ?? null),
                ];
            }
        }

        // B-2 maximum rule: the same material appearing in multiple sections
        // carries the maximum contact (by contract weight) across its
        // sections on every row. Rows and percentages are never merged or
        // altered — only the optional contact field is harmonized.
        $maxByIdentity = [];
        foreach ($entries as $entry) {
            $identity = $this->materialIdentity($entry['component']);
            $contact = $entry['contact'];
            if ($identity !== null && $contact !== null) {
                $current = $maxByIdentity[$identity] ?? null;
                if ($current === null
                    || self::CONTACT_WEIGHTS[$contact] > self::CONTACT_WEIGHTS[$current]) {
                    $maxByIdentity[$identity] = $contact;
                }
            }
        }

        $materials = [];
        foreach ($entries as $entry) {
            $identity = $this->materialIdentity($entry['component']);
            $contact = $entry['contact'];
            if ($identity !== null && isset($maxByIdentity[$identity])) {
                $contact = $maxByIdentity[$identity];
            }
            $materials[] = $this->serializeMaterial($entry['component'], $contact);
        }

        return $materials;
    }

    /**
     * Grouping key for "the same material": canonical material, else base
     * fiber, else the provenance raw label — lowercased for stable matching.
     *
     * @param  array<string, mixed>  $component
     */
    private function materialIdentity(array $component): ?string
    {
        foreach (['canonical_material', 'base_fiber'] as $key) {
            $value = $component[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return strtolower(trim($value));
            }
        }

        $provenance = is_array($component['provenance'] ?? null) ? $component['provenance'] : [];
        $rawLabel = trim((string) ($provenance['raw_label'] ?? $component['source_text'] ?? ''));

        return $rawLabel !== '' ? strtolower($rawLabel) : null;
    }

    /**
     * Whitelist one component: verification/eligibility/provenance never copied.
     *
     * @param  array<string, mixed>  $component
     */
    private function serializeMaterial(array $component, ?string $contactLikelihood = null): array
    {
        $provenance = is_array($component['provenance'] ?? null) ? $component['provenance'] : [];
        $rawLabel = trim((string) ($provenance['raw_label']
            ?? $component['source_text']
            ?? $component['canonical_material']
            ?? ''));

        if ($rawLabel === '') {
            throw new InvalidArgumentException('Material component has no raw_label or canonical_material.');
        }

        $material = ['raw_label' => $rawLabel];

        foreach (['canonical_material', 'material_class', 'base_fiber', 'taxonomy_status'] as $key) {
            $value = $component[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $material[$key] = trim($value);
            }
        }

        if (isset($component['percentage']) && $component['percentage'] !== null) {
            $material['percentage'] = (float) $component['percentage'];
        }

        foreach (['sourcing_modifier', 'treatment_modifier', 'fiber_variant_modifier', 'decomposition_status'] as $key) {
            $value = $component[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $material[$key] = trim($value);
            }
        }

        // B-2 additive field (experimental Python path only): omitted entirely
        // when the section value is absent/null/invalid (legacy semantics);
        // an explicit `unknown` is sent as-is. Sourced server-side only —
        // never from client metadata.
        if ($contactLikelihood !== null) {
            $material['contact_likelihood'] = $contactLikelihood;
        }

        return $material;
    }
}
