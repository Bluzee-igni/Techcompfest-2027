<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComfortProfilePartialUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_comfort_profile_update_preserves_omitted_fields_and_safety_flags(): void
    {
        $user = User::factory()->create();

        // 1. Initial full save with safety flags, price, colors, avoided_fits, and breathability_preference
        $this->actingAs($user)->put('/profile/comfort', [
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'avoided_fits' => ['fitted'],
            'breathability_preference' => 'high',
            'preferred_materials' => ['katun'],
            'avoided_materials' => ['wol'],
            'preferred_colors' => ['Blue', 'White'],
            'max_price' => 45.50,
            'strict_price_filter' => true,
            'strict_exclude_all_layers' => true,
            'notes' => 'Catatan awal',
        ])->assertRedirect();

        $profile = $user->fresh()->comfortProfile;
        $this->assertNotNull($profile);
        $this->assertTrue($profile->strict_exclude_all_layers);
        $this->assertTrue($profile->strict_price_filter);
        $this->assertSame(45.5, $profile->max_price);
        $this->assertSame(['blue', 'white'], $profile->preferred_colors);
        $this->assertSame(['fitted'], $profile->avoided_fits);
        $this->assertSame('high', $profile->breathability_preference);

        // 2. Partial update mimicking comfort-profile/edit.tsx (omits colors, price, strict flags, avoided_fits, breathability)
        $this->actingAs($user)->put('/profile/comfort', [
            'trigger_preferences' => ['heat_sensitive', 'rough_texture'],
            'fit_preferences' => ['loose'],
            'preferred_materials' => ['katun'],
            'avoided_materials' => ['wol', 'nilon'],
        ])->assertRedirect();

        $updated = $user->fresh()->comfortProfile;
        $this->assertSame(['heat_sensitive', 'rough_texture'], $updated->trigger_preferences);
        $this->assertSame(['wool', 'nylon'], $updated->avoided_materials);
        // Must NOT be silently wiped!
        $this->assertTrue($updated->strict_exclude_all_layers);
        $this->assertTrue($updated->strict_price_filter);
        $this->assertSame(45.5, $updated->max_price);
        $this->assertSame(['blue', 'white'], $updated->preferred_colors);
        $this->assertSame(['fitted'], $updated->avoided_fits);
        $this->assertSame('high', $updated->breathability_preference);
        $this->assertSame('Catatan awal', $updated->notes);
    }

    public function test_explicit_clearing_of_optional_fields_still_works(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile/comfort', [
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'avoided_fits' => ['fitted'],
            'breathability_preference' => 'high',
            'strict_exclude_all_layers' => true,
            'max_price' => 30.0,
        ])->assertRedirect();

        $this->actingAs($user)->put('/profile/comfort', [
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'avoided_fits' => [],
            'breathability_preference' => null,
            'strict_exclude_all_layers' => false,
            'max_price' => null,
        ])->assertRedirect();

        $updated = $user->fresh()->comfortProfile;
        $this->assertSame([], $updated->avoided_fits);
        $this->assertNull($updated->breathability_preference);
        $this->assertFalse($updated->strict_exclude_all_layers);
        $this->assertNull($updated->max_price);
    }
}
