<?php

namespace Tests\Feature;

use App\Enums\FeedbackComfortStatus;
use App\Enums\FeedbackReasonTag;
use App\Models\ComfortProfile;
use App\Models\Feedback;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class UserDataCascadeDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_policies_prevent_idor_across_comfort_profile_outfit_and_feedback(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $profileA = ComfortProfile::create([
            'user_id' => $userA->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
        ]);

        $garment = Garment::first();
        $outfitA = Outfit::create([
            'user_id' => $userA->id,
            'activity' => 'campus_work',
            'selected_garment_ids' => [$garment->id],
            'recommendation_reasons' => ['Cocok'],
            'missing_data' => [],
        ]);

        $feedbackA = Feedback::create([
            'user_id' => $userA->id,
            'outfit_id' => $outfitA->id,
            'comfort_status' => FeedbackComfortStatus::Comfortable,
            'reason_tags' => [FeedbackReasonTag::Heat],
        ]);

        // Policy checks for ComfortProfile
        $this->assertTrue(Gate::forUser($userA)->allows('view', $profileA));
        $this->assertFalse(Gate::forUser($userB)->allows('view', $profileA));
        $this->assertTrue(Gate::forUser($userA)->allows('update', $profileA));
        $this->assertFalse(Gate::forUser($userB)->allows('update', $profileA));
        $this->assertTrue(Gate::forUser($userA)->allows('delete', $profileA));
        $this->assertFalse(Gate::forUser($userB)->allows('delete', $profileA));

        // Policy checks for Outfit
        $this->assertTrue(Gate::forUser($userA)->allows('view', $outfitA));
        $this->assertFalse(Gate::forUser($userB)->allows('view', $outfitA));
        $this->assertTrue(Gate::forUser($userA)->allows('delete', $outfitA));
        $this->assertFalse(Gate::forUser($userB)->allows('delete', $outfitA));

        // Policy checks for Feedback
        $this->assertTrue(Gate::forUser($userA)->allows('view', $feedbackA));
        $this->assertFalse(Gate::forUser($userB)->allows('view', $feedbackA));
        $this->assertTrue(Gate::forUser($userA)->allows('delete', $feedbackA));
        $this->assertFalse(Gate::forUser($userB)->allows('delete', $feedbackA));

        // Controller HTTP IDOR checks
        // User B cannot view Outfit A
        $response = $this->actingAs($userB)->get(route('outfits.show', $outfitA));
        $response->assertForbidden();

        // User B cannot delete Outfit A
        $response = $this->actingAs($userB)->delete(route('outfits.destroy', $outfitA));
        $response->assertForbidden();

        // User B cannot submit feedback for Outfit A
        $response = $this->actingAs($userB)->postJson(route('feedback.store'), [
            'outfit_id' => $outfitA->id,
            'comfort_status' => 'comfortable',
            'reason_tags' => ['heat'],
        ]);
        $response->assertStatus(403);

        // User B cannot delete Feedback A
        $response = $this->actingAs($userB)->deleteJson(route('feedback.destroy', $feedbackA));
        $response->assertForbidden();
    }

    public function test_user_deletion_cascades_and_leaves_zero_orphan_records(): void
    {
        $user = User::factory()->create();

        $profile = ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
        ]);

        $garment = Garment::first();
        $outfit1 = Outfit::create([
            'user_id' => $user->id,
            'activity' => 'campus_work',
            'selected_garment_ids' => [$garment->id],
            'recommendation_reasons' => ['Cocok'],
            'missing_data' => [],
        ]);

        $outfit2 = Outfit::create([
            'user_id' => $user->id,
            'activity' => 'casual_outdoor',
            'selected_garment_ids' => [$garment->id],
            'recommendation_reasons' => ['Nyaman'],
            'missing_data' => [],
        ]);

        $feedback1 = Feedback::create([
            'user_id' => $user->id,
            'outfit_id' => $outfit1->id,
            'comfort_status' => FeedbackComfortStatus::Comfortable,
            'reason_tags' => [FeedbackReasonTag::Heat],
        ]);

        $feedback2 = Feedback::create([
            'user_id' => $user->id,
            'outfit_id' => $outfit2->id,
            'comfort_status' => FeedbackComfortStatus::Uncomfortable,
            'reason_tags' => [FeedbackReasonTag::Friction],
        ]);

        $this->assertDatabaseHas('comfort_profiles', ['id' => $profile->id]);
        $this->assertDatabaseHas('outfits', ['id' => $outfit1->id]);
        $this->assertDatabaseHas('outfits', ['id' => $outfit2->id]);
        $this->assertDatabaseHas('feedback', ['id' => $feedback1->id]);
        $this->assertDatabaseHas('feedback', ['id' => $feedback2->id]);

        // Delete user (simulates account deletion / UU PDP Right to Erasure)
        $user->delete();

        // Assert all personal data rows are cascade-deleted with zero orphans
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('comfort_profiles', ['id' => $profile->id]);
        $this->assertDatabaseMissing('comfort_profiles', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('outfits', ['id' => $outfit1->id]);
        $this->assertDatabaseMissing('outfits', ['id' => $outfit2->id]);
        $this->assertDatabaseMissing('outfits', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('feedback', ['id' => $feedback1->id]);
        $this->assertDatabaseMissing('feedback', ['id' => $feedback2->id]);
        $this->assertDatabaseMissing('feedback', ['user_id' => $user->id]);

        $this->assertEquals(0, ComfortProfile::where('user_id', $user->id)->count());
        $this->assertEquals(0, Outfit::where('user_id', $user->id)->count());
        $this->assertEquals(0, Feedback::where('user_id', $user->id)->count());
    }

    public function test_outfit_deletion_cascades_feedback(): void
    {
        $user = User::factory()->create();
        $garment = Garment::first();

        $outfit = Outfit::create([
            'user_id' => $user->id,
            'activity' => 'campus_work',
            'selected_garment_ids' => [$garment->id],
            'recommendation_reasons' => ['Cocok'],
            'missing_data' => [],
        ]);

        $feedback = Feedback::create([
            'user_id' => $user->id,
            'outfit_id' => $outfit->id,
            'comfort_status' => FeedbackComfortStatus::Comfortable,
            'reason_tags' => [FeedbackReasonTag::Heat],
        ]);

        $outfit->delete();

        $this->assertDatabaseMissing('outfits', ['id' => $outfit->id]);
        $this->assertDatabaseMissing('feedback', ['id' => $feedback->id]);
    }
}
