<?php

namespace Tests\Feature;

use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OnboardingComfortQuestTest extends TestCase
{
    use RefreshDatabase;

    private function seedSampleRegions(): void
    {
        Region::create([
            'adm4_code' => '33.74.10.1001',
            'village_name' => 'Tembalang',
            'district_name' => 'Tembalang',
            'city_name' => 'Kota Semarang',
            'province_name' => 'Jawa Tengah',
        ]);
        Region::create([
            'adm4_code' => '31.71.03.1001',
            'village_name' => 'Gambir',
            'district_name' => 'Gambir',
            'city_name' => 'Kota Jakarta Pusat',
            'province_name' => 'DKI Jakarta',
        ]);
        Region::create([
            'adm4_code' => '32.73.01.1001',
            'village_name' => 'Coblong',
            'district_name' => 'Coblong',
            'city_name' => 'Kota Bandung',
            'province_name' => 'Jawa Barat',
        ]);
    }

    public function test_comfort_profiles_has_default_region_code_column(): void
    {
        $this->assertTrue(Schema::hasColumn('comfort_profiles', 'default_region_code'));
    }

    public function test_guests_cannot_access_onboarding_page(): void
    {
        $this->get(route('onboarding.show'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_view_onboarding_quest_page(): void
    {
        $this->seedSampleRegions();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('onboarding.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('onboarding/comfort-quest')
                ->where('hasComfortProfile', false)
                ->has('regions', 3));
    }

    public function test_onboarding_saves_comfort_profile_and_default_region_then_planner_uses_it_with_override(): void
    {
        $this->seedSampleRegions();
        $user = User::factory()->create();

        // Dashboard reflects no comfort profile yet
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('hasComfortProfile', false));

        // Submit gamified onboarding quest with Gambir Jakarta Pusat as default region
        $this->actingAs($user)
            ->post(route('onboarding.store'), [
                'trigger_preferences' => ['heat_sensitive', 'rough_texture'],
                'fit_preferences' => ['loose', 'breathable_cut'],
                'avoided_fits' => ['fitted'],
                'breathability_preference' => 'high',
                'preferred_materials' => ['katun', 'linen'],
                'avoided_materials' => ['wol'],
                'preferred_colors' => ['Blue', 'Neutral'],
                'max_price' => 500000,
                'strict_price_filter' => true,
                'default_region_code' => '31.71.03.1001',
            ])
            ->assertRedirect(route('outfits.planner-v2'));

        $profile = $user->fresh()->comfortProfile;
        $this->assertNotNull($profile);
        $this->assertSame('31.71.03.1001', $profile->default_region_code);
        $this->assertSame(['cotton', 'linen'], $profile->preferred_materials);
        $this->assertSame(['wool'], $profile->avoided_materials);
        $this->assertSame(['fitted'], $profile->avoided_fits);

        // Partial update on /profile/comfort that omits default_region_code must preserve it
        $this->actingAs($user)
            ->put(route('comfort-profile.update'), [
                'trigger_preferences' => ['heat_sensitive'],
                'fit_preferences' => ['loose'],
            ])
            ->assertRedirect();
        $this->assertSame('31.71.03.1001', $user->fresh()->comfortProfile->default_region_code);

        // Planner V2 defaults to profile's default_region_code automatically
        $this->actingAs($user)
            ->get(route('outfits.planner-v2'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outfits/planner-v2')
                ->where('selectedRegionCode', '31.71.03.1001')
                ->where('profileDefaultRegionCode', '31.71.03.1001')
                ->where('hasComfortProfile', true));

        // Manual region override on planner V2 works without mutating saved default_region_code
        $this->actingAs($user)
            ->get(route('outfits.planner-v2', ['region_code' => '32.73.01.1001']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outfits/planner-v2')
                ->where('selectedRegionCode', '32.73.01.1001')
                ->where('profileDefaultRegionCode', '31.71.03.1001'));

        $this->assertSame('31.71.03.1001', $user->fresh()->comfortProfile->default_region_code);
    }

    public function test_onboarding_rejects_unknown_default_region_code(): void
    {
        $this->seedSampleRegions();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('onboarding.store'), [
                'trigger_preferences' => ['heat_sensitive'],
                'fit_preferences' => ['loose'],
                'default_region_code' => '99.99.99.9999',
            ])
            ->assertSessionHasErrors('default_region_code');
    }
}
