<?php

namespace Tests\Feature;

use App\Models\Feedback;
use App\Models\Outfit;
use App\Models\Region;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Models\WeatherSnapshot;
use App\Services\Recommendation\V2\V2RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Stage 13.4C — Context, Outfit & Feedback Evaluation (C01–C23).
 * Uses explicit simulation fixtures only; does not alter production code or datasets.
 */
class V2ContextOutfitFeedbackEvaluationTest extends TestCase
{
    use RefreshDatabase;

    protected function makeV2Item(string $pid, string $category, string $elig = 'valid_unverified'): V2Product
    {
        $product = V2Product::create([
            'product_id' => $pid,
            'source_dataset' => 'asos',
            'source_url' => "https://example.test/{$pid}",
            'product_name' => "Sim {$pid}",
            'category' => $category,
            'subcategory' => $category,
            'brand' => 'SimBrand',
            'price_amount' => 40.0,
            'color_families' => ['black'],
            'image_urls' => ['https://example.test/img.jpg'],
            'material_eligibility' => $elig,
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
        ]);

        $sec = V2MaterialSection::create([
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
        ]);

        V2MaterialComponent::create([
            'v2_material_section_id' => $sec->id,
            'canonical_material' => 'cotton',
            'material_class' => 'fiber',
            'percentage' => 100.0,
            'base_fiber' => 'cotton',
            'taxonomy_status' => 'canonical',
            'decomposition_status' => 'exact_base',
            'source_text' => '100% Cotton',
            'provenance' => [],
        ]);

        return $product;
    }

    /** C01–C07: Context matching (activities + BMKG actual vs fallback_mild vs invalid/null) */
    public function test_c01_to_c07_activity_and_weather_context_evaluation(): void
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
            'temperature' => 22.0,
            'humidity' => 82,
            'weather_desc' => 'Hujan Ringan',
            'wind_speed' => 14.0,
            'analysis_date' => now(),
            'forecast_time' => now(),
            'fetched_at' => now(),
            'raw_payload' => ['ok' => true],
        ]);

        $this->makeV2Item('c_top', 'top');
        $this->makeV2Item('c_bot', 'bottom');
        $this->makeV2Item('c_out', 'outer');

        $svc = app(V2RecommendationService::class);

        // C01 & C03: Supported activities work without suitable_activities column; indoor_ac prioritizes outer
        foreach (['campus_work', 'casual_outdoor', 'indoor_ac', 'light_exercise', 'formal'] as $act) {
            $res = $svc->getRecommendations(null, null, $act);
            $this->assertSame('success', $res['status'], $act);
            $this->assertSame($act, $res['activity']);
        }
        $indoorAc = $svc->getRecommendations(null, null, 'indoor_ac');
        $this->assertSame('top_bottom_outer', $indoorAc['recommendations'][0]['outfit_type']);

        // C02: Unknown activity via HTTP -> 422; via Service -> safe fallback without crash
        $user = User::factory()->create();
        $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', ['activity' => 'skydiving_unknown'])
            ->assertStatus(422);
        $svcUnknown = $svc->getRecommendations(null, null, 'skydiving_unknown');
        $this->assertSame('success', $svcUnknown['status']);

        // C04 & C07: Actual weather data -> weather_source_type='actual', no fabricated material claims
        $actual = $svc->getRecommendations(null, '33.74.10.1001', 'casual_outdoor');
        $this->assertSame('actual', $actual['weather_source_type']);
        $this->assertSame('rainy', $actual['weather_tag']);
        $this->assertSame('top_bottom_outer', $actual['recommendations'][0]['outfit_type']);
        $joinedText = strtolower(json_encode($actual['recommendations'][0]));
        $this->assertStringNotContainsString('breathable', $joinedText);
        $this->assertStringNotContainsString('insulating', $joinedText);

        // C05 & C06: Fallback mild when region_code is null or BMKG unreachable / invalid region via HTTP -> 422
        $fallbackNull = $svc->getRecommendations(null, null, 'casual_outdoor');
        $this->assertSame('fallback_mild', $fallbackNull['weather_source_type']);
        $this->assertSame('mild', $fallbackNull['weather_tag']);
        $this->assertNotEmpty($fallbackNull['recommendations'][0]['missing_data_notices']);

        $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', ['region_code' => '99.99.99.9999'])
            ->assertStatus(422);

        Region::create([
            'adm4_code' => '31.71.01.1001',
            'province_name' => 'DKI Jakarta',
            'city_name' => 'Jakarta Pusat',
            'district_name' => 'Gambir',
            'village_name' => 'Gambir',
        ]);
        $this->mock(\App\Services\Weather\BmkgWeatherService::class, function ($mock) {
            $mock->shouldReceive('getWeatherWithMeta')
                ->with('31.71.01.1001')
                ->andReturn([
                    'snapshot' => null,
                    'region_code' => '31.71.01.1001',
                    'temperature' => null,
                    'humidity' => null,
                    'weather_desc' => null,
                    'wind_speed' => null,
                    'analysis_date' => null,
                    'forecast_time' => null,
                    'fetched_at' => null,
                    'is_stale' => true,
                    'source_status' => 'unavailable',
                    'attribution' => \App\Services\Weather\BmkgWeatherService::ATTRIBUTION,
                    'weather_tag' => 'mild',
                ]);
        });
        $svcMocked = app(V2RecommendationService::class);
        $fallbackApiFail = $svcMocked->getRecommendations(null, '31.71.01.1001', 'casual_outdoor');
        $this->assertSame('fallback_mild', $fallbackApiFail['weather_source_type']);
        $this->assertSame('mild', $fallbackApiFail['weather_tag']);
    }

    /** C08–C17: Outfit assembly, outer/outerwear, uniqueness, missing pools, and eligibility */
    public function test_c08_to_c17_outfit_assembly_and_guardrails(): void
    {
        $this->makeV2Item('o_top', 'top');
        $this->makeV2Item('o_bot', 'bottom');
        $this->makeV2Item('o_out', 'outer');
        $this->makeV2Item('o_one', 'one_piece');
        $this->makeV2Item('o_bad_top', 'top', 'quarantined_unresolved');
        $this->makeV2Item('o_bad_out', 'outer', 'source_error_blocked');

        $svc = app(V2RecommendationService::class);

        // C08 & C10: Mild casual_outdoor -> top_bottom and one_piece without mandatory outer
        $mild = $svc->getRecommendations(null, null, 'casual_outdoor');
        $typesMild = array_column($mild['recommendations'], 'outfit_type');
        $this->assertContains('top_bottom', $typesMild);
        $this->assertContains('one_piece', $typesMild);

        // C09 & C11: indoor_ac -> top_bottom_outer and one_piece_outer
        $ac = $svc->getRecommendations(null, null, 'indoor_ac');
        $typesAc = array_column($ac['recommendations'], 'outfit_type');
        $this->assertContains('top_bottom_outer', $typesAc);
        $this->assertContains('one_piece_outer', $typesAc);

        // C13 & C17: Unique product_id per outfit and no ineligible products in any outfit
        foreach ($ac['recommendations'] as $rec) {
            $pids = array_column($rec['products'], 'product_id');
            $this->assertCount(count(array_unique($pids)), $pids);
            $this->assertNotContains('o_bad_top', $pids);
            $this->assertNotContains('o_bad_out', $pids);
        }

        // C12: Both 'outer' and legacy alias 'outerwear' normalize to 'outer' cleanly
        $outerDirect = $svc->getRecommendations(null, null, 'casual_outdoor', ['category' => 'outer']);
        $this->assertSame('success', $outerDirect['status']);
        $outerwearNormalized = $svc->getRecommendations(null, null, 'casual_outdoor', ['category' => 'outerwear']);
        $this->assertSame('success', $outerwearNormalized['status']);
        $this->assertSame('outer', $outerwearNormalized['recommendations'][0]['products'][0]['category']);

        // C14: hijab & shoes are never required and return honest empty when requested
        $this->assertSame('empty', $svc->getRecommendations(null, null, 'casual_outdoor', ['category' => 'hijab'])['status']);
        $this->assertSame('empty', $svc->getRecommendations(null, null, 'casual_outdoor', ['category' => 'shoes'])['status']);

        // C15: Missing bottom category -> top_bottom skipped, one_piece still succeeds
        V2Product::where('product_id', 'o_bot')->delete();
        $noBottom = $svc->getRecommendations(null, null, 'casual_outdoor');
        $this->assertSame('success', $noBottom['status']);
        $this->assertSame(['one_piece'], array_unique(array_column($noBottom['recommendations'], 'outfit_type')));

        // C16: Limited pool with only quarantined items left -> empty, no unsafe fallback
        V2Product::where('product_id', 'o_one')->delete();
        V2Product::where('product_id', 'o_top')->delete();
        V2Product::where('product_id', 'o_out')->delete();
        $onlyBadLeft = $svc->getRecommendations(null, null, 'casual_outdoor');
        $this->assertSame('empty', $onlyBadLeft['status']);
    }

    /** C18–C23: Feedback persistence, duplicate prevention, isolation, validation, and non-mutation */
    public function test_c18_to_c23_feedback_contract_and_isolation(): void
    {
        $v2Prod = $this->makeV2Item('fb_top', 'top');
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $outfitA = Outfit::create([
            'user_id' => $userA->id,
            'region_code' => null,
            'activity' => 'campus_work',
            'selected_garment_ids' => [1],
            'weather_snapshot_id' => null,
            'recommendation_reasons' => ['Reason'],
            'missing_data' => [],
        ]);

        // C18: Positive feedback stored cleanly
        $this->actingAs($userA)->postJson('/feedback', [
            'outfit_id' => $outfitA->id,
            'comfort_status' => 'comfortable',
            'reason_tags' => [],
        ])->assertOk();
        $this->assertDatabaseHas('feedback', [
            'user_id' => $userA->id,
            'outfit_id' => $outfitA->id,
            'comfort_status' => 'comfortable',
        ]);

        // C20: Duplicate/repeated feedback updates existing record instead of creating duplicates
        $this->actingAs($userA)->postJson('/feedback', [
            'outfit_id' => $outfitA->id,
            'comfort_status' => 'uncomfortable',
            'reason_tags' => ['heat', 'friction'],
        ])->assertOk();
        $this->assertSame(1, Feedback::where('user_id', $userA->id)->where('outfit_id', $outfitA->id)->count());
        $this->assertDatabaseHas('feedback', [
            'user_id' => $userA->id,
            'outfit_id' => $outfitA->id,
            'comfort_status' => 'uncomfortable',
        ]);

        // C21: Another user cannot submit feedback on userA's outfit (403) & does not affect userB's V2 recommendations
        $this->actingAs($userB)->postJson('/feedback', [
            'outfit_id' => $outfitA->id,
            'comfort_status' => 'uncomfortable',
            'reason_tags' => ['heat'],
        ])->assertStatus(403);

        $svc = app(V2RecommendationService::class);
        $recB = $svc->getRecommendations($userB, null, 'campus_work', ['category' => 'top']);
        $this->assertSame('fb_top', $recB['recommendations'][0]['products'][0]['product_id']);

        // C22: Empty or invalid feedback rejected with 422
        $this->actingAs($userA)->postJson('/feedback', [])->assertStatus(422);
        $this->actingAs($userA)->postJson('/feedback', [
            'outfit_id' => $outfitA->id,
            'comfort_status' => 'invalid_status',
            'reason_tags' => ['invalid_tag'],
        ])->assertStatus(422);

        // C23: Feedback does not mutate V2 formal verification, eligibility, or component taxonomy
        $v2Fresh = $v2Prod->fresh('sections.components');
        $this->assertSame('valid_unverified', $v2Fresh->material_eligibility);
        $this->assertSame('not_ratified', $v2Fresh->formal_verification_status);
        $this->assertSame('cotton', $v2Fresh->sections[0]->components[0]->base_fiber);
    }
}
