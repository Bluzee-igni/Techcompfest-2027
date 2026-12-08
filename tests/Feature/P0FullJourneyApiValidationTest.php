<?php

namespace Tests\Feature;

use App\Models\RecommendationInteraction;
use App\Models\User;
use App\Models\UserAdaptiveWeight;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class P0FullJourneyApiValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function seedV2Product(array $data): V2Product
    {
        $pid = $data['product_id'];
        $product = V2Product::create([
            'product_id' => $pid,
            'source_dataset' => $data['source_dataset'] ?? 'asos',
            'source_url' => "https://example.com/{$pid}",
            'product_name' => $data['product_name'] ?? "Item {$pid}",
            'category' => $data['category'] ?? 'top',
            'subcategory' => $data['subcategory'] ?? 't-shirts',
            'brand' => $data['brand'] ?? 'BrandX',
            'price_amount' => $data['price_amount'] ?? 25.0,
            'price_currency' => $data['price_currency'] ?? null,
            'color_families' => $data['color_families'] ?? ['white'],
            'fit_type' => $data['fit_type'] ?? null,
            'pattern' => $data['pattern'] ?? null,
            'style_tags' => $data['style_tags'] ?? [],
            'material_eligibility' => $data['material_eligibility'] ?? 'valid_unverified',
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
            'canonical_material' => $data['material'] ?? 'cotton',
            'material_class' => 'fiber',
            'percentage' => 100.0,
            'base_fiber' => $data['material'] ?? 'cotton',
            'taxonomy_status' => 'canonical',
            'decomposition_status' => 'exact_base',
            'provenance' => [],
        ]);

        return $product;
    }

    public function test_complete_eight_step_p0_api_journey_and_invariants(): void
    {
        // Seed diverse catalog (eligible, wool hard-excluded, fitted hard-excluded, quarantined)
        $this->seedV2Product(['product_id' => 'a_top_green', 'category' => 'top', 'material' => 'cotton', 'color_families' => ['green'], 'pattern' => 'solid', 'fit_type' => 'loose']);
        $this->seedV2Product(['product_id' => 'b_top_blue', 'category' => 'top', 'material' => 'cotton', 'color_families' => ['blue'], 'pattern' => 'solid', 'fit_type' => null]);
        $this->seedV2Product(['product_id' => 'c_top_wool', 'category' => 'top', 'material' => 'wool', 'color_families' => ['blue'], 'pattern' => 'solid']);
        $this->seedV2Product(['product_id' => 'd_top_fitted', 'category' => 'top', 'material' => 'cotton', 'color_families' => ['blue'], 'fit_type' => 'fitted']);
        $this->seedV2Product(['product_id' => 'e_top_quarantined', 'category' => 'top', 'material' => 'cotton', 'material_eligibility' => 'quarantined_unresolved']);
        $this->seedV2Product(['product_id' => 'bot_black', 'category' => 'bottom', 'material' => 'cotton', 'color_families' => ['black'], 'pattern' => 'solid', 'fit_type' => 'loose']);

        $user = User::factory()->create();

        // Step 1: Initial comfort profile with strict_exclude_all_layers and max_price
        $this->actingAs($user)->put('/profile/comfort', [
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'avoided_materials' => ['wol'],
            'max_price' => 40.0,
            'strict_price_filter' => true,
            'strict_exclude_all_layers' => true,
        ])->assertRedirect();

        // Step 2: Interpret informal + Javanese text via AI-4 (stateless)
        $interp = $this->actingAs($user)->postJson('/profile/comfort/interpret', [
            'text' => 'Ojo sing sesek, bahan sing adem, gak suka bahan kasar',
        ])->assertOk()
            ->assertJsonPath('interpretation_status', 'clear')
            ->assertJsonPath('needs_confirmation', false);

        $proposed = $interp->json('proposed_attributes');
        $this->assertContains('rough_texture', $proposed['trigger_preferences']);
        $this->assertSame(['fitted'], $proposed['avoided_fits']);
        $this->assertSame('high', $proposed['breathability_preference']);

        // Step 3: Save confirmed interpretation partially -> must preserve strict flags & max_price!
        $this->actingAs($user)->put('/profile/comfort', [
            'trigger_preferences' => array_values(array_unique(array_merge(['heat_sensitive'], $proposed['trigger_preferences']))),
            'fit_preferences' => ['loose'],
            'avoided_fits' => $proposed['avoided_fits'],
            'breathability_preference' => $proposed['breathability_preference'],
        ])->assertRedirect();

        $profile = $user->fresh()->comfortProfile;
        $this->assertTrue($profile->strict_exclude_all_layers);
        $this->assertTrue($profile->strict_price_filter);
        $this->assertSame(40.0, $profile->max_price);
        $this->assertSame(['wool'], $profile->avoided_materials);
        $this->assertSame(['fitted'], $profile->avoided_fits);

        // Step 4: Generate initial V2 outfit recommendations
        $recBefore = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'activity' => 'casual_outdoor',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('evaluation_mode', 'complete');

        $beforeAllIds = collect($recBefore->json('recommendations'))
            ->flatMap(fn ($r) => array_column($r['products'], 'product_id'))
            ->all();
        // Hard filters never violated
        $this->assertNotContains('c_top_wool', $beforeAllIds);
        $this->assertNotContains('d_top_fitted', $beforeAllIds);
        $this->assertNotContains('e_top_quarantined', $beforeAllIds);
        // Initially a_top_green wins over b_top_blue (fit_type loose bonus +2.0 vs unknown fit_type 0.0)
        $this->assertContains('a_top_green', array_column($recBefore->json('recommendations.0.products'), 'product_id'));

        // Verify missing/unknown attributes consistently marked
        $bProductPayload = collect($recBefore->json('recommendations'))
            ->flatMap(fn ($r) => $r['products'])
            ->firstWhere('product_id', 'b_top_blue');
        $this->assertNotNull($bProductPayload);
        $this->assertSame('unknown', $bProductPayload['normalized_attributes']['fit_type']);
        $this->assertSame('unknown', $bProductPayload['normalized_attributes']['warmth']);
        $this->assertSame('unknown', $bProductPayload['normalized_attributes']['texture']);

        // Step 5 & 6: Record all 5 interaction types (selected, replaced, rejected, liked, disliked)
        $this->actingAs($user)->postJson('/recommendations/interactions', [
            'interaction_type' => 'replaced',
            'item_identifier' => 'a_top_green',
            'replacement_item_identifier' => 'b_top_blue',
        ])->assertStatus(201);

        foreach (['rejected', 'rejected', 'disliked'] as $negType) {
            $this->actingAs($user)->postJson('/recommendations/interactions', [
                'interaction_type' => $negType,
                'item_identifier' => 'a_top_green',
                'attribute_snapshot' => ['color_families' => ['green']],
            ])->assertStatus(201);
        }

        foreach (['selected', 'liked', 'liked'] as $posType) {
            $this->actingAs($user)->postJson('/recommendations/interactions', [
                'interaction_type' => $posType,
                'item_identifier' => 'b_top_blue',
                'attribute_snapshot' => ['color_families' => ['blue']],
            ])->assertStatus(201);
        }

        // Also like wool 5 times -> must NEVER bypass wool hard filter!
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->postJson('/recommendations/interactions', [
                'interaction_type' => 'liked',
                'item_identifier' => 'c_top_wool',
                'attribute_snapshot' => ['canonical_materials' => ['wool']],
            ])->assertStatus(201);
        }

        $this->assertSame(12, RecommendationInteraction::where('user_id', $user->id)->count());

        // Step 7: Inspect adaptive weights via API
        $weightsResp = $this->actingAs($user)->getJson('/profile/comfort/adaptive-weights')
            ->assertOk()
            ->assertJsonPath('bounds.min_weight', -3)
            ->assertJsonPath('bounds.max_weight', 3);

        $weightsByVal = collect($weightsResp->json('weights'))->keyBy('attribute_value');
        $this->assertLessThan(0.0, (float) $weightsByVal['green']['weight']);
        $this->assertGreaterThan(0.0, (float) $weightsByVal['blue']['weight']);
        $this->assertLessThanOrEqual(3.0, (float) $weightsByVal['wool']['weight']);

        // Step 8: Subsequent recommendation incorporates adaptive weights -> b_top_blue now overtakes a_top_green,
        // while hard filters (wool, fitted, quarantined) remain 100% enforced!
        $recAfter = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'activity' => 'casual_outdoor',
        ])->assertOk();

        $topAfterIds = array_column($recAfter->json('recommendations.0.products'), 'product_id');
        $this->assertContains('b_top_blue', $topAfterIds);
        $this->assertNotEmpty($recAfter->json('recommendations.0.adaptive_signals_used'));

        $afterAllIds = collect($recAfter->json('recommendations'))
            ->flatMap(fn ($r) => array_column($r['products'], 'product_id'))
            ->all();
        $this->assertNotContains('c_top_wool', $afterAllIds);
        $this->assertNotContains('d_top_fitted', $afterAllIds);
        $this->assertNotContains('e_top_quarantined', $afterAllIds);

        // Verify exclude_product_ids works
        $recExcluded = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'activity' => 'casual_outdoor',
            'exclude_product_ids' => ['b_top_blue'],
        ])->assertOk();

        $exclAllIds = collect($recExcluded->json('recommendations'))
            ->flatMap(fn ($r) => array_column($r['products'], 'product_id'))
            ->all();
        $this->assertNotContains('b_top_blue', $exclAllIds);
        $this->assertContains('a_top_green', $exclAllIds);

        // Verify OpenAPI error/validation contract (422 for invalid enum, invalid interaction_type, missing text)
        $this->actingAs($user)->postJson('/profile/comfort/interpret', [])->assertStatus(422);
        $this->actingAs($user)->postJson('/recommendations/interactions', [
            'interaction_type' => 'invalid_type',
            'item_identifier' => 'a_top_green',
        ])->assertStatus(422);
        $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'evaluation_mode' => 'unknown_mode',
        ])->assertStatus(422);

        // Cleanup reset adaptive weights endpoint
        $this->actingAs($user)->deleteJson('/profile/comfort/adaptive-weights')
            ->assertOk()
            ->assertJsonPath('status', 'reset');
        $this->assertSame(0, UserAdaptiveWeight::where('user_id', $user->id)->count());
    }
}
