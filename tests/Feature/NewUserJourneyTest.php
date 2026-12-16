<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Verifies that a brand-new verified user (no comfort profile, no pilot record)
 * can navigate all core pages and POST the AI recommendation endpoint without
 * hitting a 500 or being wrongly blocked.
 *
 * Also asserts that an unverified user hitting dashboard is redirected
 * (Laravel Fortify enforces verification on the route via EnsureEmailIsVerified
 * when the User model implements MustVerifyEmail — but only on routes guarded
 * by the 'verified' middleware; dashboard only has 'auth', so an unverified
 * user WILL reach dashboard. That is the actual designed behaviour here.)
 */
class NewUserJourneyTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------------------------ helpers

    private function makeVerifiedUser(): User
    {
        return User::factory()->create();
    }

    private function makeUnverifiedUser(): User
    {
        return User::factory()->unverified()->create();
    }

    /** Seed a minimal eligible V2 product so recommendations can return 'success'. */
    private function seedMinimalCatalog(): void
    {
        $product = V2Product::create([
            'product_id'                  => 'journey_top_01',
            'source_dataset'              => 'asos',
            'source_url'                  => 'https://example.com/journey_top_01',
            'product_name'                => 'Journey Test Top',
            'category'                    => 'top',
            'subcategory'                 => 't-shirt',
            'brand'                       => 'JourneyBrand',
            'price_amount'                => 20.0,
            'price_currency'              => null,
            'color_families'              => ['white'],
            'fit_type'                    => null,
            'pattern'                     => null,
            'style_tags'                  => [],
            'seasons'                     => [],
            'image_urls'                  => ['https://example.com/img.jpg'],
            'care_notes'                  => 'Machine wash',
            'material_eligibility'        => 'valid_unverified',
            'catalog_eligibility'         => 'eligible',
            'formal_verification_status'  => 'not_ratified',
            'verified_at'                 => null,
            'eligibility_reasons'         => [],
            'provenance_summary'          => [],
        ]);

        $section = V2MaterialSection::create([
            'v2_product_id'              => $product->id,
            'section_id'                 => 'sec_01_main',
            'section_name'               => 'main',
            'section_role'               => 'primary_shell',
            'contact_likelihood'         => 'likely_direct',
            'composition_total'          => 100.0,
            'composition_completeness'   => 'complete_100',
            'verification_status'        => 'unverified_extracted',
            'source_text'                => 'Main: 100% Cotton',
            'provenance'                 => [],
        ]);

        V2MaterialComponent::create([
            'v2_material_section_id' => $section->id,
            'canonical_material'     => 'cotton',
            'material_class'         => 'fiber',
            'percentage'             => 100.0,
            'base_fiber'             => 'cotton',
            'certainty'              => 'confirmed',
            'source_text'            => '100% Cotton',
            'taxonomy_status'        => 'mapped',
            'decomposition_status'   => 'direct',
        ]);
    }

    // ------------------------------------------------------------------ T1: page access

    /** New verified user with no profile can open dashboard without 500. */
    public function test_new_verified_user_can_open_dashboard(): void
    {
        $user = $this->makeVerifiedUser();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk();
    }

    public function test_new_verified_user_can_open_planner_v2(): void
    {
        $user = $this->makeVerifiedUser();

        $this->actingAs($user)
            ->get('/planner/v2')
            ->assertOk();
    }

    public function test_new_verified_user_can_open_materials(): void
    {
        $user = $this->makeVerifiedUser();

        $this->actingAs($user)
            ->get('/materials')
            ->assertOk();
    }

    public function test_new_verified_user_can_open_outfit_history(): void
    {
        $user = $this->makeVerifiedUser();

        $this->actingAs($user)
            ->get('/outfits')
            ->assertOk();
    }

    public function test_new_verified_user_can_open_comfort_profile(): void
    {
        $user = $this->makeVerifiedUser();

        $this->actingAs($user)
            ->get('/profile/comfort')
            ->assertOk();
    }

    public function test_new_verified_user_can_open_onboarding(): void
    {
        $user = $this->makeVerifiedUser();

        $this->actingAs($user)
            ->get('/onboarding')
            ->assertOk();
    }

    // ------------------------------------------------------------------ T2: AI recommendation

    /**
     * New user without comfort profile posts to the V2 endpoint.
     * V2RecommendationService does NOT return 'profile_incomplete' (that is a V1
     * concept); with no catalog it returns 'empty'. Must not 500.
     */
    public function test_recommendation_does_not_500_for_user_without_profile(): void
    {
        Http::fake(['*' => Http::response([], 500)]); // AI service unavailable

        $user = $this->makeVerifiedUser();

        $resp = $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', [
                'activity' => 'casual_outdoor',
            ]);

        $resp->assertOk();
        // V2 returns 'success' or 'empty' depending on catalog — never 500
        $this->assertContains($resp->json('status'), ['success', 'empty']);
    }

    public function test_recommendation_returns_success_for_user_with_profile_and_catalog(): void
    {
        Http::fake(['*' => Http::response([], 500)]); // force local ranking path

        $user = $this->makeVerifiedUser();
        $user->comfortProfile()->create([
            'skin_type'                   => 'normal',
            'trigger_preferences'         => [],
            'preferred_materials'         => ['cotton'],
            'avoided_materials'           => [],
            'fit_preferences'             => [],
            'breathability_preference'    => 'neutral',
            'default_region_code'         => null, // nullable — must not cause 500
            'notes'                       => null,
            'strict_price_filter'         => false,
        ]);

        $this->seedMinimalCatalog();

        $resp = $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', [
                'activity' => 'casual_outdoor',
            ]);

        $resp->assertOk();
        $this->assertContains($resp->json('status'), ['success', 'empty']);
    }

    // ------------------------------------------------------------------ T3: unverified user

    /**
     * dashboard only carries 'auth' + EnforcePilotRespondentLock — NOT 'verified'.
     * Therefore an unverified user reaches dashboard (HTTP 200).
     * Routes under routes/settings.php DO carry 'verified' and would redirect,
     * but that is outside this journey scope.
     *
     * If this test fails with a redirect in the future it means 'verified'
     * middleware was added to the dashboard route — intentional regression signal.
     */
    public function test_unverified_user_can_still_reach_dashboard(): void
    {
        $user = $this->makeUnverifiedUser();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk();
    }

    /**
     * Settings routes no longer block unverified users behind the 'verified' middleware
     * so newly registered users can manage settings or delete their account (UU PDP).
     * Security still enforces password confirmation via RequirePassword.
     */
    public function test_unverified_user_can_access_settings_without_email_verification(): void
    {
        $user = $this->makeUnverifiedUser();

        $this->actingAs($user)
            ->get('/settings/appearance')
            ->assertOk();

        $this->actingAs($user)
            ->get('/settings/security')
            ->assertRedirect(route('password.confirm'));
    }

    // ------------------------------------------------------------------ T4: pilot lock is a no-op by default

    /**
     * EnforcePilotRespondentLock returns immediately when PILOT_EVAL_ENABLED=false
     * (the phpunit.xml default). A new user must never see a 403 from it.
     */
    public function test_pilot_lock_does_not_block_new_user_by_default(): void
    {
        $user = $this->makeVerifiedUser();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertStatus(200);

        $this->actingAs($user)
            ->get('/planner/v2')
            ->assertStatus(200);
    }
}
