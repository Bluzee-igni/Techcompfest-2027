<?php

namespace Tests\Feature;

use App\Models\Outfit;
use App\Models\RecommendationInteraction;
use App\Models\User;
use App\Models\UserAdaptiveWeight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecommendationInteractionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_records_all_five_interaction_types_and_supports_inspect_and_reset(): void
    {
        $user = User::factory()->create();

        foreach (['selected', 'rejected', 'liked', 'disliked'] as $type) {
            $this->actingAs($user)
                ->postJson('/recommendations/interactions', [
                    'catalog_version' => 'v2',
                    'interaction_type' => $type,
                    'item_identifier' => 'asos_100',
                    'attribute_snapshot' => [
                        'color_families' => ['black'],
                        'canonical_materials' => ['cotton'],
                    ],
                ])
                ->assertStatus(201)
                ->assertJsonPath('status', 'recorded')
                ->assertJsonPath('interaction_type', $type);
        }

        // 'replaced' requires replacement_item_identifier
        $this->actingAs($user)
            ->postJson('/recommendations/interactions', [
                'interaction_type' => 'replaced',
                'item_identifier' => 'asos_100',
            ])
            ->assertStatus(422);

        $this->actingAs($user)
            ->postJson('/recommendations/interactions', [
                'interaction_type' => 'replaced',
                'item_identifier' => 'asos_100',
                'replacement_item_identifier' => 'asos_200',
                'attribute_snapshot' => ['color_families' => ['black']],
                'replacement_attribute_snapshot' => ['color_families' => ['white']],
            ])
            ->assertStatus(201)
            ->assertJsonPath('replacement_item_identifier', 'asos_200');

        $this->assertSame(5, RecommendationInteraction::where('user_id', $user->id)->count());

        // Inspect adaptive weights
        $this->actingAs($user)
            ->getJson('/profile/comfort/adaptive-weights')
            ->assertOk()
            ->assertJsonPath('bounds.min_weight', -3)
            ->assertJsonPath('bounds.max_weight', 3)
            ->assertJsonStructure(['weights', 'bounds']);

        // Reset adaptive weights manually
        $this->actingAs($user)
            ->deleteJson('/profile/comfort/adaptive-weights')
            ->assertOk()
            ->assertJsonPath('status', 'reset');

        $this->assertSame(0, UserAdaptiveWeight::where('user_id', $user->id)->count());
    }

    public function test_rejects_foreign_outfit_ownership_on_interaction_recording(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $outfit = Outfit::create([
            'user_id' => $owner->id,
            'catalog_version' => 'v2',
            'activity' => 'casual_outdoor',
            'selected_garment_ids' => [],
            'selected_v2_product_ids' => ['asos_1'],
            'recommendation_reasons' => ['test'],
            'missing_data' => [],
        ]);

        $this->actingAs($other)
            ->postJson('/recommendations/interactions', [
                'interaction_type' => 'liked',
                'outfit_id' => $outfit->id,
                'item_identifier' => 'asos_1',
            ])
            ->assertForbidden();
    }
}
