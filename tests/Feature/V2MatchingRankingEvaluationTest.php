<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\Region;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Models\WeatherSnapshot;
use App\Services\Recommendation\V2\V2MaterialMatcher;
use App\Services\Recommendation\V2\V2RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Stage 13.4B — Material Matching, Ranking & Explanation Audit (M01–M24).
 * Uses explicit simulation fixtures only; does not alter production code or datasets.
 */
class V2MatchingRankingEvaluationTest extends TestCase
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
            'price_amount' => 40.0,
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
                    'sourcing_modifier' => null,
                    'treatment_modifier' => null,
                    'fiber_variant_modifier' => null,
                    'taxonomy_status' => 'canonical',
                    'decomposition_status' => 'exact_base',
                    'source_text' => '100% Cotton',
                    'provenance' => [],
                ], $comp));
            }
        }

        return $product->fresh('sections.components');
    }

    /** M01–M05: Preferred material matching (direct, blend, modifier, missing, uncertain) */
    public function test_m01_to_m05_preferred_material_matching(): void
    {
        $matcher = app(V2MaterialMatcher::class);

        // M01: Direct preferred material
        $pDirect = $this->makeProduct(['product_id' => 'm01'], [[
            'components' => [['canonical_material' => 'cotton', 'base_fiber' => 'cotton', 'percentage' => 100.0]],
        ]]);
        $r01 = $matcher->evaluate($pDirect, ['cotton'], []);
        $this->assertEquals(20.0, $r01['material_score']);
        $this->assertNotEmpty($r01['reasons']);

        // M02: Preferred material in blend
        $pBlend = $this->makeProduct(['product_id' => 'm02'], [[
            'components' => [
                ['canonical_material' => 'cotton', 'base_fiber' => 'cotton', 'percentage' => 60.0],
                ['canonical_material' => 'polyester', 'base_fiber' => 'polyester', 'percentage' => 40.0],
            ],
        ]]);
        $r02 = $matcher->evaluate($pBlend, ['cotton'], []);
        $this->assertEquals(12.0, $r02['material_score']);

        // M03: Preferred material with modifier (organic cotton / recycled polyester / waxed cotton / merino wool)
        $pMod = $this->makeProduct(['product_id' => 'm03'], [[
            'components' => [[
                'canonical_material' => 'organic cotton',
                'base_fiber' => 'cotton',
                'sourcing_modifier' => 'organic',
                'percentage' => 100.0,
                'decomposition_status' => 'decomposed',
            ]],
        ]]);
        $this->assertEquals(20.0, $matcher->evaluate($pMod, ['cotton'], [])['material_score']);
        $this->assertEquals(20.0, $matcher->evaluate($pMod, ['organic cotton'], [])['material_score']);
        $this->assertSame('organic', $pMod->sections[0]->components[0]->sourcing_modifier);

        // M04: Preferred material absent
        $r04 = $matcher->evaluate($pDirect, ['linen'], []);
        $this->assertEquals(0.0, $r04['material_score']);
        $this->assertEmpty($r04['reasons']);

        // M05: Uncertain material never matches
        $pUnc = $this->makeProduct(['product_id' => 'm05'], [[
            'components' => [[
                'canonical_material' => 'tencel',
                'base_fiber' => null,
                'taxonomy_status' => 'uncertain_review',
                'decomposition_status' => 'uncertain',
                'percentage' => 100.0,
            ]],
        ]]);
        $r05 = $matcher->evaluate($pUnc, ['tencel', 'lyocell'], []);
        $this->assertTrue($r05['hard_excluded']);
        $this->assertEquals(0.0, $r05['material_score']);
    }

    /** M06–M12: Avoided material across section roles and contact_likelihood matrix */
    public function test_m06_to_m12_avoided_materials_and_contact_likelihood_matrix(): void
    {
        $matcher = app(V2MaterialMatcher::class);

        // M06–M10: Avoided material in primary_shell, lining, outer_panel, coating_or_backing, trim_or_detail
        foreach ([
            ['m06_shell', 'main', 'primary_shell', 'likely_direct'],
            ['m07_lining', 'lining', 'lining', 'possible_direct'],
            ['m08_outer', 'top', 'outer_panel', 'possible_direct'],
            ['m09_coat', 'coating', 'coating_or_backing', 'possible_direct'],
            ['m10_trim', 'rib', 'trim_or_detail', 'possible_direct'],
        ] as [$pid, $secName, $role, $contact]) {
            $prod = $this->makeProduct(['product_id' => $pid], [[
                'section_id' => "sec_01_{$secName}",
                'section_name' => $secName,
                'section_role' => $role,
                'contact_likelihood' => $contact,
                'components' => [['canonical_material' => 'wool', 'base_fiber' => 'wool', 'percentage' => 100.0]],
            ]]);
            $res = $matcher->evaluate($prod, [], ['wool'], false);
            $this->assertTrue($res['hard_excluded'], "Expected {$pid} ({$role}/{$contact}) to be hard excluded");
        }

        // M11: contact_likelihood=unknown -> conservative hard exclusion
        $pUnknown = $this->makeProduct(['product_id' => 'm11_unknown'], [[
            'section_id' => 'sec_01_unk',
            'section_name' => 'custom_panel',
            'section_role' => 'unknown',
            'contact_likelihood' => 'unknown',
            'components' => [['canonical_material' => 'wool', 'base_fiber' => 'wool', 'percentage' => 100.0]],
        ]]);
        $this->assertTrue($matcher->evaluate($pUnknown, [], ['wool'], false)['hard_excluded']);

        // M12: contact_likelihood=unlikely_direct -> soft penalty unless strict=true
        $pUnlikely = $this->makeProduct(['product_id' => 'm12_unlikely'], [[
            'section_id' => 'sec_01_pad',
            'section_name' => 'padding',
            'section_role' => 'insulation',
            'contact_likelihood' => 'unlikely_direct',
            'components' => [['canonical_material' => 'polyester', 'base_fiber' => 'polyester', 'percentage' => 100.0]],
        ]]);
        $resSoft = $matcher->evaluate($pUnlikely, [], ['polyester'], false);
        $this->assertFalse($resSoft['hard_excluded']);
        $this->assertEquals(-10.0, $resSoft['unlikely_avoided_penalty']);
        $this->assertTrue($matcher->evaluate($pUnlikely, [], ['polyester'], true)['hard_excluded']);
    }

    /** M13–M14: Multi-section boundary preservation and empty/incomplete section handling */
    public function test_m13_and_m14_multi_section_separation_and_empty_section(): void
    {
        $matcher = app(V2MaterialMatcher::class);

        // M13: Two sections (primary_shell=cotton/unlikely_direct, lining=viscose/possible_direct)
        $multi = $this->makeProduct(['product_id' => 'm13_multi'], [
            [
                'section_id' => 'sec_01_shell',
                'section_name' => 'shell',
                'section_role' => 'primary_shell',
                'contact_likelihood' => 'unlikely_direct',
                'components' => [['canonical_material' => 'cotton', 'base_fiber' => 'cotton', 'percentage' => 100.0]],
            ],
            [
                'section_id' => 'sec_02_lining',
                'section_name' => 'lining',
                'section_role' => 'lining',
                'contact_likelihood' => 'possible_direct',
                'components' => [['canonical_material' => 'viscose', 'base_fiber' => 'viscose', 'percentage' => 100.0]],
            ],
        ]);
        $r13 = $matcher->evaluate($multi, ['cotton', 'viscose'], []);
        // Normalized average across 2 sections: (1.0*0.25*20 + 1.0*0.75*20) / 2 = (5 + 15) / 2 = 10.0
        $this->assertEquals(10.0, $r13['material_score']);
        $this->assertCount(2, $r13['evidence']);

        // M14: Empty section components -> 0 score, no fabricated match
        $emptySec = $this->makeProduct(['product_id' => 'm14_empty_sec'], [[
            'section_id' => 'sec_01_main',
            'section_name' => 'main',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'likely_direct',
            'composition_completeness' => 'missing_or_unparseable',
            'components' => [],
        ]]);
        $r14 = $matcher->evaluate($emptySec, ['cotton'], []);
        $this->assertEquals(0.0, $r14['material_score']);
        $this->assertEmpty($r14['reasons']);
    }

    /** M15–M21: Ranking sensitivity (material, color, price, fit, activity/weather, determinism, limited pool) */
    public function test_m15_to_m21_ranking_sensitivity_and_determinism(): void
    {
        Region::create([
            'adm4_code' => '33.74.10.1001',
            'province_name' => 'Jawa Tengah',
            'city_name' => 'Semarang',
            'district_name' => 'Tembalang',
            'village_name' => 'Tembalang',
        ]);
        WeatherSnapshot::create([
            'region_code' => '33.74.10.1001',
            'temperature' => 21.0,
            'humidity' => 85,
            'weather_desc' => 'Hujan Ringan',
            'wind_speed' => 15.0,
            'analysis_date' => now(),
            'forecast_time' => now(),
            'fetched_at' => now(),
            'raw_payload' => ['ok' => true],
        ]);

        // 3 controlled one_piece products differing cleanly on material/color/price/fit
        $this->makeProduct([
            'product_id' => 'prod_A_poly_black_60_nullfit',
            'category' => 'one_piece',
            'color_families' => ['black'],
            'price_amount' => 60.0,
            'fit_type' => null,
        ], [[
            'components' => [['canonical_material' => 'polyester', 'base_fiber' => 'polyester', 'percentage' => 100.0]],
        ]]);

        $this->makeProduct([
            'product_id' => 'prod_B_cotton_blue_35_loose',
            'category' => 'one_piece',
            'color_families' => ['blue'],
            'price_amount' => 35.0,
            'fit_type' => 'loose',
        ], [[
            'components' => [['canonical_material' => 'cotton', 'base_fiber' => 'cotton', 'percentage' => 100.0]],
        ]]);

        $this->makeProduct([
            'product_id' => 'prod_C_linen_green_80_regular',
            'category' => 'one_piece',
            'color_families' => ['green'],
            'price_amount' => 80.0,
            'fit_type' => 'regular',
        ], [[
            'components' => [['canonical_material' => 'linen', 'base_fiber' => 'linen', 'percentage' => 100.0]],
        ]]);

        $service = app(V2RecommendationService::class);
        $ids = fn (array $res) => array_map(fn ($r) => $r['products'][0]['product_id'], $res['recommendations']);

        // Baseline (browse, no preferences) -> deterministic alphabetical tie-breaker A, B, C
        $base = $service->getRecommendations(null, null, 'campus_work');
        $this->assertSame(['prod_A_poly_black_60_nullfit', 'prod_B_cotton_blue_35_loose', 'prod_C_linen_green_80_regular'], $ids($base));

        // M15: Preferred material = linen -> C jumps to #1
        $resMat = $service->getRecommendations(null, null, 'campus_work', ['preferred_materials' => ['linen']]);
        $this->assertSame('prod_C_linen_green_80_regular', $ids($resMat)[0]);

        // M16: Preferred color = blue -> B jumps to #1
        $resCol = $service->getRecommendations(null, null, 'campus_work', ['preferred_colors' => ['blue']]);
        $this->assertSame('prod_B_cotton_blue_35_loose', $ids($resCol)[0]);

        // M17: Soft price max_price = 40 -> B (+3) #1, A (-5) & C (-5) below
        $resPrice = $service->getRecommendations(null, null, 'campus_work', ['max_price' => 40.0, 'strict_price_filter' => false]);
        $this->assertSame('prod_B_cotton_blue_35_loose', $ids($resPrice)[0]);

        // M18: Fit preference = loose (ASOS fit_type=null is NOT penalized, WFC loose gets +2)
        $userFit = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $userFit->id,
            'trigger_preferences' => [],
            'fit_preferences' => ['loose'],
        ]);
        $resFit = $service->getRecommendations($userFit, null, 'campus_work');
        $this->assertSame('prod_B_cotton_blue_35_loose', $ids($resFit)[0]);

        // M19: Activity / weather rainy does not fabricate fiber thermal claims
        $resWeather = $service->getRecommendations(null, '33.74.10.1001', 'indoor_ac');
        $this->assertSame('actual', $resWeather['weather_source_type']);
        $this->assertSame('rainy', $resWeather['weather_tag']);
        $reasonsJoined = strtolower(implode(' ', $resWeather['recommendations'][0]['reasons']));
        $this->assertStringNotContainsString('breathable', $reasonsJoined);
        $this->assertStringNotContainsString('hypoallergenic', $reasonsJoined);

        // M20: Identical input produces identical output
        $resRepeat = $service->getRecommendations($userFit, '33.74.10.1001', 'campus_work');
        $resRepeat2 = $service->getRecommendations($userFit, '33.74.10.1001', 'campus_work');
        $this->assertSame($resRepeat, $resRepeat2);

        // M21: Limited pool (add ineligible product, verify no unsafe fallback)
        $this->makeProduct(['product_id' => 'prod_D_quarantined', 'category' => 'one_piece', 'material_eligibility' => 'quarantined_unresolved']);
        $resStrict = $service->getRecommendations(null, null, 'campus_work', ['max_price' => 40.0, 'strict_price_filter' => true]);
        $this->assertSame(['prod_B_cotton_blue_35_loose'], $ids($resStrict));
    }

    /** M22–M24: Explanation traceability, no unverified physical claims, and valid_unverified honesty */
    public function test_m22_to_m24_explanation_traceability_and_honesty(): void
    {
        $this->makeProduct([
            'product_id' => 'm22_dress',
            'category' => 'one_piece',
            'material_eligibility' => 'valid_unverified',
            'formal_verification_status' => 'not_ratified',
            'fit_type' => null,
        ], [[
            'section_id' => 'sec_01_main',
            'section_name' => 'main',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'likely_direct',
            'components' => [[
                'canonical_material' => 'cotton',
                'base_fiber' => 'cotton',
                'percentage' => 100.0,
                'source_text' => '100% Cotton',
            ]],
        ]]);

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'preferred_materials' => ['cotton'],
        ]);

        $res = app(V2RecommendationService::class)->getRecommendations($user, null, 'casual_outdoor');
        $rec = $res['recommendations'][0];

        // M22: Evidence trace fields
        $ev = $rec['evidence'][0];
        $this->assertSame('m22_dress', $ev['product_id']);
        $this->assertSame('sec_01_main', $ev['section_id']);
        $this->assertSame('primary_shell', $ev['section_role']);
        $this->assertSame('likely_direct', $ev['contact_likelihood']);
        $this->assertSame('cotton', $ev['canonical_material']);
        $this->assertSame('cotton', $ev['base_fiber']);
        $this->assertSame(100.0, $ev['percentage']);
        $this->assertSame('100% Cotton', $ev['source_text']);

        // M23: No fabricated physical/medical claims or fake % match
        $allText = strtolower(json_encode($rec));
        $this->assertStringNotContainsString('hypoallergenic', $allText);
        $this->assertStringNotContainsString('breathable', $allText);
        $this->assertStringNotContainsString('95%', $allText);
        $this->assertArrayNotHasKey('internal_score', $rec);

        // M24: valid_unverified is never labeled formally verified
        $this->assertSame('valid_unverified', $rec['verification_notice']['status']);
        $this->assertSame('not_ratified', $rec['verification_notice']['formal_verification']);
        $this->assertStringContainsString('belum diverifikasi secara formal', strtolower($rec['verification_notice']['message']));
    }

    /** Stage 13.4B.1: Contact safety hardening (all 10 cases) & 3 material modifiers in evidence[] */
    public function test_stage13_4b_1_contact_safety_hardening_and_modifier_evidence(): void
    {
        $matcher = app(V2MaterialMatcher::class);

        // 1–7: likely_direct, possible_direct, unknown, null (in-memory), '', invalid enum -> ALL hard excluded for avoided material
        foreach ([
            'likely_direct' => 'likely_direct',
            'possible_direct' => 'possible_direct',
            'unknown' => 'unknown',
            'empty_str' => '',
            'invalid_enum' => 'semi_direct_invalid',
            'uppercase_likely' => 'LIKELY_DIRECT',
            'whitespace_possible' => ' Possible_Direct ',
        ] as $label => $contactVal) {
            $prod = $this->makeProduct(["product_id" => "cs_{$label}"], [[
                'section_id' => 'sec_01',
                'section_name' => 'main',
                'section_role' => 'primary_shell',
                'contact_likelihood' => $contactVal,
                'components' => [['canonical_material' => 'wool', 'base_fiber' => 'wool', 'percentage' => 100.0]],
            ]]);
            $res = $matcher->evaluate($prod, [], ['wool'], false);
            $this->assertTrue($res['hard_excluded'], "Expected {$label} ({$contactVal}) to be hard excluded");
            $this->assertEquals(0.0, $res['unlikely_avoided_penalty'], "Invalid/direct contact {$label} must NOT receive unlikely_direct soft penalty");
        }

        // Null contact_likelihood on unsaved/in-memory section -> fail-closed hard exclude
        $nullContactProd = $this->makeProduct(['product_id' => 'cs_null'], [[
            'section_id' => 'sec_01',
            'section_name' => 'main',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'unknown',
            'components' => [['canonical_material' => 'cotton', 'base_fiber' => 'cotton', 'percentage' => 100.0]],
        ]]);
        $nullSec = $nullContactProd->sections[0];
        $nullSec->contact_likelihood = null;
        $resNull = $matcher->evaluate($nullContactProd, [], ['cotton'], false);
        $this->assertTrue($resNull['hard_excluded']);
        $this->assertEquals(0.0, $resNull['unlikely_avoided_penalty']);

        // 4 & 8: unlikely_direct (including case-insensitive) -> soft penalty only when strict=false
        foreach (['unlikely_direct', 'UNLIKELY_DIRECT'] as $idx => $uVal) {
            $uProd = $this->makeProduct(["product_id" => "cs_u_{$idx}"], [[
                'section_id' => 'sec_01',
                'section_name' => 'padding',
                'section_role' => 'insulation',
                'contact_likelihood' => $uVal,
                'components' => [['canonical_material' => 'wool', 'base_fiber' => 'wool', 'percentage' => 100.0]],
            ]]);
            $uRes = $matcher->evaluate($uProd, [], ['wool'], false);
            $this->assertFalse($uRes['hard_excluded']);
            $this->assertEquals(-10.0, $uRes['unlikely_avoided_penalty']);
        }

        // 9: Multi-section avoided material (safe shell + invalid-contact trim with avoided material -> hard exclude)
        $multiAvoid = $this->makeProduct(['product_id' => 'cs_multi_avoid'], [
            [
                'section_id' => 'sec_01_main',
                'section_name' => 'main',
                'section_role' => 'primary_shell',
                'contact_likelihood' => 'likely_direct',
                'components' => [['canonical_material' => 'cotton', 'base_fiber' => 'cotton', 'percentage' => 100.0]],
            ],
            [
                'section_id' => 'sec_02_trim',
                'section_name' => 'trim',
                'section_role' => 'trim_or_detail',
                'contact_likelihood' => 'bogus_value',
                'components' => [['canonical_material' => 'wool', 'base_fiber' => 'wool', 'percentage' => 100.0]],
            ],
        ]);
        $this->assertTrue($matcher->evaluate($multiAvoid, ['cotton'], ['wool'], false)['hard_excluded']);

        // 10 & C/D: Product without avoided material + all 3 modifiers preserved cleanly in evidence[]
        $modProd = $this->makeProduct(['product_id' => 'cs_modifiers_ok', 'category' => 'one_piece'], [
            [
                'section_id' => 'sec_01_shell',
                'section_name' => 'main',
                'section_role' => 'primary_shell',
                'contact_likelihood' => 'likely_direct',
                'components' => [
                    [
                        'canonical_material' => 'waxed cotton',
                        'base_fiber' => 'cotton',
                        'sourcing_modifier' => null,
                        'treatment_modifier' => 'waxed',
                        'fiber_variant_modifier' => null,
                        'percentage' => 70.0,
                        'decomposition_status' => 'decomposed',
                        'source_text' => '70% Waxed Cotton',
                    ],
                    [
                        'canonical_material' => 'recycled nylon',
                        'base_fiber' => 'nylon',
                        'sourcing_modifier' => 'recycled',
                        'treatment_modifier' => null,
                        'fiber_variant_modifier' => null,
                        'percentage' => 30.0,
                        'decomposition_status' => 'decomposed',
                        'source_text' => '30% Recycled Nylon',
                    ],
                ],
            ],
            [
                'section_id' => 'sec_02_collar',
                'section_name' => 'collar',
                'section_role' => 'trim_or_detail',
                'contact_likelihood' => 'possible_direct',
                'components' => [[
                    'canonical_material' => 'merino wool',
                    'base_fiber' => 'wool',
                    'sourcing_modifier' => null,
                    'treatment_modifier' => null,
                    'fiber_variant_modifier' => 'merino',
                    'percentage' => 100.0,
                    'decomposition_status' => 'decomposed',
                    'source_text' => '100% Merino Wool',
                ]],
            ],
        ]);

        // Both browse mode and personalized mode include the product & expose all 3 modifiers in evidence[]
        $svc = app(V2RecommendationService::class);
        $browse = $svc->getRecommendations(null, null, 'casual_outdoor');
        $this->assertSame('success', $browse['status']);
        $browseIds = array_map(fn ($r) => $r['products'][0]['product_id'], $browse['recommendations']);
        $this->assertContains('cs_modifiers_ok', $browseIds);

        $modRecBrowse = collect($browse['recommendations'])
            ->first(fn ($r) => $r['products'][0]['product_id'] === 'cs_modifiers_ok');
        $evByCanon = collect($modRecBrowse['evidence'])->keyBy('canonical_material');

        $this->assertSame('cotton', $evByCanon['waxed cotton']['base_fiber']);
        $this->assertSame('waxed', $evByCanon['waxed cotton']['treatment_modifier']);
        $this->assertNull($evByCanon['waxed cotton']['sourcing_modifier']);
        $this->assertNull($evByCanon['waxed cotton']['fiber_variant_modifier']);

        $this->assertSame('nylon', $evByCanon['recycled nylon']['base_fiber']);
        $this->assertSame('recycled', $evByCanon['recycled nylon']['sourcing_modifier']);
        $this->assertNull($evByCanon['recycled nylon']['treatment_modifier']);

        $this->assertSame('wool', $evByCanon['merino wool']['base_fiber']);
        $this->assertSame('merino', $evByCanon['merino wool']['fiber_variant_modifier']);
        $this->assertNull($evByCanon['merino wool']['sourcing_modifier']);
    }
}
