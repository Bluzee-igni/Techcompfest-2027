<?php

namespace Tests\Unit;

use App\Models\ComfortProfile;
use App\Models\User;
use App\Models\UserAdaptiveWeight;
use App\Services\Recommendation\PreferenceAdaptationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreferenceAdaptationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_bounded_weights_repeated_rejection_escalation_and_positive_recovery(): void
    {
        $service = app(PreferenceAdaptationService::class);
        $user = User::factory()->create();

        $snapshot = [
            'color_families' => ['red'],
            'canonical_materials' => ['linen'],
            'pattern' => 'unknown', // must be ignored!
        ];

        // 1st rejection -> mild -0.50 (never permanent block)
        $service->recordInteraction($user, [
            'interaction_type' => 'rejected',
            'item_identifier' => 'p_1',
            'attribute_snapshot' => $snapshot,
        ]);
        $w1 = UserAdaptiveWeight::where('user_id', $user->id)->where('attribute_value', 'red')->firstOrFail();
        $this->assertSame(-0.5, $w1->weight);
        $this->assertSame(1, $w1->consecutive_negative_count);
        $this->assertNull(UserAdaptiveWeight::where('user_id', $user->id)->where('attribute_value', 'unknown')->first());

        // 2nd rejection -> -1.00
        $service->recordInteraction($user, [
            'interaction_type' => 'rejected',
            'item_identifier' => 'p_1',
            'attribute_snapshot' => $snapshot,
        ]);
        $this->assertSame(-1.0, $w1->fresh()->weight);

        // 3rd consecutive rejection -> escalates by -1.00 -> -2.00
        $service->recordInteraction($user, [
            'interaction_type' => 'rejected',
            'item_identifier' => 'p_1',
            'attribute_snapshot' => $snapshot,
        ]);
        $this->assertSame(-2.0, $w1->fresh()->weight);
        $this->assertSame(3, $w1->fresh()->consecutive_negative_count);

        // Stress test: 20 more rejections -> strictly clamped at -3.00
        for ($i = 0; $i < 20; $i++) {
            $service->recordInteraction($user, [
                'interaction_type' => 'disliked',
                'item_identifier' => 'p_1',
                'attribute_snapshot' => $snapshot,
            ]);
        }
        $this->assertSame(-3.0, $w1->fresh()->weight);

        // Positive recovery after repeated rejections: resets consecutive_negative_count and moves up cleanly
        $service->recordInteraction($user, [
            'interaction_type' => 'liked',
            'item_identifier' => 'p_1',
            'attribute_snapshot' => $snapshot,
        ]);
        $recovered = $w1->fresh();
        $this->assertSame(0, $recovered->consecutive_negative_count);
        $this->assertSame(-2.25, $recovered->weight);
    }

    public function test_replaced_event_penalizes_source_and_rewards_replacement_item(): void
    {
        $service = app(PreferenceAdaptationService::class);
        $user = User::factory()->create();

        $res = $service->recordInteraction($user, [
            'interaction_type' => 'replaced',
            'item_identifier' => 'p_old',
            'replacement_item_identifier' => 'p_new',
            'attribute_snapshot' => ['color_families' => ['yellow']],
            'replacement_attribute_snapshot' => ['color_families' => ['blue']],
        ]);

        $this->assertSame('p_old', $res['interaction']->item_identifier);
        $this->assertSame('p_new', $res['interaction']->replacement_item_identifier);

        $oldW = UserAdaptiveWeight::where('user_id', $user->id)->where('attribute_value', 'yellow')->firstOrFail();
        $newW = UserAdaptiveWeight::where('user_id', $user->id)->where('attribute_value', 'blue')->firstOrFail();
        $this->assertSame(-0.5, $oldW->weight);
        $this->assertSame(0.5, $newW->weight);
    }

    public function test_explicit_preferences_override_conflicting_negative_adaptive_weights_and_never_mutate_profile(): void
    {
        $service = app(PreferenceAdaptationService::class);
        $user = User::factory()->create();

        $profile = ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'preferred_materials' => ['cotton'],
            'avoided_materials' => ['wool'],
            'preferred_colors' => ['blue'],
        ]);

        // Reject cotton + blue 5 times
        for ($i = 0; $i < 5; $i++) {
            $service->recordInteraction($user, [
                'interaction_type' => 'rejected',
                'item_identifier' => 'p_cotton_blue',
                'attribute_snapshot' => [
                    'canonical_materials' => ['cotton'],
                    'color_families' => ['blue'],
                    'fit_type' => 'regular',
                ],
            ]);
        }

        // Hard filter & explicit profile MUST remain completely untouched
        $freshProfile = $profile->fresh();
        $this->assertSame(['wool'], $freshProfile->avoided_materials);
        $this->assertSame(['cotton'], $freshProfile->preferred_materials);

        // Scoring must ignore negative adaptive weights on explicitly preferred cotton & blue,
        // while keeping bounded penalty only on non-explicit 'regular' fit
        $weightMap = $service->loadUserWeightMap($user);
        $scored = $service->scoreProduct([
            'material' => ['cotton'],
            'color_family' => ['blue'],
            'fit_type' => 'regular',
        ], $freshProfile, $weightMap);

        $signalTypes = array_column($scored['signals'], 'attribute_type');
        $this->assertNotContains('material', $signalTypes);
        $this->assertNotContains('color_family', $signalTypes);
        $this->assertContains('fit_type', $signalTypes);
        $this->assertGreaterThanOrEqual(-3.0, $scored['score']);
        $this->assertLessThanOrEqual(3.0, $scored['score']);
    }
}
