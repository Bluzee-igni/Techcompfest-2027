<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Services\Recommendation\V2\V2EligibilityGate;
use App\Services\Recommendation\V2\V2MaterialMatcher;
use App\Services\Recommendation\V2\V2RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Stage 13.4A — Eligibility & Data Integrity Evaluation (E01–E18).
 * Uses explicit simulation fixtures only; does not alter production code or datasets.
 */
class V2EligibilityEvaluationTest extends TestCase
{
    use RefreshDatabase;

    protected function makeProduct(array $overrides = [], array $sections = []): V2Product
    {
        $pid = $overrides['product_id'] ?? ('sim_' . uniqid());
        $product = V2Product::create(array_merge([
            'product_id' => $pid,
            'source_dataset' => 'asos',
            'source_url' => "https://example.test/{$pid}",
            'product_name' => "Sim {$pid}",
            'category' => 'one_piece',
            'subcategory' => 'dress',
            'brand' => 'SimBrand',
            'price_amount' => 45.0,
            'price_currency' => null,
            'color_families' => ['black'],
            'fit_type' => null,
            'pattern' => null,
            'style_tags' => [],
            'seasons' => [],
            'image_urls' => ['https://example.test/img.jpg'],
            'care_notes' => 'Machine wash',
            'material_eligibility' => 'valid_unverified',
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
            'verified_at' => null,
            'eligibility_reasons' => [],
            'provenance_summary' => [],
        ], $overrides));

        if ($sections === []) {
            $sections = [[
                'section_id' => 'sec_01_main',
                'section_name' => 'main',
                'section_role' => 'primary_shell',
                'contact_likelihood' => 'likely_direct',
                'composition_total' => 100.0,
                'composition_completeness' => 'complete_100',
                'verification_status' => 'unverified_extracted',
                'source_text' => 'Main: 100% Cotton',
                'components' => [[
                    'canonical_material' => 'cotton',
                    'material_class' => 'fiber',
                    'percentage' => 100.0,
                    'base_fiber' => 'cotton',
                    'taxonomy_status' => 'canonical',
                    'decomposition_status' => 'exact_base',
                    'source_text' => '100% Cotton',
                ]],
            ]];
        }

        foreach ($sections as $sec) {
            $comps = $sec['components'] ?? [];
            unset($sec['components']);
            $secModel = V2MaterialSection::create(array_merge([
                'v2_product_id' => $product->id,
                'section_id' => 'sec_01_main',
                'section_name' => 'main',
                'section_role' => 'primary_shell',
                'contact_likelihood' => 'likely_direct',
                'composition_total' => 100.0,
                'composition_completeness' => 'complete_100',
                'verification_status' => 'unverified_extracted',
                'source_text' => 'Main: 100% Cotton',
                'provenance' => [],
            ], $sec));

            foreach ($comps as $comp) {
                V2MaterialComponent::create(array_merge([
                    'v2_material_section_id' => $secModel->id,
                    'canonical_material' => 'cotton',
                    'material_class' => 'fiber',
                    'percentage' => 100.0,
                    'base_fiber' => 'cotton',
                    'taxonomy_status' => 'canonical',
                    'decomposition_status' => 'exact_base',
                    'source_text' => '100% Cotton',
                    'provenance' => [],
                ], $comp));
            }
        }

        return $product->fresh('sections.components');
    }

    /** E01–E08: All eligibility statuses in V2EligibilityGate */
    public function test_e01_to_e08_eligibility_gate_status_matrix(): void
    {
        $gate = app(V2EligibilityGate::class);

        // E01: verified_eligible (ratified) -> included
        $e01 = $this->makeProduct([
            'product_id' => 'e01_verified',
            'material_eligibility' => 'verified_eligible',
            'formal_verification_status' => 'ratified',
            'verified_at' => now(),
        ]);
        $r01 = $gate->evaluate($e01);
        $this->assertTrue($r01['eligible']);
        $this->assertTrue($r01['is_verified']);

        // E02: valid_unverified -> included with unverified notice
        $e02 = $this->makeProduct([
            'product_id' => 'e02_unverified',
            'material_eligibility' => 'valid_unverified',
        ]);
        $r02 = $gate->evaluate($e02);
        $this->assertTrue($r02['eligible']);
        $this->assertFalse($r02['is_verified']);
        $this->assertSame('valid_unverified', $r02['verification_notice']['status']);
        $this->assertSame('not_ratified', $r02['verification_notice']['formal_verification']);

        // E03–E07: Forbidden & unknown statuses -> excluded
        foreach ([
            'e03_quarantined' => 'quarantined_unresolved',
            'e04_insufficient' => 'insufficient_material_data',
            'e05_schema' => 'requires_schema_support',
            'e06_source_err' => 'source_error_blocked',
            'e07_unknown' => 'totally_unknown_status',
        ] as $pid => $status) {
            $prod = $this->makeProduct(['product_id' => $pid, 'material_eligibility' => $status]);
            $this->assertFalse($gate->isEligible($prod), "Expected {$status} to be excluded");
        }

        // E08: Null eligibility status at gate level -> excluded
        $e08 = new V2Product(['product_id' => 'e08_null', 'material_eligibility' => null]);
        $this->assertFalse($gate->isEligible($e08));
    }

    /** E09–E12: Mixed candidates, browse/personalized modes, and M fallback safety */
    public function test_e09_to_e12_no_leakage_across_browse_personalized_and_below_m(): void
    {
        config(['recommendation.candidate_limit_per_category' => 15]);

        $this->makeProduct(['product_id' => 'elig_verified', 'material_eligibility' => 'verified_eligible', 'formal_verification_status' => 'ratified', 'verified_at' => now()]);
        $this->makeProduct(['product_id' => 'elig_unverified', 'material_eligibility' => 'valid_unverified']);
        $this->makeProduct(['product_id' => 'inelig_quarantined', 'material_eligibility' => 'quarantined_unresolved']);
        $this->makeProduct(['product_id' => 'inelig_insufficient', 'material_eligibility' => 'insufficient_material_data']);
        $this->makeProduct(['product_id' => 'inelig_schema', 'material_eligibility' => 'requires_schema_support']);
        $this->makeProduct(['product_id' => 'inelig_source_err', 'material_eligibility' => 'source_error_blocked']);
        $this->makeProduct(['product_id' => 'inelig_unknown', 'material_eligibility' => 'unknown_custom']);

        $service = app(V2RecommendationService::class);

        // E09 + E10 + E12: Browse mode with only 2 eligible (< M=15)
        $browse = $service->getRecommendations(null, null, 'campus_work');
        $this->assertSame('browse', $browse['mode']);
        $this->assertCount(2, $browse['recommendations']);
        $returnedIds = array_map(fn ($r) => $r['products'][0]['product_id'], $browse['recommendations']);
        $this->assertSame(['elig_verified', 'elig_unverified'], $returnedIds);

        // E11: Personalized mode excludes all ineligible products
        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => [],
            'preferred_materials' => ['cotton'],
        ]);
        $pers = $service->getRecommendations($user, null, 'campus_work');
        $this->assertSame('personalized', $pers['mode']);
        $this->assertCount(2, $pers['recommendations']);
        $persIds = array_map(fn ($r) => $r['products'][0]['product_id'], $pers['recommendations']);
        $this->assertSame(['elig_verified', 'elig_unverified'], $persIds);
    }

    /** E13 & E15: Uncertain material & missing material data never produce unsupported match */
    public function test_e13_and_e15_uncertain_and_missing_material_safety(): void
    {
        $matcher = app(V2MaterialMatcher::class);

        // E13: Product containing uncertain material (other fibres)
        $uncProd = $this->makeProduct(['product_id' => 'e13_unc'], [[
            'section_id' => 'sec_01_main',
            'section_name' => 'main',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'likely_direct',
            'components' => [[
                'canonical_material' => 'other fibres',
                'material_class' => 'other_material',
                'percentage' => 100.0,
                'base_fiber' => null,
                'taxonomy_status' => 'uncertain_review',
                'decomposition_status' => 'uncertain',
            ]],
        ]]);
        $resUnc = $matcher->evaluate($uncProd, ['other fibres', 'cotton'], []);
        $this->assertTrue($resUnc['hard_excluded']);
        $this->assertSame(0.0, $resUnc['material_score']);

        // E15: Product with empty sections (missing material data)
        $emptyProd = V2Product::create([
            'product_id' => 'e15_empty',
            'source_dataset' => 'asos',
            'source_url' => 'https://example.test/e15',
            'product_name' => 'Empty Mat',
            'category' => 'one_piece',
            'material_eligibility' => 'insufficient_material_data',
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
        ]);
        $resEmpty = $matcher->evaluate($emptyProd->fresh('sections.components'), ['cotton'], []);
        $this->assertSame(0.0, $resEmpty['material_score']);
        $this->assertEmpty($resEmpty['reasons']);
        $this->assertFalse(app(V2EligibilityGate::class)->isEligible($emptyProd));
    }

    /** E14, E16, E17: Import integrity for multi-section, modifiers, and duplicate product_id */
    public function test_e14_e16_e17_import_integrity_sections_modifiers_and_duplicates(): void
    {
        $simJson = [
            [
                'product_id' => 'sim_imp_1',
                'source_dataset' => 'asos',
                'source_url' => 'https://example.test/sim_imp_1',
                'product_name' => 'Sim Coat',
                'category' => 'outer',
                'subcategory' => 'coat',
                'brand' => 'SimBrand',
                'price_amount' => 120.0,
                'price_currency' => null,
                'color_families' => ['brown'],
                'fit_type' => null,
                'pattern' => null,
                'style_tags' => [],
                'seasons' => [],
                'image_urls' => ['https://example.test/c.jpg'],
                'care_notes' => 'Wipe clean',
                'eligibility' => [
                    'catalog_eligibility' => 'eligible',
                    'material_eligibility' => 'valid_unverified',
                    'eligibility_reasons' => ['Complete 100%'],
                ],
                'material_provenance' => [
                    'formal_verification' => ['status' => 'not_ratified'],
                    'verified_at' => null,
                ],
                'material_sections' => [
                    [
                        'section_id' => 'sec_01_main',
                        'section_name' => 'main',
                        'section_role' => 'primary_shell',
                        'contact_likelihood' => 'unlikely_direct',
                        'composition_total' => 100,
                        'composition_completeness' => 'complete_100',
                        'verification_status' => 'unverified_extracted',
                        'provenance' => ['source_text' => 'Main: 100% Waxed Cotton'],
                        'materials' => [[
                            'canonical_material' => 'waxed cotton',
                            'material_class' => 'fiber',
                            'percentage' => 100,
                            'base_fiber' => 'cotton',
                            'sourcing_modifier' => null,
                            'treatment_modifier' => 'waxed',
                            'fiber_variant_modifier' => null,
                            'taxonomy_status' => 'canonical',
                            'decomposition_status' => 'decomposed',
                            'source_text' => '100% Waxed Cotton',
                            'provenance' => ['raw_label' => 'Waxed Cotton'],
                        ]],
                    ],
                    [
                        'section_id' => 'sec_02_lining',
                        'section_name' => 'lining',
                        'section_role' => 'lining',
                        'contact_likelihood' => 'possible_direct',
                        'composition_total' => 70,
                        'composition_completeness' => 'complete_100',
                        'verification_status' => 'unverified_extracted',
                        'provenance' => ['source_text' => 'Lining: 70% Recycled Polyester, 30% Merino Wool'],
                        'materials' => [
                            [
                                'canonical_material' => 'recycled polyester',
                                'material_class' => 'fiber',
                                'percentage' => 70,
                                'base_fiber' => 'polyester',
                                'sourcing_modifier' => 'recycled',
                                'treatment_modifier' => null,
                                'fiber_variant_modifier' => null,
                                'taxonomy_status' => 'canonical',
                                'decomposition_status' => 'decomposed',
                                'source_text' => '70% Recycled Polyester',
                                'provenance' => ['raw_label' => 'Recycled Polyester'],
                            ],
                            [
                                'canonical_material' => 'merino wool',
                                'material_class' => 'fiber',
                                'percentage' => 30,
                                'base_fiber' => 'wool',
                                'sourcing_modifier' => null,
                                'treatment_modifier' => null,
                                'fiber_variant_modifier' => 'merino',
                                'taxonomy_status' => 'canonical',
                                'decomposition_status' => 'decomposed',
                                'source_text' => '30% Merino Wool',
                                'provenance' => ['raw_label' => 'Merino Wool'],
                            ],
                        ],
                    ],
                ],
            ],
            // E17: Duplicate product_id in same import batch -> importer upserts cleanly
            [
                'product_id' => 'sim_imp_1',
                'source_dataset' => 'asos',
                'source_url' => 'https://example.test/sim_imp_1',
                'product_name' => 'Sim Coat Updated',
                'category' => 'outer',
                'material_eligibility' => 'valid_unverified',
                'eligibility' => ['catalog_eligibility' => 'eligible', 'material_eligibility' => 'valid_unverified'],
                'material_provenance' => ['formal_verification' => ['status' => 'not_ratified'], 'verified_at' => null],
                'material_sections' => [
                    [
                        'section_id' => 'sec_01_main',
                        'section_name' => 'main',
                        'section_role' => 'primary_shell',
                        'contact_likelihood' => 'unlikely_direct',
                        'composition_total' => 100,
                        'composition_completeness' => 'complete_100',
                        'verification_status' => 'unverified_extracted',
                        'provenance' => ['source_text' => 'Main: 100% Waxed Cotton'],
                        'materials' => [[
                            'canonical_material' => 'waxed cotton',
                            'material_class' => 'fiber',
                            'percentage' => 100,
                            'base_fiber' => 'cotton',
                            'sourcing_modifier' => null,
                            'treatment_modifier' => 'waxed',
                            'fiber_variant_modifier' => null,
                            'taxonomy_status' => 'canonical',
                            'decomposition_status' => 'decomposed',
                            'source_text' => '100% Waxed Cotton',
                            'provenance' => ['raw_label' => 'Waxed Cotton'],
                        ]],
                    ],
                    [
                        'section_id' => 'sec_02_lining',
                        'section_name' => 'lining',
                        'section_role' => 'lining',
                        'contact_likelihood' => 'possible_direct',
                        'composition_total' => 100,
                        'composition_completeness' => 'complete_100',
                        'verification_status' => 'unverified_extracted',
                        'provenance' => ['source_text' => 'Lining: 70% Recycled Polyester, 30% Merino Wool'],
                        'materials' => [
                            [
                                'canonical_material' => 'recycled polyester',
                                'material_class' => 'fiber',
                                'percentage' => 70,
                                'base_fiber' => 'polyester',
                                'sourcing_modifier' => 'recycled',
                                'treatment_modifier' => null,
                                'fiber_variant_modifier' => null,
                                'taxonomy_status' => 'canonical',
                                'decomposition_status' => 'decomposed',
                                'source_text' => '70% Recycled Polyester',
                                'provenance' => ['raw_label' => 'Recycled Polyester'],
                            ],
                            [
                                'canonical_material' => 'merino wool',
                                'material_class' => 'fiber',
                                'percentage' => 30,
                                'base_fiber' => 'wool',
                                'sourcing_modifier' => null,
                                'treatment_modifier' => null,
                                'fiber_variant_modifier' => 'merino',
                                'taxonomy_status' => 'canonical',
                                'decomposition_status' => 'decomposed',
                                'source_text' => '30% Merino Wool',
                                'provenance' => ['raw_label' => 'Merino Wool'],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $tmpPath = storage_path('app/sim_eval_13_4a.json');
        file_put_contents($tmpPath, json_encode($simJson));
        try {
            $this->artisan('catalog:import-v2', ['--path' => $tmpPath])->assertExitCode(0);
        } finally {
            @unlink($tmpPath);
        }

        // E17: Unique product_id preserved (1 row, updated name)
        $this->assertSame(1, V2Product::where('product_id', 'sim_imp_1')->count());
        $prod = V2Product::with('sections.components')->where('product_id', 'sim_imp_1')->firstOrFail();
        $this->assertSame('Sim Coat Updated', $prod->product_name);

        // E14: Multiple material sections preserved distinctly
        $this->assertCount(2, $prod->sections);
        $this->assertSame('sec_01_main', $prod->sections[0]->section_id);
        $this->assertSame('sec_02_lining', $prod->sections[1]->section_id);
        $this->assertCount(1, $prod->sections[0]->components);
        $this->assertCount(2, $prod->sections[1]->components);

        // E16: Modifiers & percentages preserved exactly
        $c0 = $prod->sections[0]->components[0];
        $this->assertSame('cotton', $c0->base_fiber);
        $this->assertSame('waxed', $c0->treatment_modifier);
        $this->assertSame(100.0, $c0->percentage);

        $c1 = $prod->sections[1]->components[0];
        $this->assertSame('polyester', $c1->base_fiber);
        $this->assertSame('recycled', $c1->sourcing_modifier);
        $this->assertSame(70.0, $c1->percentage);

        $c2 = $prod->sections[1]->components[1];
        $this->assertSame('wool', $c2->base_fiber);
        $this->assertSame('merino', $c2->fiber_variant_modifier);
        $this->assertSame(30.0, $c2->percentage);
    }

    /** E18: Null or missing optional attributes do not crash or fabricate values */
    public function test_e18_null_and_missing_optional_attributes_safe(): void
    {
        $this->makeProduct([
            'product_id' => 'e18_sparse',
            'subcategory' => null,
            'brand' => null,
            'price_amount' => null,
            'price_currency' => null,
            'color_families' => [],
            'fit_type' => null,
            'pattern' => null,
            'style_tags' => [],
            'seasons' => [],
            'care_notes' => null,
        ]);

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => ['loose'],
            'max_price' => 50.0,
            'strict_price_filter' => false,
        ]);

        $res = app(V2RecommendationService::class)->getRecommendations($user, null, 'campus_work');
        $this->assertSame('success', $res['status']);
        $rec = $res['recommendations'][0];
        $this->assertNull($rec['products'][0]['brand']);
        $this->assertNull($rec['products'][0]['price_amount']);
        $notices = implode(' ', $rec['missing_data_notices']);
        $this->assertStringContainsString('fit_type', $notices);
        $this->assertStringContainsString('harga', $notices);
    }
}
