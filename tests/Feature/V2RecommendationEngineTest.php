<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\Region;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Models\WeatherSnapshot;
use App\Services\Recommendation\V2\V2EligibilityGate;
use App\Services\Recommendation\V2\V2MaterialMatcher;
use App\Services\Recommendation\V2\V2RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class V2RecommendationEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function createV2Product(array $overrides = [], array $sections = []): V2Product
    {
        $pid = $overrides['product_id'] ?? ('test_' . uniqid());
        $product = V2Product::create(array_merge([
            'product_id' => $pid,
            'source_dataset' => 'asos',
            'source_url' => "https://example.com/{$pid}",
            'product_name' => "Product {$pid}",
            'category' => 'top',
            'subcategory' => 't-shirt',
            'brand' => 'TestBrand',
            'price_amount' => 30.0,
            'price_currency' => null,
            'color_families' => ['black'],
            'fit_type' => null,
            'pattern' => null,
            'style_tags' => [],
            'seasons' => [],
            'image_urls' => ['https://example.com/img.jpg'],
            'care_notes' => 'Machine wash',
            'material_eligibility' => 'valid_unverified',
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
            'verified_at' => null,
            'eligibility_reasons' => [],
            'provenance_summary' => [],
        ], $overrides));

        if (empty($sections)) {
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
            $components = $sec['components'] ?? [];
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

            foreach ($components as $comp) {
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

    public function test_eligibility_gate_enforces_fail_closed_and_supports_verified_eligible(): void
    {
        $gate = app(V2EligibilityGate::class);

        $verified = $this->createV2Product([
            'product_id' => 'p_verified',
            'material_eligibility' => 'verified_eligible',
            'formal_verification_status' => 'ratified',
            'verified_at' => now(),
        ]);
        $unratifiedClaim = $this->createV2Product([
            'product_id' => 'p_fake_verified',
            'material_eligibility' => 'verified_eligible',
            'formal_verification_status' => 'not_ratified',
        ]);
        $validUnverified = $this->createV2Product([
            'product_id' => 'p_valid_unverified',
            'material_eligibility' => 'valid_unverified',
        ]);

        $this->assertTrue($gate->isEligible($verified));
        $this->assertTrue($gate->evaluate($verified)['is_verified']);
        $this->assertFalse($gate->isEligible($unratifiedClaim));
        $this->assertTrue($gate->isEligible($validUnverified));
        $this->assertFalse($gate->evaluate($validUnverified)['is_verified']);

        foreach ([
            'quarantined_unresolved',
            'insufficient_material_data',
            'requires_schema_support',
            'source_error_blocked',
            'unexpected_status',
            '',
        ] as $badStatus) {
            $bad = $this->createV2Product(['material_eligibility' => $badStatus]);
            $this->assertFalse($gate->isEligible($bad), "Expected {$badStatus} to be rejected");
        }
    }

    public function test_contact_awareness_matrix_for_avoided_materials(): void
    {
        $matcher = app(V2MaterialMatcher::class);

        // unknown contact_likelihood must fail-closed (hard exclude), NOT treated as unlikely_direct
        $unknownProd = $this->createV2Product(['product_id' => 'p_unknown_contact'], [[
            'section_id' => 'sec_01_unknown',
            'section_name' => 'custom_panel',
            'section_role' => 'unknown',
            'contact_likelihood' => 'unknown',
            'components' => [[
                'canonical_material' => 'wool',
                'base_fiber' => 'wool',
                'percentage' => 100.0,
            ]],
        ]]);
        $resUnknown = $matcher->evaluate($unknownProd, [], ['wool'], false);
        $this->assertTrue($resUnknown['hard_excluded']);

        // unlikely_direct with strict=false -> soft warning + penalty, not hard excluded
        $unlikelyProd = $this->createV2Product(['product_id' => 'p_unlikely_contact'], [[
            'section_id' => 'sec_01_shell',
            'section_name' => 'shell',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'unlikely_direct',
            'components' => [[
                'canonical_material' => 'polyester',
                'base_fiber' => 'polyester',
                'percentage' => 100.0,
            ]],
        ], [
            'section_id' => 'sec_02_lining',
            'section_name' => 'lining',
            'section_role' => 'lining',
            'contact_likelihood' => 'possible_direct',
            'components' => [[
                'canonical_material' => 'cotton',
                'base_fiber' => 'cotton',
                'percentage' => 100.0,
            ]],
        ]]);

        $resSoft = $matcher->evaluate($unlikelyProd, [], ['polyester'], false);
        $this->assertFalse($resSoft['hard_excluded']);
        $this->assertLessThan(0, $resSoft['unlikely_avoided_penalty']);
        $this->assertNotEmpty($resSoft['warnings']);

        // strict_exclude_all_layers=true -> hard excluded even on unlikely_direct
        $resStrict = $matcher->evaluate($unlikelyProd, [], ['polyester'], true);
        $this->assertTrue($resStrict['hard_excluded']);
    }

    public function test_browse_and_personalized_modes_and_candidate_limit_m_after_hard_exclusions(): void
    {
        config(['recommendation.candidate_limit_per_category' => 2]);

        // Create 3 quarantined tops (must be excluded BEFORE top-M selection)
        for ($i = 1; $i <= 3; $i++) {
            $this->createV2Product([
                'product_id' => "q_top_{$i}",
                'category' => 'top',
                'material_eligibility' => 'quarantined_unresolved',
            ]);
        }

        // Create 3 eligible tops and 2 eligible bottoms
        foreach (['top_a', 'top_b', 'top_c'] as $pid) {
            $this->createV2Product(['product_id' => $pid, 'category' => 'top']);
        }
        foreach (['bot_a', 'bot_b'] as $pid) {
            $this->createV2Product(['product_id' => $pid, 'category' => 'bottom']);
        }

        $service = app(V2RecommendationService::class);
        $userNoProfile = User::factory()->create();

        // Browse mode (no profile, no weather)
        $browseRes = $service->getRecommendations($userNoProfile, null, 'campus_work');
        $this->assertSame('success', $browseRes['status']);
        $this->assertSame('browse', $browseRes['mode']);
        $this->assertSame(2, $browseRes['candidate_limit_m']);
        $this->assertSame('fallback_mild', $browseRes['weather_source_type']);
        $this->assertSame('mild', $browseRes['weather_tag']);
        $this->assertNotEmpty($browseRes['recommendations']);

        // Ensure no quarantined item leaked and internal_score is NOT exposed
        $rec0 = $browseRes['recommendations'][0];
        $this->assertArrayNotHasKey('internal_score', $rec0);
        $this->assertSame('valid_unverified', $rec0['verification_notice']['status']);
        $this->assertNotEmpty($rec0['evidence']);
        foreach ($rec0['products'] as $p) {
            $this->assertStringNotContainsString('q_top_', $p['product_id']);
        }
    }

    public function test_verified_eligible_ranks_above_valid_unverified_and_deterministic_tie_breaker(): void
    {
        $this->createV2Product([
            'product_id' => 'top_02_unverified',
            'category' => 'one_piece',
            'material_eligibility' => 'valid_unverified',
        ]);
        $this->createV2Product([
            'product_id' => 'top_01_unverified',
            'category' => 'one_piece',
            'material_eligibility' => 'valid_unverified',
        ]);
        $this->createV2Product([
            'product_id' => 'top_03_verified',
            'category' => 'one_piece',
            'material_eligibility' => 'verified_eligible',
            'formal_verification_status' => 'ratified',
            'verified_at' => now(),
        ]);

        $service = app(V2RecommendationService::class);
        $res1 = $service->getRecommendations(null, null, 'formal');
        $res2 = $service->getRecommendations(null, null, 'formal');

        $this->assertSame($res1['recommendations'], $res2['recommendations']);
        $this->assertSame('top_03_verified', $res1['recommendations'][0]['products'][0]['product_id']);
        $this->assertSame('verified_eligible', $res1['recommendations'][0]['verification_notice']['status']);
        // Deterministic tie-breaker: top_01_unverified before top_02_unverified
        $this->assertSame('top_01_unverified', $res1['recommendations'][1]['products'][0]['product_id']);
        $this->assertSame('top_02_unverified', $res1['recommendations'][2]['products'][0]['product_id']);
    }

    public function test_soft_price_vs_hard_price_filter_and_weather_actual_vs_fallback(): void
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
            'temperature' => 31.5,
            'humidity' => 80,
            'weather_desc' => 'Cerah',
            'wind_speed' => 8.0,
            'analysis_date' => now(),
            'forecast_time' => now(),
            'fetched_at' => now(),
            'raw_payload' => ['ok' => true],
        ]);

        $this->createV2Product(['product_id' => 'cheap_op', 'category' => 'one_piece', 'price_amount' => 25.0]);
        $this->createV2Product(['product_id' => 'expensive_op', 'category' => 'one_piece', 'price_amount' => 100.0]);
        $this->createV2Product(['product_id' => 'null_price_op', 'category' => 'one_piece', 'price_amount' => null]);

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'max_price' => 40.0,
            'strict_price_filter' => false,
        ]);

        $service = app(V2RecommendationService::class);

        // Soft price mode: all 3 remain eligible, cheap_op ranks #1, actual weather detected
        $softRes = $service->getRecommendations($user, '33.74.10.1001', 'casual_outdoor');
        $this->assertSame('personalized', $softRes['mode']);
        $this->assertSame('actual', $softRes['weather_source_type']);
        $this->assertSame('hot_humid', $softRes['weather_tag']);
        $this->assertSame('cheap_op', $softRes['recommendations'][0]['products'][0]['product_id']);
        $this->assertCount(3, $softRes['recommendations']);

        // Hard price filter mode: only cheap_op survives
        $strictRes = $service->getRecommendations($user, '33.74.10.1001', 'casual_outdoor', ['strict_price_filter' => true]);
        $this->assertCount(1, $strictRes['recommendations']);
        $this->assertSame('cheap_op', $strictRes['recommendations'][0]['products'][0]['product_id']);

        // Unsupported category hijab -> empty with honest notice
        $hijabRes = $service->getRecommendations($user, null, 'casual_outdoor', ['category' => 'hijab']);
        $this->assertSame('empty', $hijabRes['status']);
    }

    public function test_http_v2_recommendation_and_comfort_profile_endpoints(): void
    {
        $this->createV2Product(['product_id' => 'http_top', 'category' => 'top']);
        $this->createV2Product(['product_id' => 'http_bot', 'category' => 'bottom']);

        $user = User::factory()->create();
        $this->actingAs($user)
            ->put('/profile/comfort', [
                'trigger_preferences' => ['heat_sensitive'],
                'fit_preferences' => ['loose'],
                'preferred_materials' => ['Cotton'],
                'avoided_materials' => ['Wool'],
                'max_price' => 50,
                'strict_price_filter' => true,
            ])
            ->assertRedirect();

        $profile = $user->fresh()->comfortProfile;
        $this->assertSame(['cotton'], $profile->preferred_materials);
        $this->assertSame(['wool'], $profile->avoided_materials);
        $this->assertTrue($profile->strict_price_filter);

        Http::fake(['*' => Http::response([], 500)]);

        $resp = $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', [
                'activity' => 'campus_work',
            ]);

        $resp->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('mode', 'personalized')
            ->assertJsonPath('weather_source_type', 'fallback_mild');
    }

    public function test_import_v2_catalog_command_imports_real_sample_idempotently(): void
    {
        $datasetPath = storage_path('app/datasets/unified/processed/result_unified_data_v2.json');
        if (! is_file($datasetPath)) {
            $this->markTestSkipped('V2 dataset not present.');
        }

        $this->artisan('catalog:import-v2', ['--limit' => 20])
            ->assertExitCode(0);

        $this->assertSame(20, V2Product::count());
        $this->assertGreaterThanOrEqual(20, V2MaterialSection::count());
        $this->assertGreaterThanOrEqual(20, V2MaterialComponent::count());

        // Re-run idempotently without duplicating rows
        $this->artisan('catalog:import-v2', ['--limit' => 20])
            ->assertExitCode(0);
        $this->assertSame(20, V2Product::count());
    }

    public function test_optimization_candidates_after_position_15_are_selected_when_earlier_are_eliminated(): void
    {
        $service = app(V2RecommendationService::class);
        $user = User::factory()->create();

        // Create 25 top products in sequential ID order
        // Products 1..15 contain avoided material 'wool'
        for ($i = 1; $i <= 15; $i++) {
            $this->createV2Product([
                'product_id' => sprintf('wool_top_%02d', $i),
                'category' => 'top',
                'product_name' => "Wool Top {$i}",
            ], [
                [
                    'section_id' => 'sec_main',
                    'section_name' => 'main',
                    'section_role' => 'primary_shell',
                    'contact_likelihood' => 'likely_direct',
                    'components' => [[
                        'canonical_material' => 'wool',
                        'base_fiber' => 'wool',
                        'percentage' => 100.0,
                    ]],
                ],
            ]);
        }

        // Products 16..25 contain safe material 'cotton'
        for ($i = 16; $i <= 25; $i++) {
            $this->createV2Product([
                'product_id' => sprintf('cotton_top_%02d', $i),
                'category' => 'top',
                'product_name' => "Cotton Top {$i}",
            ], [
                [
                    'section_id' => 'sec_main',
                    'section_name' => 'main',
                    'section_role' => 'primary_shell',
                    'contact_likelihood' => 'likely_direct',
                    'components' => [[
                        'canonical_material' => 'cotton',
                        'base_fiber' => 'cotton',
                        'percentage' => 100.0,
                    ]],
                ],
            ]);
        }

        // Request with avoided_materials = ['wool'], category = 'top'
        // Candidate limit M = 15
        $res = $service->getRecommendations($user, null, 'casual_outdoor', [
            'category' => 'top',
            'avoided_materials' => ['wool'],
        ]);

        $this->assertSame('success', $res['status']);
        $this->assertNotEmpty($res['recommendations']);

        // All returned products must come from cotton_top_16..25 (after position 15)
        foreach ($res['recommendations'] as $rec) {
            foreach ($rec['products'] as $prod) {
                $this->assertStringStartsWith('cotton_top_', $prod['product_id']);
                $this->assertStringNotContainsString('wool', $prod['product_id']);
            }
        }
    }

    public function test_optimization_candidates_after_position_15_with_higher_scores_evict_earlier_candidates(): void
    {
        $service = app(V2RecommendationService::class);
        $user = User::factory()->create();

        // Products 1..15: basic cotton, no color match, price 100
        for ($i = 1; $i <= 15; $i++) {
            $this->createV2Product([
                'product_id' => sprintf('basic_top_%02d', $i),
                'category' => 'top',
                'color_families' => ['blue'],
                'price_amount' => 100.0,
            ]);
        }

        // Products 16..20: preferred color 'green' + preferred material 'linen' (higher scores)
        for ($i = 16; $i <= 20; $i++) {
            $this->createV2Product([
                'product_id' => sprintf('premium_top_%02d', $i),
                'category' => 'top',
                'color_families' => ['green'],
                'price_amount' => 50.0,
            ], [
                [
                    'section_id' => 'sec_main',
                    'section_name' => 'main',
                    'section_role' => 'primary_shell',
                    'contact_likelihood' => 'likely_direct',
                    'components' => [[
                        'canonical_material' => 'linen',
                        'base_fiber' => 'linen',
                        'percentage' => 100.0,
                    ]],
                ],
            ]);
        }

        $res = $service->getRecommendations($user, null, 'casual_outdoor', [
            'category' => 'top',
            'preferred_materials' => ['linen'],
            'preferred_colors' => ['green'],
        ]);

        $this->assertSame('success', $res['status']);
        $topRec = $res['recommendations'][0];
        $this->assertStringStartsWith('premium_top_', $topRec['products'][0]['product_id']);
    }

    public function test_optimization_produces_identical_results_across_different_chunk_sizes(): void
    {
        $service = app(V2RecommendationService::class);
        $user = User::factory()->create();

        // Create diverse pool of tops, bottoms, and outers
        for ($i = 1; $i <= 8; $i++) {
            $this->createV2Product(['product_id' => sprintf('chunk_top_%02d', $i), 'category' => 'top', 'price_amount' => $i * 10]);
            $this->createV2Product(['product_id' => sprintf('chunk_bot_%02d', $i), 'category' => 'bottom', 'price_amount' => $i * 10]);
            $this->createV2Product(['product_id' => sprintf('chunk_out_%02d', $i), 'category' => 'outer', 'price_amount' => $i * 10]);
        }

        // Run with chunk size = 3
        config(['recommendation.processing_chunk_size' => 3]);
        $resChunk3 = $service->getRecommendations($user, null, 'indoor_ac');

        // Run with chunk size = 100
        config(['recommendation.processing_chunk_size' => 100]);
        $resChunk100 = $service->getRecommendations($user, null, 'indoor_ac');

        $this->assertSame('success', $resChunk3['status']);
        $this->assertSame('success', $resChunk100['status']);
        $this->assertSame(
            json_encode($resChunk3['recommendations']),
            json_encode($resChunk100['recommendations'])
        );
    }
}
