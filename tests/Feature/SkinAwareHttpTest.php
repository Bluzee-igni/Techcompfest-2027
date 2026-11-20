<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\Garment;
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

    public function test_user_can_reset_comfort_profile(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();
        $this->assertNotNull($user->comfortProfile);

        $response = $this->actingAs($user)->delete(route('comfort-profile.destroy'));
        $response->assertRedirect();

        $this->assertNull($user->fresh()->comfortProfile);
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
}
