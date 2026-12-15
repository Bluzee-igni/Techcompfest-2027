<?php

namespace Tests\Feature;

use App\Models\RecommendationInteraction;
use App\Models\User;
use App\Models\UserAdaptiveWeight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Stage 4 event-integrity harness: one logical action (event_id) applies once;
 * distinct actions always apply. Run isolated, e.g.:
 *   DB_CONNECTION=sqlite DB_DATABASE=:memory: vendor/bin/phpunit --filter RecommendationInteractionIdempotencyTest
 */
class RecommendationInteractionIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'catalog_version' => 'v2',
            'interaction_type' => 'liked',
            'item_identifier' => 'synthetic-prod-a',
            'attribute_snapshot' => ['canonical_materials' => ['cotton']],
        ], $overrides);
    }

    private function cottonWeight(User $user): float
    {
        return (float) (UserAdaptiveWeight::where('user_id', $user->id)
            ->where('attribute_type', 'material')
            ->where('attribute_value', 'cotton')
            ->value('weight') ?? 0.0);
    }

    public function test_duplicate_event_id_applies_delta_once(): void
    {
        $user = User::factory()->create();
        $eventId = '11111111-2222-4333-8444-555555555555';

        $first = $this->actingAs($user)->postJson('/recommendations/interactions', $this->payload([
            'event_id' => $eventId,
        ]));
        $first->assertCreated()->assertJsonPath('deduplicated', false);

        $second = $this->actingAs($user)->postJson('/recommendations/interactions', $this->payload([
            'event_id' => $eventId,
        ]));
        $second->assertCreated()->assertJsonPath('deduplicated', true);

        $this->assertSame(1, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(0.75, $this->cottonWeight($user));
    }

    public function test_distinct_event_ids_accumulate(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/recommendations/interactions', $this->payload([
            'event_id' => '11111111-2222-4333-8444-555555555555',
        ]))->assertCreated();
        $this->actingAs($user)->postJson('/recommendations/interactions', $this->payload([
            'event_id' => '66666666-7777-4888-8999-000000000000',
        ]))->assertCreated()->assertJsonPath('deduplicated', false);

        $this->assertSame(2, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(1.5, $this->cottonWeight($user));
    }

    public function test_same_event_id_different_payload_conflicts(): void
    {
        $user = User::factory()->create();
        $eventId = '11111111-2222-4333-8444-555555555555';

        $this->actingAs($user)->postJson('/recommendations/interactions', $this->payload([
            'event_id' => $eventId,
        ]))->assertCreated();

        $this->actingAs($user)->postJson('/recommendations/interactions', $this->payload([
            'event_id' => $eventId,
            'interaction_type' => 'disliked',
        ]))->assertStatus(409);

        $this->assertSame(1, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(0.75, $this->cottonWeight($user));
    }

    public function test_absent_event_id_keeps_legacy_behavior(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/recommendations/interactions', $this->payload())->assertCreated();
        $this->actingAs($user)->postJson('/recommendations/interactions', $this->payload())->assertCreated();

        $this->assertSame(2, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(1.5, $this->cottonWeight($user));
    }

    public function test_same_event_id_different_catalog_version_conflicts(): void
    {
        $user = User::factory()->create();
        $eventId = '11111111-2222-4333-8444-555555555555';

        $this->actingAs($user)->postJson('/recommendations/interactions', $this->payload([
            'event_id' => $eventId,
            'catalog_version' => 'v2',
        ]))->assertCreated();

        $this->actingAs($user)->postJson('/recommendations/interactions', $this->payload([
            'event_id' => $eventId,
            'catalog_version' => 'v0',
        ]))->assertStatus(409);

        $this->assertSame(1, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(0.75, $this->cottonWeight($user));
    }

    public function test_context_snapshot_weather_keys_are_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/recommendations/interactions', $this->payload([
            'context_snapshot' => ['temperature_c' => 999],
        ]))->assertUnprocessable();

        $valid = $this->actingAs($user)->postJson('/recommendations/interactions', $this->payload([
            'context_snapshot' => [
                'temperature_c' => 35,
                'feels_like_c' => 38,
                'humidity_pct' => 80,
                'weather_tag' => 'hot_humid',
                'source' => 'bmkg-test',
            ],
        ]));
        $valid->assertCreated();

        $stored = RecommendationInteraction::where('user_id', $user->id)->latest('id')->first();
        $this->assertSame(35.0, (float) $stored->context_snapshot['temperature_c']);
    }
}
