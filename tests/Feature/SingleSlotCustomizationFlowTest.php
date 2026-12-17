<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\Region;
use App\Models\User;
use App\Models\UserAdaptiveWeight;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SingleSlotCustomizationFlowTest extends TestCase
{
    use RefreshDatabase;

    private function createProduct(
        string $productId,
        string $category,
        string $name,
        string $canonicalMaterial = 'cotton',
        string $subcategory = 'blazer'
    ): V2Product {
        $product = V2Product::create([
            'product_id' => $productId,
            'source_dataset' => 'asos',
            'source_url' => "https://example.com/{$productId}",
            'product_name' => $name,
            'category' => $category,
            'subcategory' => $subcategory,
            'brand' => 'SkinFitTest',
            'price_amount' => 45.0,
            'color_families' => ['black'],
            'material_eligibility' => 'valid_unverified',
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
            'image_urls' => [],
            'eligibility_reasons' => [],
            'provenance_summary' => [],
        ]);

        $section = V2MaterialSection::create([
            'v2_product_id' => $product->id,
            'section_id' => 'sec_01_main',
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
            'canonical_material' => $canonicalMaterial,
            'material_class' => 'fiber',
            'percentage' => 100.0,
            'base_fiber' => $canonicalMaterial,
            'taxonomy_status' => 'canonical',
            'decomposition_status' => 'exact_base',
            'provenance' => [],
        ]);

        return $product;
    }

    public function test_customize_page_renders_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        Region::create([
            'adm4_code' => '33.74.10.1001',
            'province_name' => 'Jawa Tengah',
            'city_name' => 'Kota Semarang',
            'district_name' => 'Tembalang',
            'village_name' => 'Tembalang',
        ]);

        $this->actingAs($user)
            ->get('/planner/v2/customize?activity=campus_work&region_code=33.74.10.1001')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outfits/customize-v2')
                ->where('selectedActivity', 'campus_work')
                ->where('selectedRegionCode', '33.74.10.1001')
            );
    }

    public function test_single_slot_replacement_blacklists_item_updates_adaptive_weights_and_saves_outfit(): void
    {
        config(['skinfit.ai_rank_enabled' => false]);

        $user = User::factory()->create();
        Region::create([
            'adm4_code' => '33.74.10.1001',
            'province_name' => 'Jawa Tengah',
            'city_name' => 'Kota Semarang',
            'district_name' => 'Tembalang',
            'village_name' => 'Tembalang',
        ]);

        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'default_region_code' => '33.74.10.1001',
        ]);

        // Seed >20 products so persistent RecommendationInteraction blacklist activates.
        $top = $this->createProduct('top-1', 'top', 'Tailored Cotton Office Shirt', 'cotton', 'shirt');
        $bottom = $this->createProduct('bottom-1', 'bottom', 'Tailored Office Trouser', 'cotton', 'trouser');

        $outerIds = [];
        for ($i = 1; $i <= 20; $i++) {
            $id = "outer-{$i}";
            $outerIds[] = $id;
            $this->createProduct($id, 'outer', "Office Blazer {$i}", $i === 1 ? 'polyester' : 'cotton', 'blazer');
        }

        // 1. Fetch single-category outer candidates (batch of 8).
        $recResponse = $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', [
                'region_code' => '33.74.10.1001',
                'activity' => 'campus_work',
                'category' => 'outer',
                'exclude_product_ids' => [$top->product_id, $bottom->product_id],
                'limit' => 8,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $recommendations = $recResponse->json('recommendations');
        $this->assertCount(8, $recommendations);
        foreach ($recommendations as $rec) {
            $this->assertSame('outer', $rec['outfit_type']);
            $this->assertCount(1, $rec['products']);
            $this->assertSame('outer', $rec['products'][0]['category']);
        }

        $firstOuterId = $recommendations[0]['products'][0]['product_id'];
        $secondOuterId = $recommendations[1]['products'][0]['product_id'];

        // 2. Record slot replacement interaction (AI-2 + persistent blacklist).
        $this->actingAs($user)
            ->postJson('/recommendations/interactions', [
                'catalog_version' => 'v2',
                'interaction_type' => 'replaced',
                'item_identifier' => $firstOuterId,
                'replacement_item_identifier' => $secondOuterId,
                'outfit_type' => 'top_bottom_outer',
                'context_snapshot' => [
                    'weather_tag' => 'mild',
                    'activity_type' => 'campus_work',
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'recorded')
            ->assertJsonPath('interaction_type', 'replaced');

        $this->assertDatabaseHas('recommendation_interactions', [
            'user_id' => $user->id,
            'interaction_type' => 'replaced',
            'item_identifier' => $firstOuterId,
            'replacement_item_identifier' => $secondOuterId,
        ]);

        $this->assertGreaterThan(
            0,
            UserAdaptiveWeight::where('user_id', $user->id)->count(),
            'Expected UserAdaptiveWeight rows to be updated after replaced interaction.'
        );

        // 3. Subsequent outer query (even without client exclude_product_ids) must never return the replaced outer.
        $afterReplaceResponse = $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', [
                'region_code' => '33.74.10.1001',
                'activity' => 'campus_work',
                'category' => 'outer',
                'limit' => 10,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $returnedIds = array_map(
            static fn (array $r): string => $r['products'][0]['product_id'],
            $afterReplaceResponse->json('recommendations')
        );
        $this->assertNotContains($firstOuterId, $returnedIds);

        // 4. Save the customized outfit with the replacement outer.
        $this->actingAs($user)
            ->postJson('/outfits/v2', [
                'v2_product_ids' => [$top->product_id, $bottom->product_id, $secondOuterId],
                'outfit_type' => 'top_bottom_outer',
                'region_code' => '33.74.10.1001',
                'activity' => 'campus_work',
                'mode' => 'personalized',
                'weather_source_type' => 'fallback_mild',
                'weather_tag' => 'mild',
                'weather_snapshot_id' => null,
                'recommendation_reasons' => ['Disesuaikan per bagian oleh pengguna.'],
                'missing_data' => [],
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'created');
    }
}
