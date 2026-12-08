<?php

namespace Tests\Unit;

use App\Services\Recommendation\OutfitHarmonyEvaluator;
use Tests\TestCase;

class OutfitHarmonyEvaluatorTest extends TestCase
{
    public function test_color_and_pattern_harmony_rewards_balanced_combos_and_penalizes_clashes(): void
    {
        $eval = new OutfitHarmonyEvaluator;

        // Neutral + single accent + solid + stripe => harmonious (+1.5 color + 1.0 pattern = +2.5)
        $harmonious = $eval->evaluate([
            ['color_family' => ['white'], 'pattern' => 'solid'],
            ['color_family' => ['blue'], 'pattern' => 'stripe'],
        ]);
        $this->assertSame(2.5, $harmonious['harmony_score']);
        $this->assertCount(2, $harmonious['reasons']);
        $this->assertEmpty($harmonious['warnings']);

        // 3 bright accents + 2 busy patterns => clash (-1.5 color - 1.5 pattern = -3.0)
        $clash = $eval->evaluate([
            ['color_family' => ['red'], 'pattern' => 'floral'],
            ['color_family' => ['green'], 'pattern' => 'plaid'],
            ['color_family' => ['purple'], 'pattern' => 'solid'],
        ]);
        $this->assertSame(-3.0, $clash['harmony_score']);
        $this->assertCount(2, $clash['warnings']);

        // Unknown pattern MUST NOT be penalized (neutral 0 for pattern)
        $unknownPattern = $eval->evaluate([
            ['color_family' => ['black'], 'pattern' => 'unknown'],
            ['color_family' => ['white'], 'pattern' => 'unknown'],
        ]);
        $this->assertSame(1.5, $unknownPattern['harmony_score']);
        $this->assertEmpty($unknownPattern['warnings']);
    }

    public function test_harmony_weight_bounds_are_strictly_subordinate_to_explicit_material_weights(): void
    {
        $harmonyMax = (float) config('recommendation.harmony_weights.color_harmony_bonus', 1.5)
            + (float) config('recommendation.harmony_weights.pattern_harmony_bonus', 1.0);
        $materialScale = (float) config('recommendation.experimental_weights.material_match_scale', 20.0);
        $layerBonus = (float) config('recommendation.experimental_weights.context_layering_bonus', 5.0);

        $this->assertLessThan($materialScale, $harmonyMax);
        $this->assertLessThan($layerBonus, $harmonyMax);
    }
}
