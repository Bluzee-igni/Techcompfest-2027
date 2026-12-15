<?php

namespace Tests\Unit;

use App\Services\Normalization\PreferenceInterpretationService;
use Tests\TestCase;

class PreferenceTextNormalizerTest extends TestCase
{
    public function test_50_sentence_independent_benchmark_meets_prd_ai4_criteria(): void
    {
        $fixturePath = base_path('tests/Fixtures/preference_normalization_50.json');
        $this->assertFileExists($fixturePath);

        /** @var list<array<string, mixed>> $cases */
        $cases = json_decode((string) file_get_contents($fixturePath), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(50, $cases, 'PRD AI-4 requires exactly 50 evaluation sentences.');

        $categories = array_count_values(array_column($cases, 'category'));
        foreach (['formal', 'informal', 'singkatan', 'typo', 'sehari_hari', 'jawa'] as $requiredCat) {
            $this->assertArrayHasKey($requiredCat, $categories);
            $this->assertGreaterThanOrEqual(8, $categories[$requiredCat]);
        }

        $service = app(PreferenceInterpretationService::class);

        $clearTotal = 0;
        $clearExact = 0;
        $ambiguousTotal = 0;
        $ambiguousConfirmed = 0;
        $intentInversions = 0;
        $failures = [];

        foreach ($cases as $case) {
            $res = $service->interpret((string) $case['input']);
            $expected = $case['expected'];
            $expectConfirm = (bool) $case['expected_needs_confirmation'];

            // Check intent inversion: avoided_materials must never appear in preferred_materials & vice versa
            $expAvoidMat = $expected['avoided_materials'] ?? [];
            $expPrefMat = $expected['preferred_materials'] ?? [];
            if (! empty(array_intersect($expAvoidMat, $res['proposed_attributes']['preferred_materials']))) {
                $intentInversions++;
            }
            if (! empty(array_intersect($expPrefMat, $res['proposed_attributes']['avoided_materials']))) {
                $intentInversions++;
            }

            if ($expectConfirm) {
                $ambiguousTotal++;
                if ($res['needs_confirmation'] === true) {
                    $ambiguousConfirmed++;
                } else {
                    $failures[] = "{$case['id']} ({$case['category']}): expected needs_confirmation=true for '{$case['input']}'";
                }

                continue;
            }

            $clearTotal++;
            $allMatched = true;

            foreach (['trigger_preferences', 'fit_preferences', 'avoided_fits', 'preferred_materials', 'avoided_materials'] as $listAttr) {
                $expList = $expected[$listAttr] ?? [];
                $actList = $res['proposed_attributes'][$listAttr] ?? [];
                sort($expList);
                sort($actList);
                if ($expList !== $actList) {
                    $allMatched = false;
                    $failures[] = "{$case['id']} ({$case['category']}) {$listAttr}: expected ".json_encode($expList).' got '.json_encode($actList);
                }
            }

            $expBreath = $expected['breathability_preference'] ?? null;
            $actBreath = $res['proposed_attributes']['breathability_preference'] ?? null;
            if ($expBreath !== $actBreath) {
                $allMatched = false;
                $failures[] = "{$case['id']} ({$case['category']}) breathability_preference: expected ".json_encode($expBreath).' got '.json_encode($actBreath);
            }

            if ($res['needs_confirmation'] !== false) {
                $allMatched = false;
                $failures[] = "{$case['id']} ({$case['category']}): unexpected needs_confirmation=true";
            }

            if ($allMatched) {
                $clearExact++;
            }
        }

        $exactRate = $clearTotal > 0 ? (float) ($clearExact / $clearTotal) : 0.0;
        $ambigRecall = $ambiguousTotal > 0 ? (float) ($ambiguousConfirmed / $ambiguousTotal) : 0.0;

        $this->assertSame(0, $intentInversions, 'Intent inversion rate must be 0%.');
        $this->assertSame(1.0, $ambigRecall, 'Ambiguous/unrecognized cases must 100% request confirmation. Failures: '.implode('; ', $failures));
        $this->assertGreaterThanOrEqual(0.90, $exactRate, 'Exact extraction accuracy must be >= 90%. Failures: '.implode('; ', $failures));
    }

    public function test_empty_input_is_marked_unrecognized_and_requires_confirmation(): void
    {
        $service = app(PreferenceInterpretationService::class);
        $res = $service->interpret('   ');

        $this->assertSame('unrecognized', $res['interpretation_status']);
        $this->assertTrue($res['needs_confirmation']);
        $this->assertNotEmpty($res['unknown_segments']);
    }
}
