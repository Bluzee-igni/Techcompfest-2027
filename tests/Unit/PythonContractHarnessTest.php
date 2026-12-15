<?php

namespace Tests\Unit;

use App\Services\Python\PythonRankRequestSerializer;
use App\Services\Python\PythonRankResponseValidator;
use App\Services\Python\TaxonomyVersionMismatchException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Mockery;
use Tests\TestCase;

/**
 * Stage 4.2.5 harness: Laravel serializer/validator against the shared golden
 * fixtures owned by skinfit-ai (single source, no copy in this repository).
 * Pure unit tests — no database access, no HTTP client, no persistence.
 */
class PythonContractHarnessTest extends TestCase
{
    private function goldenCases(): array
    {
        $path = base_path('../skinfit-ai/tests/fixtures/contract/golden_contract_cases.json');
        if (! is_file($path)) {
            $this->markTestSkipped('Requires sibling skinfit-ai checkout for golden contract fixtures.');
        }

        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);

        return $decoded['cases'];
    }

    private function caseById(string $id): array
    {
        foreach ($this->goldenCases() as $case) {
            if (($case['id'] ?? null) === $id) {
                return $case;
            }
        }
        $this->fail("Golden case {$id} not found.");
    }

    /**
     * Build a Laravel-shaped product array from a golden candidate.
     * Materials become one section whose components carry provenance.raw_label
     * (or two sections when $splitSections is true, mirroring case 04).
     */
    private function productFromCandidate(array $candidate, bool $splitSections = false): array
    {
        $components = array_map(static function (array $material): array {
            $component = $material;
            $component['provenance'] = ['raw_label' => $material['raw_label']];
            unset($component['raw_label']);

            return $component;
        }, $candidate['materials'] ?? []);

        $product = [
            'product_id' => $candidate['product_id'],
            'category' => $candidate['category'] ?? null,
            'subcategory' => $candidate['subcategory'] ?? null,
            'color_families' => $candidate['color_families'] ?? [],
        ];

        if ($splitSections && count($components) > 1) {
            $product['sections'] = [
                ['section_role' => 'lining', 'components' => [$components[0]]],
                ['section_role' => 'outer_shell', 'components' => array_slice($components, 1)],
            ];
        } else {
            $product['sections'] = [
                ['section_role' => 'main', 'components' => $components],
            ];
        }

        return $product;
    }

    public function test_serializer_matches_golden_single_material_case(): void
    {
        $case = $this->caseById('01-single-material-preferred-match');
        $request = $case['request'];
        $products = array_map(fn (array $c): array => $this->productFromCandidate($c), $request['inline_candidates']);

        $payload = (new PythonRankRequestSerializer)->serializeRequest(
            $products,
            $request['allowed_product_ids'],
            $request['preferences'],
            'req-harness-1',
        );

        $this->assertSame($request['allowed_product_ids'], $payload['allowed_product_ids']);
        $this->assertSame('req-harness-1', $payload['request_id']);
        $this->assertSame($request['preferences'], $payload['preferences']);
        $this->assertCount(2, $payload['inline_candidates']);

        $first = $payload['inline_candidates'][0];
        $this->assertSame('golden-a', $first['product_id']);
        $this->assertSame('top', $first['category']);
        $this->assertSame('Cotton', $first['materials'][0]['raw_label']);
        $this->assertSame('cotton', $first['materials'][0]['canonical_material']);
        $this->assertSame('fiber', $first['materials'][0]['material_class']);

        // Verification/eligibility/provenance must never cross the boundary.
        $flat = json_encode($payload, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('verification_status', $flat);
        $this->assertStringNotContainsString('provenance', $flat);
        $this->assertStringNotContainsString('eligibility', $flat);
    }

    public function test_serializer_flattens_multiple_sections(): void
    {
        $case = $this->caseById('04-multiple-sections-flattened-by-sender');
        $request = $case['request'];
        $products = array_map(
            fn (array $c): array => $this->productFromCandidate($c, splitSections: true),
            $request['inline_candidates'],
        );

        $payload = (new PythonRankRequestSerializer)->serializeRequest(
            $products,
            $request['allowed_product_ids'],
            [],
        );

        $materials = $payload['inline_candidates'][0]['materials'];
        $this->assertCount(2, $materials);
        $this->assertSame(['Cotton', 'Linen'], array_column($materials, 'raw_label'));
    }

    public function test_serializer_transports_percentage_and_modifiers(): void
    {
        $case = $this->caseById('03-percentage-composition-transported-not-scored');
        $request = $case['request'];
        $products = array_map(fn (array $c): array => $this->productFromCandidate($c), $request['inline_candidates']);

        $payload = (new PythonRankRequestSerializer)->serializeRequest(
            $products,
            $request['allowed_product_ids'],
            $request['preferences'],
        );

        $this->assertSame(80.0, $payload['inline_candidates'][0]['materials'][0]['percentage']);
        $this->assertSame(20.0, $payload['inline_candidates'][0]['materials'][1]['percentage']);
    }

    public function test_serializer_rejects_candidate_outside_allowed(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PythonRankRequestSerializer)->serializeRequest(
            [['product_id' => 'golden-intruder', 'sections' => []]],
            ['golden-allowed'],
            [],
        );
    }

    public function test_serializer_rejects_product_id_over_255_chars(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PythonRankRequestSerializer)->serializeProduct([
            'product_id' => str_repeat('x', 256),
            'sections' => [],
        ]);
    }

    public function test_serializer_omits_null_category(): void
    {
        $case = $this->caseById('11-category-nullable');
        $candidate = $case['request']['inline_candidates'][0];

        $serialized = (new PythonRankRequestSerializer)->serializeProduct(
            $this->productFromCandidate($candidate),
        );

        $this->assertSame('golden-nocat', $serialized['product_id']);
        $this->assertArrayNotHasKey('category', $serialized);
    }

    public function test_taxonomy_version_config_key_exists(): void
    {
        $this->assertArrayHasKey('python_taxonomy_version', config('skinfit_python'));
    }

    public function test_validator_maps_reason_codes_verbatim(): void
    {
        $response = [
            'request_id' => 'req-harness-1',
            'algorithm' => 'rule-based-v2',
            'algorithm_version' => '1.0.0',
            'taxonomy_version' => '1.0.0',
            'ranked' => [
                ['product_id' => 'golden-a', 'score' => 0.8, 'rank' => 1, 'reason_codes' => ['preferred_material_match']],
                ['product_id' => 'golden-b', 'score' => 0.5, 'rank' => 2, 'reason_codes' => []],
            ],
        ];

        $mapped = (new PythonRankResponseValidator)->validateAndMap(
            $response,
            ['golden-a', 'golden-b'],
            '1.0.0',
        );

        $this->assertSame('1.0.0', $mapped['taxonomy_version']);
        $this->assertCount(2, $mapped['entries']);
        $this->assertSame('python', $mapped['entries'][0]['source']);
        $this->assertSame('1.0.0', $mapped['entries'][0]['algorithm_version']);
        $this->assertSame(['preferred_material_match'], $mapped['entries'][0]['codes']);
        $this->assertSame([], $mapped['entries'][1]['codes']);
    }

    public function test_validator_rejects_unsubmitted_product(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PythonRankResponseValidator)->validateAndMap([
            'request_id' => 'r',
            'algorithm' => 'rule-based-v2',
            'algorithm_version' => '1.0.0',
            'taxonomy_version' => '1.0.0',
            'ranked' => [
                ['product_id' => 'golden-intruder', 'score' => 0.5, 'rank' => 1, 'reason_codes' => []],
            ],
        ], ['golden-a'], '1.0.0');
    }

    public function test_validator_rejects_duplicate_ranked_products(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PythonRankResponseValidator)->validateAndMap([
            'request_id' => 'r',
            'algorithm' => 'rule-based-v2',
            'algorithm_version' => '1.0.0',
            'taxonomy_version' => '1.0.0',
            'ranked' => [
                ['product_id' => 'golden-a', 'score' => 0.8, 'rank' => 1, 'reason_codes' => []],
                ['product_id' => 'golden-a', 'score' => 0.5, 'rank' => 2, 'reason_codes' => []],
            ],
        ], ['golden-a', 'golden-b'], '1.0.0');
    }

    public function test_validator_throws_on_taxonomy_mismatch(): void
    {
        Log::spy();

        try {
            (new PythonRankResponseValidator)->validateAndMap([
                'request_id' => 'r',
                'algorithm' => 'rule-based-v2',
                'algorithm_version' => '1.0.0',
                'taxonomy_version' => '1.0.0',
                'ranked' => [],
            ], [], '9.9.9');
            $this->fail('Expected TaxonomyVersionMismatchException.');
        } catch (TaxonomyVersionMismatchException $e) {
            $this->assertSame('9.9.9', $e->expectedVersion);
            $this->assertSame('1.0.0', $e->actualVersion);
        }

        Log::shouldHaveReceived('warning')
            ->once()
            ->with('skinfit.taxonomy_version_mismatch', Mockery::type('array'));
    }
}
