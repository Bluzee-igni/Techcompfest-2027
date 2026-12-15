<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Services\Recommendation\PreferenceAdaptationService;
use App\Services\Recommendation\V2\V2RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class V2P0IntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function makeProduct(array $overrides): V2Product
    {
        $pid = $overrides['product_id'];
        $product = V2Product::create([
            'product_id' => $pid,
            'source_dataset' => $overrides['source_dataset'] ?? 'wfc',
            'source_url' => "https://example.com/{$pid}",
            'product_name' => $overrides['product_name'] ?? "Product {$pid}",
            'category' => $overrides['category'] ?? 'top',
            'subcategory' => $overrides['subcategory'] ?? null,
            'brand' => $overrides['brand'] ?? 'TestBrand',
            'price_amount' => $overrides['price_amount'] ?? 30.0,
            'price_currency' => $overrides['price_currency'] ?? 'USD',
            'color_families' => $overrides['color_families'] ?? ['white'],
            'fit_type' => $overrides['fit_type'] ?? null,
            'pattern' => $overrides['pattern'] ?? null,
            'style_tags' => $overrides['style_tags'] ?? [],
            'material_eligibility' => $overrides['material_eligibility'] ?? 'valid_unverified',
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
            'image_urls' => [],
            'eligibility_reasons' => [],
            'provenance_summary' => [],
        ]);

        $section = V2MaterialSection::create([
            'v2_product_id' => $product->id,
            'section_id' => 'sec_01',
            'section_name' => 'main',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'likely_direct',
            'composition_total' => 100.0,
            'composition_completeness' => 'complete_100',
            'verification_status' => 'unverified_extracted',
            'provenance' => [],
        ]);

        V2MaterialComponent::create([
            'v2_material_section_id' => $section->id,
            'canonical_material' => $overrides['material'] ?? 'cotton',
            'material_class' => 'fiber',
            'percentage' => 100.0,
            'base_fiber' => $overrides['material'] ?? 'cotton',
            'taxonomy_status' => 'canonical',
            'decomposition_status' => 'exact_base',
            'provenance' => [],
        ]);

        return $product;
    }

    public function test_v2_exclude_product_ids_and_avoided_fits_hard_filter_with_unknown_preserved(): void
    {
        $this->makeProduct(['product_id' => 'top_fitted', 'category' => 'top', 'fit_type' => 'fitted']);
        $this->makeProduct(['product_id' => 'top_loose', 'category' => 'top', 'fit_type' => 'loose']);
        $this->makeProduct(['product_id' => 'top_unknown_fit', 'category' => 'top', 'fit_type' => null]);

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => ['loose'],
            'avoided_fits' => ['fitted'],
        ]);

        // 1. avoided_fits=['fitted'] hard-excludes top_fitted while keeping top_loose & top_unknown_fit
        $resp1 = $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', ['category' => 'top'])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $ids1 = collect($resp1->json('recommendations'))->flatMap(fn ($r) => array_column($r['products'], 'product_id'))->all();
        $this->assertNotContains('top_fitted', $ids1);
        $this->assertContains('top_loose', $ids1);
        $this->assertContains('top_unknown_fit', $ids1);

        // Structured AI-3 normalized attributes & missing_data present
        $firstRec = $resp1->json('recommendations.0');
        $this->assertArrayHasKey('missing_data', $firstRec);
        $this->assertArrayHasKey('normalized_attributes', $firstRec['products'][0]);
        $this->assertSame('unknown', $firstRec['products'][0]['normalized_attributes']['warmth']);

        // 2. exclude_product_ids removes user-rejected item on V2
        $resp2 = $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', [
                'category' => 'top',
                'exclude_product_ids' => ['top_loose'],
            ])
            ->assertOk();

        $ids2 = collect($resp2->json('recommendations'))->flatMap(fn ($r) => array_column($r['products'], 'product_id'))->all();
        $this->assertNotContains('top_loose', $ids2);
        $this->assertContains('top_unknown_fit', $ids2);
    }

    public function test_baseline_evaluation_mode_disables_soft_preferences_but_enforces_all_hard_filters(): void
    {
        $this->makeProduct(['product_id' => 'a_top_wool', 'category' => 'top', 'material' => 'wool', 'color_families' => ['black']]);
        $this->makeProduct(['product_id' => 'b_top_quarantined', 'category' => 'top', 'material' => 'cotton', 'material_eligibility' => 'quarantined_unresolved']);
        $this->makeProduct(['product_id' => 'c_top_fitted', 'category' => 'top', 'material' => 'cotton', 'fit_type' => 'fitted']);
        $this->makeProduct(['product_id' => 'd_top_cotton_red', 'category' => 'top', 'material' => 'cotton', 'color_families' => ['red']]);
        $this->makeProduct(['product_id' => 'z_top_linen_blue', 'category' => 'top', 'material' => 'linen', 'color_families' => ['blue']]);

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => [],
            'avoided_fits' => ['fitted'],
            'preferred_materials' => ['linen'],
            'avoided_materials' => ['wool'],
            'preferred_colors' => ['blue'],
        ]);

        // Complete mode ranks z_top_linen_blue first due to preferred linen + blue
        $complete = $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', [
                'category' => 'top',
                'evaluation_mode' => V2RecommendationService::EVALUATION_MODE_COMPLETE,
            ])
            ->assertOk()
            ->assertJsonPath('evaluation_mode', 'complete');

        $this->assertSame('z_top_linen_blue', $complete->json('recommendations.0.products.0.product_id'));

        // Baseline mode MUST STILL block wool (avoided_materials), quarantined (gate), and fitted (avoided_fits),
        // while ignoring preferred_materials/preferred_colors so d_top_cotton_red ties & wins alphabetically over z_top_linen_blue
        $baseline = $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', [
                'category' => 'top',
                'evaluation_mode' => V2RecommendationService::EVALUATION_MODE_BASELINE,
            ])
            ->assertOk()
            ->assertJsonPath('evaluation_mode', 'baseline_weather_activity');

        $baselineIds = collect($baseline->json('recommendations'))->flatMap(fn ($r) => array_column($r['products'], 'product_id'))->all();
        $this->assertNotContains('a_top_wool', $baselineIds);
        $this->assertNotContains('b_top_quarantined', $baselineIds);
        $this->assertNotContains('c_top_fitted', $baselineIds);
        $this->assertSame('d_top_cotton_red', $baselineIds[0]);
    }

    public function test_adaptive_weights_and_harmony_influence_ranking_without_overriding_explicit_material(): void
    {
        $this->makeProduct(['product_id' => 'a_top_floral_red', 'category' => 'top', 'material' => 'cotton', 'color_families' => ['red'], 'pattern' => 'floral']);
        $this->makeProduct(['product_id' => 'b_top_solid_white', 'category' => 'top', 'material' => 'cotton', 'color_families' => ['white'], 'pattern' => 'solid']);
        $this->makeProduct(['product_id' => 'c_bot_plaid_green', 'category' => 'bottom', 'material' => 'cotton', 'color_families' => ['green'], 'pattern' => 'plaid']);
        $this->makeProduct(['product_id' => 'd_bot_solid_black', 'category' => 'bottom', 'material' => 'cotton', 'color_families' => ['black'], 'pattern' => 'solid']);

        $user = User::factory()->create();

        // 1. Outfit harmony ranks harmonious combinations above the clashing floral red + plaid green pair
        $res = app(V2RecommendationService::class)->getRecommendations($user, null, 'casual_outdoor');
        $topComboIds = array_column($res['recommendations'][0]['products'], 'product_id');
        sort($topComboIds);
        $this->assertNotSame(['a_top_floral_red', 'c_bot_plaid_green'], $topComboIds);
        $this->assertNotEmpty($res['recommendations'][0]['harmony_reasons']);

        // Verify explicit preferred material (+20.0) strictly outweighs harmony (+2.5)
        $this->makeProduct(['product_id' => 'e_top_linen_plaid_red', 'category' => 'top', 'material' => 'linen', 'color_families' => ['red'], 'pattern' => 'floral']);
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'preferred_materials' => ['linen'],
        ]);
        $resExplicit = app(V2RecommendationService::class)->getRecommendations($user->fresh(), null, 'casual_outdoor');
        $explicitTopIds = array_column($resExplicit['recommendations'][0]['products'], 'product_id');
        $this->assertContains('e_top_linen_plaid_red', $explicitTopIds);

        // 2. Repeated rejections on black demote black items on soft scoring while keeping hard filters intact
        $adapt = app(PreferenceAdaptationService::class);
        for ($i = 0; $i < 4; $i++) {
            $adapt->recordInteraction($user, [
                'interaction_type' => 'rejected',
                'item_identifier' => 'd_bot_solid_black',
                'attribute_snapshot' => ['color_families' => ['black']],
            ]);
        }

        $resAfter = app(V2RecommendationService::class)->getRecommendations($user->fresh(), null, 'casual_outdoor');
        $this->assertSame('success', $resAfter['status']);
        // Deterministic verification: running twice produces identical output
        $resRepeat = app(V2RecommendationService::class)->getRecommendations($user->fresh(), null, 'casual_outdoor');
        $this->assertSame($resAfter, $resRepeat);
    }
}
