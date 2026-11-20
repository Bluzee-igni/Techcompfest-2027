<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\Feedback;
use App\Models\Garment;
use App\Models\Material;
use App\Models\Outfit;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SkinAwareHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_user_can_view_and_update_comfort_profile(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('comfort-profile.edit'));
        $response->assertOk();

        $updateResponse = $this->actingAs($user)->put(route('comfort-profile.update'), [
            'trigger_preferences' => ['heat_sensitive', 'stiff_fabric'],
            'other_trigger_note' => null,
            'fit_preferences' => ['loose', 'breathable_cut'],
            'notes' => 'Menyukai pakaian sejuk dan tidak kaku.',
        ]);

        $updateResponse->assertRedirect();

        $profile = ComfortProfile::where('user_id', $user->id)->first();
        $this->assertNotNull($profile);
        $this->assertContains('heat_sensitive', $profile->trigger_preferences);
        $this->assertContains('stiff_fabric', $profile->trigger_preferences);
        $this->assertContains('loose', $profile->fit_preferences);
    }

    public function test_user_can_save_empty_comfort_profile(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->put(route('comfort-profile.update'), [
            'trigger_preferences' => [],
            'other_trigger_note' => null,
            'fit_preferences' => [],
            'notes' => null,
        ]);

        $response->assertRedirect();

        $profile = ComfortProfile::where('user_id', $user->id)->first();
        $this->assertNotNull($profile);
        $this->assertEmpty($profile->trigger_preferences);
        $this->assertEmpty($profile->fit_preferences);
        $this->assertNull($profile->notes);
    }

    public function test_user_can_reset_comfort_profile(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();
        $this->assertNotNull($user->comfortProfile);

        $response = $this->actingAs($user)->delete(route('comfort-profile.destroy'));
        $response->assertRedirect();

        $this->assertNull($user->fresh()->comfortProfile);
    }

    public function test_user_deletion_cascades_comfort_profile_outfits_and_feedback(): void
    {
        $user = User::factory()->create();

        $profile = ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
        ]);

        $outfit = Outfit::create([
            'user_id' => $user->id,
            'region_code' => '33.74.10.1001',
            'activity' => 'campus_work',
            'selected_garment_ids' => [1],
            'recommendation_reasons' => ['Kombinasi kasual'],
            'missing_data' => [],
        ]);

        $feedback = Feedback::create([
            'user_id' => $user->id,
            'outfit_id' => $outfit->id,
            'comfort_status' => 'comfortable',
            'reason_tags' => ['activity'],
        ]);

        // Permanently delete user
        $user->delete();

        // Verify cascade deletion
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('comfort_profiles', ['id' => $profile->id]);
        $this->assertDatabaseMissing('outfits', ['id' => $outfit->id]);
        $this->assertDatabaseMissing('feedback', ['id' => $feedback->id]);
    }

    public function test_material_catalog_index_with_search_and_filters(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();

        // Index default
        $response = $this->actingAs($user)->get(route('materials.index'));
        $response->assertOk();

        // Index with search query
        $searchRes = $this->actingAs($user)->get(route('materials.index', ['q' => 'Katun']));
        $searchRes->assertOk();

        // Index with filter
        $filterRes = $this->actingAs($user)->get(route('materials.index', [
            'status' => 'compatible',
            'texture' => 'smooth',
        ]));
        $filterRes->assertOk();
    }

    public function test_material_match_endpoint_returns_json_evaluation(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();
        $material = Material::first();

        $response = $this->actingAs($user)->postJson(route('materials.match'), [
            'material_id' => $material->id,
        ]);

        $response->assertOk();
        $response->assertJsonStructure([
            'material_id',
            'evaluation' => [
                'status',
                'is_compatible',
                'avoid_recommended',
                'avoid_reason',
                'has_source_conflict',
                'source_conflict_note',
                'reasons',
                'missing_data',
                'alignment_weight',
            ],
        ]);
    }

    public function test_weather_regions_autocomplete_endpoint(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson(route('weather.regions', ['q' => 'Tembalang']));
        $response->assertOk();
        $response->assertJsonStructure(['data']);
        $this->assertNotEmpty($response->json('data'));
    }

    public function test_weather_current_endpoint(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson(route('weather.current', '33.74.10.1001'));
        $response->assertOk();
        $response->assertJsonStructure([
            'region',
            'weather' => ['id', 'temperature', 'humidity', 'weather_desc'],
            'weather_tag',
        ]);
    }

    public function test_weather_current_returns_422_on_invalid_region(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson(route('weather.current', '99.99.99.9999'));
        $response->assertStatus(422);
        $response->assertJsonStructure(['message']);
    }

    public function test_outfit_recommend_index_page(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();

        $response = $this->actingAs($user)->get(route('outfits.recommend', [
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
        ]));

        $response->assertOk();
    }

    public function test_outfit_store_saves_outfit_and_redirects(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();
        $garment = Garment::first();

        $response = $this->actingAs($user)->post(route('outfits.store'), [
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
            'garment_ids' => [$garment->id],
            'recommendation_reasons' => ['Kombinasi nyaman untuk cuaca hangat'],
            'missing_data' => [],
        ]);

        $outfit = Outfit::where('user_id', $user->id)->latest()->first();
        $this->assertNotNull($outfit);

        $response->assertRedirect(route('outfits.show', $outfit->id));
    }

    public function test_outfit_history_and_show_page_and_delete(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();
        $garment = Garment::first();

        $outfit = Outfit::create([
            'user_id' => $user->id,
            'region_code' => '33.74.10.1001',
            'activity' => 'campus_work',
            'selected_garment_ids' => [$garment->id],
            'recommendation_reasons' => ['Kombinasi ramah mobilitas'],
            'missing_data' => [],
        ]);

        // History list
        $historyRes = $this->actingAs($user)->get(route('outfits.history'));
        $historyRes->assertOk();

        // Show detail
        $showRes = $this->actingAs($user)->get(route('outfits.show', $outfit->id));
        $showRes->assertOk();

        // Delete outfit
        $delRes = $this->actingAs($user)->delete(route('outfits.destroy', $outfit->id));
        $delRes->assertRedirect(route('outfits.history'));
        $this->assertDatabaseMissing('outfits', ['id' => $outfit->id]);
    }

    public function test_user_cannot_access_other_users_outfit(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $outfitA = Outfit::create([
            'user_id' => $userA->id,
            'region_code' => '33.74.10.1001',
            'activity' => 'campus_work',
            'selected_garment_ids' => [1],
            'recommendation_reasons' => ['Kombinasi rapi'],
            'missing_data' => [],
        ]);

        $response = $this->actingAs($userB)->get(route('outfits.show', $outfitA->id));
        $response->assertForbidden();

        $deleteResponse = $this->actingAs($userB)->delete(route('outfits.destroy', $outfitA->id));
        $deleteResponse->assertForbidden();
    }

    public function test_feedback_store_with_full_tags(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();
        $outfit = Outfit::create([
            'user_id' => $user->id,
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
            'selected_garment_ids' => [1],
            'recommendation_reasons' => ['Kombinasi kasual'],
            'missing_data' => [],
        ]);

        $response = $this->actingAs($user)->postJson(route('feedback.store'), [
            'outfit_id' => $outfit->id,
            'comfort_status' => 'uncomfortable',
            'reason_tags' => ['heat', 'texture'],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('feedback', [
            'user_id' => $user->id,
            'outfit_id' => $outfit->id,
            'comfort_status' => 'uncomfortable',
        ]);

        $feedback = Feedback::where('outfit_id', $outfit->id)->first();
        $this->assertContains('heat', $feedback->reason_tags);
        $this->assertContains('texture', $feedback->reason_tags);
    }

    public function test_feedback_store_with_no_reason_tags_succeeds(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();
        $outfit = Outfit::create([
            'user_id' => $user->id,
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
            'selected_garment_ids' => [1],
            'recommendation_reasons' => ['Kombinasi kasual'],
            'missing_data' => [],
        ]);

        $response = $this->actingAs($user)->postJson(route('feedback.store'), [
            'outfit_id' => $outfit->id,
            'comfort_status' => 'comfortable',
            'reason_tags' => null,
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('feedback', [
            'user_id' => $user->id,
            'outfit_id' => $outfit->id,
            'comfort_status' => 'comfortable',
        ]);
    }

    public function test_feedback_store_duplicate_prevention_updates_existing(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();
        $outfit = Outfit::create([
            'user_id' => $user->id,
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
            'selected_garment_ids' => [1],
            'recommendation_reasons' => ['Kombinasi kasual'],
            'missing_data' => [],
        ]);

        // Submit first feedback
        $this->actingAs($user)->postJson(route('feedback.store'), [
            'outfit_id' => $outfit->id,
            'comfort_status' => 'comfortable',
        ])->assertOk();

        // Submit second feedback for the same outfit
        $this->actingAs($user)->postJson(route('feedback.store'), [
            'outfit_id' => $outfit->id,
            'comfort_status' => 'uncomfortable',
            'reason_tags' => ['friction'],
        ])->assertOk();

        $this->assertEquals(1, Feedback::where('outfit_id', $outfit->id)->count());
        $this->assertDatabaseHas('feedback', [
            'outfit_id' => $outfit->id,
            'comfort_status' => 'uncomfortable',
        ]);
    }

    public function test_feedback_destroy(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();
        $outfit = Outfit::create([
            'user_id' => $user->id,
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
            'selected_garment_ids' => [1],
            'recommendation_reasons' => ['Kombinasi kasual'],
            'missing_data' => [],
        ]);

        $feedback = Feedback::create([
            'user_id' => $user->id,
            'outfit_id' => $outfit->id,
            'comfort_status' => 'comfortable',
        ]);

        $response = $this->actingAs($user)->deleteJson(route('feedback.destroy', $feedback->id));
        $response->assertOk();
        $this->assertDatabaseMissing('feedback', ['id' => $feedback->id]);
    }

    public function test_feedback_idor_forbidden_on_other_users_outfit(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $outfitA = Outfit::create([
            'user_id' => $userA->id,
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
            'selected_garment_ids' => [1],
            'recommendation_reasons' => ['Kombinasi kasual'],
            'missing_data' => [],
        ]);

        // User B attempts to submit feedback for User A's outfit
        $response = $this->actingAs($userB)->postJson(route('feedback.store'), [
            'outfit_id' => $outfitA->id,
            'comfort_status' => 'comfortable',
        ]);

        $response->assertStatus(403);
    }

    public function test_feedback_submission_does_not_mutate_comfort_profile(): void
    {
        $user = User::factory()->create();
        $profile = ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
        ]);

        $outfit = Outfit::create([
            'user_id' => $user->id,
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
            'selected_garment_ids' => [1],
            'recommendation_reasons' => ['Kombinasi kasual'],
            'missing_data' => [],
        ]);

        // Submit negative feedback with texture and friction
        $this->actingAs($user)->postJson(route('feedback.store'), [
            'outfit_id' => $outfit->id,
            'comfort_status' => 'uncomfortable',
            'reason_tags' => ['texture', 'friction'],
        ])->assertOk();

        // Refresh comfort profile and assert it is strictly untouched
        $freshProfile = $profile->fresh();
        $this->assertEquals(['heat_sensitive'], $freshProfile->trigger_preferences);
        $this->assertEquals(['loose'], $freshProfile->fit_preferences);
    }
}
