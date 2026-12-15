<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreferenceInterpretationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_interpret_endpoint(): void
    {
        $this->postJson('/profile/comfort/interpret', ['text' => 'nggak suka gerah'])
            ->assertUnauthorized();
    }

    public function test_interpret_endpoint_is_stateless_and_supports_confirm_before_save_flow(): void
    {
        $user = User::factory()->create();

        // 1. Interpret informal + Javanese preference text (must NOT persist to DB)
        $resp = $this->actingAs($user)
            ->postJson('/profile/comfort/interpret', [
                'text' => 'Ora seneng sumuk, ojo sing sesek, bahan sing adem',
            ])
            ->assertOk()
            ->assertJsonPath('interpretation_status', 'clear')
            ->assertJsonPath('needs_confirmation', false)
            ->assertJsonPath('proposed_attributes.trigger_preferences', ['heat_sensitive'])
            ->assertJsonPath('proposed_attributes.avoided_fits', ['fitted'])
            ->assertJsonPath('proposed_attributes.breathability_preference', 'high');

        // Stateless verification: ComfortProfile must NOT be created yet
        $this->assertSame(0, ComfortProfile::count());
        $this->assertNotEmpty($resp->json('evidence'));

        // 2. User confirms/corrects and saves via PUT /profile/comfort
        $proposed = $resp->json('proposed_attributes');
        $this->actingAs($user)
            ->put('/profile/comfort', [
                'trigger_preferences' => $proposed['trigger_preferences'],
                'fit_preferences' => ['loose'],
                'avoided_fits' => $proposed['avoided_fits'],
                'breathability_preference' => $proposed['breathability_preference'],
            ])
            ->assertRedirect();

        $profile = $user->fresh()->comfortProfile;
        $this->assertNotNull($profile);
        $this->assertSame(['heat_sensitive'], $profile->trigger_preferences);
        $this->assertSame(['fitted'], $profile->avoided_fits);
        $this->assertSame('high', $profile->breathability_preference);
    }

    public function test_interpret_endpoint_requests_confirmation_for_ambiguous_or_typo_material(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/profile/comfort/interpret', [
                'text' => 'jangan bahan polyestr',
            ])
            ->assertOk()
            ->assertJsonPath('needs_confirmation', true)
            ->assertJsonPath('proposed_attributes.avoided_materials', []);

        $this->actingAs($user)
            ->postJson('/profile/comfort/interpret', ['text' => ''])
            ->assertStatus(422);
    }
}
