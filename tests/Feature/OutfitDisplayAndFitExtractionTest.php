<?php

namespace Tests\Feature;

use App\Models\V2Product;
use App\Services\Recommendation\V2\V2MaterialMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutfitDisplayAndFitExtractionTest extends TestCase
{
    use RefreshDatabase;

    private function makeImportRecord(string $productId, string $productName, ?string $fitType = null): array
    {
        return [
            'product_id' => $productId,
            'source_dataset' => 'asos',
            'source_url' => "https://example.com/{$productId}",
            'product_name' => $productName,
            'category' => 'one_piece',
            'subcategory' => 'dress',
            'brand' => 'Only',
            'price_amount' => 20.0,
            'price_currency' => null,
            'color_families' => ['neutral'],
            'fit_type' => $fitType,
            'pattern' => 'floral',
            'style_tags' => ['casual'],
            'seasons' => [],
            'image_urls' => ['https://example.com/img.jpg'],
            'care_notes' => null,
            'material_sections' => [
                [
                    'section_id' => 'sec_01_body',
                    'section_name' => 'body',
                    'section_role' => 'primary_shell',
                    'contact_likelihood' => 'likely_direct',
                    'composition_total' => 100.0,
                    'composition_completeness' => 'complete_100',
                    'verification_status' => 'unverified_extracted',
                    'provenance' => ['source_text' => 'Body: 100% Viscose'],
                    'materials' => [
                        [
                            'canonical_material' => 'viscose',
                            'material_class' => 'fiber',
                            'percentage' => 100.0,
                            'base_fiber' => 'viscose',
                            'sourcing_modifier' => null,
                            'treatment_modifier' => null,
                            'fiber_variant_modifier' => null,
                            'taxonomy_status' => 'canonical',
                            'decomposition_status' => 'exact_base',
                            'source_text' => '100% Viscose',
                            'provenance' => ['raw_label' => 'Viscose'],
                        ],
                    ],
                ],
            ],
            'material_provenance' => [
                'formal_verification' => ['status' => 'not_ratified'],
                'verified_at' => null,
            ],
            'eligibility' => [
                'material_eligibility' => 'valid_unverified',
                'catalog_eligibility' => 'eligible',
                'eligibility_reasons' => ['complete_composition'],
            ],
        ];
    }

    public function test_v2_material_matcher_reasons_and_warnings_do_not_leak_raw_snake_case_enums(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'v2_fit_').'.json';
        file_put_contents($tmpPath, json_encode([
            $this->makeImportRecord('p_viscose', 'Only mini cami dress with tie front detail in paisley print'),
        ]));

        try {
            $this->artisan('catalog:import-v2', ['--path' => $tmpPath])->assertExitCode(0);

            $product = V2Product::with('sections.components')->where('product_id', 'p_viscose')->firstOrFail();
            $matcher = app(V2MaterialMatcher::class);
            $eval = $matcher->evaluate($product, ['viscose'], [], false);

            $this->assertNotEmpty($eval['reasons']);
            $joined = implode(' ', $eval['reasons']);
            $this->assertStringNotContainsString('primary_shell', $joined);
            $this->assertStringNotContainsString('likely_direct', $joined);
            $this->assertStringContainsString('100% viscose', $joined);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_importer_extracts_explicit_fit_type_from_title_without_guessing_ambiguous_titles(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'v2_fit_').'.json';
        file_put_contents($tmpPath, json_encode([
            $this->makeImportRecord('p_loose', 'ASOS DESIGN oversized linen shirt in cream'),
            $this->makeImportRecord('p_fitted', 'Only slim fit ribbed top in black'),
            $this->makeImportRecord('p_regular', 'Selected Homme regular fit oxford shirt'),
            $this->makeImportRecord('p_unknown', 'Only mini cami dress with tie front detail in paisley print'),
            $this->makeImportRecord('p_keep_source', 'Oversized looking title', 'fitted'),
        ]));

        try {
            $this->artisan('catalog:import-v2', ['--path' => $tmpPath])->assertExitCode(0);

            $this->assertSame('loose', V2Product::where('product_id', 'p_loose')->value('fit_type'));
            $this->assertSame('fitted', V2Product::where('product_id', 'p_fitted')->value('fit_type'));
            $this->assertSame('regular', V2Product::where('product_id', 'p_regular')->value('fit_type'));
            $this->assertNull(V2Product::where('product_id', 'p_unknown')->value('fit_type'));
            $this->assertSame('fitted', V2Product::where('product_id', 'p_keep_source')->value('fit_type'));
        } finally {
            @unlink($tmpPath);
        }
    }
}
