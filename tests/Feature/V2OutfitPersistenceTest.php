<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\Feedback;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\Region;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use Database\Seeders\GarmentSeeder;
use Database\Seeders\MaterialSeeder;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class V2OutfitPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private function createV2Product(
        string $productId,
        string $category = 'top',
        string $eligibility = 'valid_unverified',
        string $formalStatus = 'not_ratified',
        string $canonicalMaterial = 'cotton'
    ): V2Product {
        $product = V2Product::create([
            'product_id' => $productId,
            'source_dataset' => 'asos',
            'source_url' => "https://example.com/{$productId}",
            'product_name' => "Product {$productId}",
            'category' => $category,
            'brand' => 'TestBrand',
            'price_amount' => 35.0,
            'color_families' => ['black'],
            'material_eligibility' => $eligibility,
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => $formalStatus,
            'image_urls' => [],
            'eligibility_reasons' => [],
            'provenance_summary' => [],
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
            'provenance' => [],
        ]);

        V2MaterialComponent::create([
            'v2_material_section_id' => $sec->id,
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

    /**
     * @param  array<string, mixed>  $engineResponse
     * @param  array<string, mixed>  $recommendation
     * @return array<string, mixed>
     */
    private function mapRecommendationToSavePayload(array $engineResponse, array $recommendation): array
    {
        return [
            'v2_product_ids' => array_values(array_map(
                static fn (array $p): string => (string) $p['product_id'],
                $recommendation['products']
            )),
            'region_code' => $engineResponse['region_code'] ?? null,
            'activity' => $engineResponse['activity'],
            'outfit_type' => $recommendation['outfit_type'],
            'mode' => $engineResponse['mode'],
            'weather_source_type' => $engineResponse['weather_source_type'],
            'weather_tag' => $engineResponse['weather_tag'] ?? null,
            'recommendation_reasons' => $recommendation['reasons'],
            'missing_data' => $recommendation['missing_data_notices'] ?? [],
        ];
    }

    public function test_save_v2_outfit_with_and_without_region(): void
    {
        $this->seed([RegionSeeder::class]);
        $this->createV2Product('v2_top_1', 'top');
        $this->createV2Product('v2_bot_1', 'bottom');
        $this->createV2Product('v2_op_1', 'one_piece');

        $user = User::factory()->create();

        // 1. With region
        $respWithRegion = $this->actingAs($user)->postJson('/outfits/v2', [
            'v2_product_ids' => ['v2_top_1', 'v2_bot_1'],
            'region_code' => '33.74.10.1001',
            'activity' => 'campus_work',
            'outfit_type' => 'top_bottom',
            'mode' => 'personalized',
            'weather_source_type' => 'actual',
            'weather_tag' => 'hot_humid',
            'recommendation_reasons' => ['100% Cotton pada primary_shell'],
            'missing_data' => [],
        ]);

        $respWithRegion->assertStatus(201)
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('catalog_version', 'v2')
            ->assertJsonPath('selected_v2_product_ids', ['v2_bot_1', 'v2_top_1'])
            ->assertJsonPath('v2_context.outfit_type', 'top_bottom')
            ->assertJsonPath('v2_context.mode', 'personalized')
            ->assertJsonPath('v2_context.weather_source_type', 'actual');

        $saved1 = Outfit::findOrFail($respWithRegion->json('outfit_id'));
        $this->assertSame([], $saved1->selected_garment_ids);
        $this->assertSame('33.74.10.1001', $saved1->region_code);

        // 2. Without region (null)
        $respNoRegion = $this->actingAs($user)->postJson('/outfits/v2', [
            'v2_product_ids' => ['v2_op_1'],
            'region_code' => null,
            'activity' => 'casual_outdoor',
            'outfit_type' => 'one_piece',
            'mode' => 'browse',
            'weather_source_type' => 'fallback_mild',
            'recommendation_reasons' => ['Pilihan katalog umum'],
        ]);

        $respNoRegion->assertStatus(201)
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('catalog_version', 'v2')
            ->assertJsonPath('selected_v2_product_ids', ['v2_op_1'])
            ->assertJsonPath('v2_context.weather_source_type', 'fallback_mild');

        $saved2 = Outfit::findOrFail($respNoRegion->json('outfit_id'));
        $this->assertNull($saved2->region_code);
    }

    public function test_rejects_missing_ineligible_duplicate_and_invalid_composition_v2_outfits(): void
    {
        $this->createV2Product('v2_top_ok', 'top');
        $this->createV2Product('v2_top_ok_2', 'top');
        $this->createV2Product('v2_bot_blocked', 'bottom', 'source_error_blocked');
        $this->createV2Product('v2_bot_quarantined', 'bottom', 'quarantined_unresolved');

        $user = User::factory()->create();

        // 3. Product not found -> 422
        $this->actingAs($user)->postJson('/outfits/v2', [
            'v2_product_ids' => ['non_existent_pid'],
            'activity' => 'casual_outdoor',
            'outfit_type' => 'top',
            'mode' => 'browse',
            'weather_source_type' => 'fallback_mild',
            'recommendation_reasons' => ['test'],
        ])->assertStatus(422);

        // 4. Ineligible product (source_error_blocked & quarantined_unresolved) -> 422
        $this->actingAs($user)->postJson('/outfits/v2', [
            'v2_product_ids' => ['v2_top_ok', 'v2_bot_blocked'],
            'activity' => 'casual_outdoor',
            'outfit_type' => 'top_bottom',
            'mode' => 'browse',
            'weather_source_type' => 'fallback_mild',
            'recommendation_reasons' => ['test'],
        ])->assertStatus(422);

        $this->actingAs($user)->postJson('/outfits/v2', [
            'v2_product_ids' => ['v2_top_ok', 'v2_bot_quarantined'],
            'activity' => 'casual_outdoor',
            'outfit_type' => 'top_bottom',
            'mode' => 'browse',
            'weather_source_type' => 'fallback_mild',
            'recommendation_reasons' => ['test'],
        ])->assertStatus(422);

        // 5. Duplicate product IDs in payload -> 422
        $this->actingAs($user)->postJson('/outfits/v2', [
            'v2_product_ids' => ['v2_top_ok', 'v2_top_ok'],
            'activity' => 'casual_outdoor',
            'outfit_type' => 'top_bottom',
            'mode' => 'browse',
            'weather_source_type' => 'fallback_mild',
            'recommendation_reasons' => ['test'],
        ])->assertStatus(422);

        // 6. Invalid outfit composition (2 tops for top_bottom) -> 422
        $this->actingAs($user)->postJson('/outfits/v2', [
            'v2_product_ids' => ['v2_top_ok', 'v2_top_ok_2'],
            'activity' => 'casual_outdoor',
            'outfit_type' => 'top_bottom',
            'mode' => 'browse',
            'weather_source_type' => 'fallback_mild',
            'recommendation_reasons' => ['test'],
        ])->assertStatus(422);

        $this->assertSame(0, Outfit::count());
    }

    public function test_idempotent_save_and_cross_user_isolation_with_feedback(): void
    {
        $this->createV2Product('v2_top_a', 'top');
        $this->createV2Product('v2_bot_a', 'bottom');

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $payload = [
            'v2_product_ids' => ['v2_top_a', 'v2_bot_a'],
            'activity' => 'indoor_ac',
            'outfit_type' => 'top_bottom',
            'mode' => 'personalized',
            'weather_source_type' => 'fallback_mild',
            'recommendation_reasons' => ['100% Cotton'],
        ];

        $first = $this->actingAs($owner)->postJson('/outfits/v2', $payload)->assertStatus(201);
        $outfitId = $first->json('outfit_id');

        // 7. Repeat request with reversed product order -> idempotent (200 existing, same ID, 1 row)
        $reversedPayload = $payload;
        $reversedPayload['v2_product_ids'] = ['v2_bot_a', 'v2_top_a'];
        $second = $this->actingAs($owner)->postJson('/outfits/v2', $reversedPayload)->assertStatus(200);
        $second->assertJsonPath('status', 'existing')
            ->assertJsonPath('outfit_id', $outfitId);

        $this->assertSame(1, Outfit::count());

        // 8. Other user cannot view, delete, or submit feedback on owner's V2 outfit
        $this->actingAs($otherUser)->get("/outfits/{$outfitId}")->assertForbidden();
        $this->actingAs($otherUser)->delete("/outfits/{$outfitId}")->assertForbidden();
        $this->actingAs($otherUser)->postJson('/feedback', [
            'outfit_id' => $outfitId,
            'comfort_status' => 'uncomfortable',
            'reason_tags' => ['heat'],
        ])->assertForbidden();

        // 9. Owner can submit feedback on V2 outfit
        $this->actingAs($owner)->postJson('/feedback', [
            'outfit_id' => $outfitId,
            'comfort_status' => 'comfortable',
            'reason_tags' => ['other'],
        ])->assertOk();

        $this->assertSame(1, Feedback::where('outfit_id', $outfitId)->count());
    }

    public function test_v2_and_v0_history_and_v0_store_backward_compatibility(): void
    {
        $this->seed([MaterialSeeder::class, GarmentSeeder::class, RegionSeeder::class]);
        $this->createV2Product('v2_top_h', 'top');
        $this->createV2Product('v2_bot_h', 'bottom');

        $user = User::factory()->create();

        // Save V2 outfit
        $v2Resp = $this->actingAs($user)->postJson('/outfits/v2', [
            'v2_product_ids' => ['v2_top_h', 'v2_bot_h'],
            'activity' => 'casual_outdoor',
            'outfit_type' => 'top_bottom',
            'mode' => 'browse',
            'weather_source_type' => 'fallback_mild',
            'recommendation_reasons' => ['V2 Cotton'],
        ])->assertStatus(201);
        $v2Id = $v2Resp->json('outfit_id');

        // 12. V0 store endpoint remains completely unchanged
        $top = Garment::where('category', 'top')->firstOrFail();
        $bot = Garment::where('category', 'bottom')->firstOrFail();
        $this->actingAs($user)->post('/outfits', [
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
            'garment_ids' => [$top->id, $bot->id],
            'recommendation_reasons' => ['V0 Cotton'],
        ])->assertRedirect();

        $v0Outfit = Outfit::where('catalog_version', 'v0')->firstOrFail();
        $this->assertSame([$top->id, $bot->id], $v0Outfit->selected_garment_ids);

        // 10. History V2 detail exposes v2_products + sections/components and empty garments[]
        $this->actingAs($user)->get("/outfits/{$v2Id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outfits/show')
                ->where('outfit.catalog_version', 'v2')
                ->has('outfit.garments', 0)
                ->has('outfit.v2_products', 2)
                ->where('outfit.v2_products.0.product_id', 'v2_bot_h')
                ->has('outfit.v2_products.0.sections.0.components', 1)
            );

        // 11. History V0 detail remains intact with garments[] and empty v2_products[]
        $this->actingAs($user)->get("/outfits/{$v0Outfit->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outfits/show')
                ->where('outfit.catalog_version', 'v0')
                ->has('outfit.garments', 2)
                ->has('outfit.v2_products', 0)
            );

        // History index renders both V0 and V2 cleanly
        $this->actingAs($user)->get('/outfits')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outfits/history')
                ->has('outfits.data', 2)
            );
    }

    public function test_end_to_end_engine_recommendations_can_be_saved_for_all_seven_outfit_types(): void
    {
        $user = User::factory()->create();

        // 1. top_bottom (casual_outdoor without outer)
        $this->createV2Product('e2e_top_1', 'top');
        $this->createV2Product('e2e_bot_1', 'bottom');
        $respTopBottom = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'activity' => 'casual_outdoor',
        ])->assertOk()->assertJsonPath('status', 'success');

        $topBottomRec = collect($respTopBottom->json('recommendations'))->firstWhere('outfit_type', 'top_bottom');
        $this->assertNotNull($topBottomRec);
        $this->actingAs($user)
            ->postJson('/outfits/v2', $this->mapRecommendationToSavePayload($respTopBottom->json(), $topBottomRec))
            ->assertStatus(201)
            ->assertJsonPath('v2_context.outfit_type', 'top_bottom');

        // 2. top_bottom_outer (indoor_ac suggests outer)
        $this->createV2Product('e2e_out_1', 'outer');
        $respThreePiece = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'activity' => 'indoor_ac',
        ])->assertOk()->assertJsonPath('status', 'success');

        $topBottomOuterRec = collect($respThreePiece->json('recommendations'))->firstWhere('outfit_type', 'top_bottom_outer');
        $this->assertNotNull($topBottomOuterRec);
        $this->actingAs($user)
            ->postJson('/outfits/v2', $this->mapRecommendationToSavePayload($respThreePiece->json(), $topBottomOuterRec))
            ->assertStatus(201)
            ->assertJsonPath('v2_context.outfit_type', 'top_bottom_outer');

        // 3. one_piece & 4. one_piece_outer (isolated with only one_piece + outer)
        V2Product::whereIn('product_id', ['e2e_top_1', 'e2e_bot_1'])->delete();
        $this->createV2Product('e2e_op_1', 'one_piece');

        $respOnePiece = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'activity' => 'casual_outdoor',
        ])->assertOk()->assertJsonPath('status', 'success');
        $onePieceRec = collect($respOnePiece->json('recommendations'))->firstWhere('outfit_type', 'one_piece');
        $this->assertNotNull($onePieceRec);
        $this->actingAs($user)
            ->postJson('/outfits/v2', $this->mapRecommendationToSavePayload($respOnePiece->json(), $onePieceRec))
            ->assertStatus(201)
            ->assertJsonPath('v2_context.outfit_type', 'one_piece');

        $respOnePieceOuter = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'activity' => 'indoor_ac',
        ])->assertOk()->assertJsonPath('status', 'success');
        $onePieceOuterRec = collect($respOnePieceOuter->json('recommendations'))->firstWhere('outfit_type', 'one_piece_outer');
        $this->assertNotNull($onePieceOuterRec);
        $this->actingAs($user)
            ->postJson('/outfits/v2', $this->mapRecommendationToSavePayload($respOnePieceOuter->json(), $onePieceOuterRec))
            ->assertStatus(201)
            ->assertJsonPath('v2_context.outfit_type', 'one_piece_outer');

        // 5, 6, 7. Single-category filter outputs: top, bottom, outer
        $this->createV2Product('e2e_top_2', 'top');
        $this->createV2Product('e2e_bot_2', 'bottom');
        foreach (['top', 'bottom', 'outer'] as $cat) {
            $respCat = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
                'activity' => 'casual_outdoor',
                'category' => $cat,
            ])->assertOk()->assertJsonPath('status', 'success');

            $catRec = collect($respCat->json('recommendations'))->firstWhere('outfit_type', $cat);
            $this->assertNotNull($catRec, "Expected engine to produce outfit_type '{$cat}'");
            $this->actingAs($user)
                ->postJson('/outfits/v2', $this->mapRecommendationToSavePayload($respCat->json(), $catRec))
                ->assertStatus(201)
                ->assertJsonPath('v2_context.outfit_type', $cat);
        }

        $this->assertSame(7, Outfit::where('catalog_version', 'v2')->count());
    }

    private function createComfortProfile(User $user, array $overrides = []): ComfortProfile
    {
        return ComfortProfile::create(array_merge([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'preferred_materials' => [],
            'avoided_materials' => [],
            'preferred_colors' => [],
        ], $overrides));
    }

    public function test_end_to_end_personalized_fallback_mild_with_empty_reasons_can_be_saved(): void
    {
        $user = User::factory()->create();
        $this->createComfortProfile($user, [
            'trigger_preferences' => ['heat'],
        ]);

        $this->createV2Product('empty_reason_op', 'one_piece');

        $engineResp = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'activity' => 'casual_outdoor',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('mode', 'personalized')
            ->assertJsonPath('weather_source_type', 'fallback_mild');

        $rec = $engineResp->json('recommendations.0');
        $this->assertSame([], $rec['reasons']);

        $saveResp = $this->actingAs($user)
            ->postJson('/outfits/v2', $this->mapRecommendationToSavePayload($engineResp->json(), $rec))
            ->assertStatus(201)
            ->assertJsonPath('status', 'created');

        $saved = Outfit::findOrFail($saveResp->json('outfit_id'));
        $this->assertSame([], $saved->recommendation_reasons);
    }

    public function test_rejects_avoided_material_and_unresolved_avoided_material_on_v2_save(): void
    {
        $this->createV2Product('v2_poly_top', 'top', 'valid_unverified', 'not_ratified', 'polyester');
        $this->createV2Product('v2_cotton_bot', 'bottom', 'valid_unverified', 'not_ratified', 'cotton');
        $this->createV2Product('v2_cotton_top', 'top', 'valid_unverified', 'not_ratified', 'cotton');

        // 1. User avoids 'poliester' (resolves to 'polyester' via MaterialTextNormalizer)
        $userAvoid = User::factory()->create();
        $this->createComfortProfile($userAvoid, [
            'avoided_materials' => ['poliester'],
        ]);

        $this->actingAs($userAvoid)->postJson('/outfits/v2', [
            'v2_product_ids' => ['v2_poly_top', 'v2_cotton_bot'],
            'activity' => 'casual_outdoor',
            'outfit_type' => 'top_bottom',
            'mode' => 'personalized',
            'weather_source_type' => 'fallback_mild',
            'recommendation_reasons' => [],
        ])->assertStatus(422);

        // 2. User has unresolved avoided_material ('lycra' = unknown, 'tencel' = ambiguous) -> fail-closed even for cotton
        $userUnresolved = User::factory()->create();
        $this->createComfortProfile($userUnresolved, [
            'avoided_materials' => ['lycra'],
        ]);

        $this->actingAs($userUnresolved)->postJson('/outfits/v2', [
            'v2_product_ids' => ['v2_cotton_top', 'v2_cotton_bot'],
            'activity' => 'casual_outdoor',
            'outfit_type' => 'top_bottom',
            'mode' => 'personalized',
            'weather_source_type' => 'fallback_mild',
            'recommendation_reasons' => [],
        ])->assertStatus(422);

        $userAmbiguous = User::factory()->create();
        $this->createComfortProfile($userAmbiguous, [
            'avoided_materials' => ['tencel'],
        ]);

        $this->actingAs($userAmbiguous)->postJson('/outfits/v2', [
            'v2_product_ids' => ['v2_cotton_top', 'v2_cotton_bot'],
            'activity' => 'casual_outdoor',
            'outfit_type' => 'top_bottom',
            'mode' => 'personalized',
            'weather_source_type' => 'fallback_mild',
            'recommendation_reasons' => [],
        ])->assertStatus(422);

        $this->assertSame(0, Outfit::count());
    }

    public function test_end_to_end_v2_planner_page_save_history_detail_and_v0_compatibility(): void
    {
        $this->seed([RegionSeeder::class, MaterialSeeder::class, GarmentSeeder::class]);
        $this->createV2Product('v2_e2e_top', 'top', 'valid_unverified', 'not_ratified', 'cotton');
        $this->createV2Product('v2_e2e_bot', 'bottom', 'valid_unverified', 'not_ratified', 'linen');
        $this->createV2Product('v2_e2e_wool', 'top', 'valid_unverified', 'not_ratified', 'wool');

        $user = User::factory()->create();

        // 1. Open V2 Planner Inertia page
        $this->actingAs($user)
            ->get('/planner/v2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outfits/planner-v2')
                ->has('regions')
                ->where('hasComfortProfile', false)
            );

        // 2. Update comfort profile with avoided_materials
        $this->actingAs($user)
            ->put('/profile/comfort', [
                'trigger_preferences' => ['heat_sensitive'],
                'fit_preferences' => ['loose'],
                'avoided_materials' => ['wol'],
            ])
            ->assertRedirect();

        $user->refresh();

        // 3. Request V2 recommendations
        $engineResp = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('mode', 'personalized')
            ->assertJsonPath('avoided_preference_safety', 'guaranteed');

        $rec = $engineResp->json('recommendations.0');
        $this->assertNotNull($rec);
        $productIds = array_column($rec['products'], 'product_id');
        $this->assertNotContains('v2_e2e_wool', $productIds);

        // 4. Save V2 outfit + idempotent duplicate save
        $payload = $this->mapRecommendationToSavePayload($engineResp->json(), $rec);
        $saveResp = $this->actingAs($user)
            ->postJson('/outfits/v2', $payload)
            ->assertStatus(201)
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('catalog_version', 'v2');

        $outfitId = $saveResp->json('outfit_id');

        $this->actingAs($user)
            ->postJson('/outfits/v2', $payload)
            ->assertOk()
            ->assertJsonPath('status', 'existing')
            ->assertJsonPath('outfit_id', $outfitId);

        // 5. History page reflects V2 outfit
        $this->actingAs($user)
            ->get('/outfits')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outfits/history')
                ->where('outfits.data.0.id', $outfitId)
                ->where('outfits.data.0.catalog_version', 'v2')
            );

        // 6. Detail page renders v2_products consistently on refresh
        $this->actingAs($user)
            ->get("/outfits/{$outfitId}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outfits/show')
                ->where('outfit.id', $outfitId)
                ->where('outfit.catalog_version', 'v2')
                ->has('outfit.v2_products', count($productIds))
                ->has('outfit.v2_products.0.sections.0.components')
            );

        // 7. V0 Planner remains compatible
        $this->actingAs($user)
            ->get('/planner')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outfits/recommend')
                ->has('regions')
            );
    }
}
