<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\RecommendationInteraction;
use App\Models\Region;
use App\Models\User;
use App\Models\UserAdaptiveWeight;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Models\WeatherSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use PDO;
use Tests\TestCase;

class PilotEvaluationHarnessTest extends TestCase
{
    use RefreshDatabase;

    private string $tempOutputDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempOutputDir = '/var/tmp/phpunit_pilot_eval_'.uniqid('', true);
        config([
            'recommendation.pilot_eval.output_dir' => $this->tempOutputDir,
            'recommendation.pilot_eval.study_phase' => 'dry_run',
            'recommendation.pilot_eval.facilitator_emails' => ['pilot@eval.local'],
        ]);
    }

    protected function tearDown(): void
    {
        $this->deleteDirRecursive($this->tempOutputDir);
        parent::tearDown();
    }

    private function deleteDirRecursive(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir.'/'.$entry;
            if (is_dir($path)) {
                $this->deleteDirRecursive($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    public function test_pilot_endpoints_return_404_when_feature_flag_is_disabled(): void
    {
        config(['recommendation.pilot_eval.enabled' => false]);
        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);

        $this->actingAs($facilitator)->get('/internal/pilot-eval/facilitator')->assertStatus(404);
        $this->actingAs($facilitator)->get('/internal/pilot-eval/respondent')->assertStatus(404);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [])->assertStatus(404);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/lock', [])->assertStatus(404);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/unlock', [])->assertStatus(404);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/step-draft', [])->assertStatus(404);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/recommend', [])->assertStatus(404);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/interact', [])->assertStatus(404);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/responses', [])->assertStatus(404);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/reset-adaptive')->assertStatus(404);
        $this->actingAs($facilitator)->getJson('/internal/pilot-eval/facilitator-state')->assertStatus(404);
    }

    public function test_pilot_endpoints_enforce_auth_and_facilitator_email_allowlist(): void
    {
        config(['recommendation.pilot_eval.enabled' => true]);

        // Unauthenticated requests are blocked
        $this->get('/internal/pilot-eval/facilitator')->assertRedirect();
        $this->getJson('/internal/pilot-eval/facilitator-state')->assertStatus(401);

        // Authenticated non-facilitator gets 403 on all endpoints
        $nonFacilitator = User::factory()->create(['email' => 'regular.user@example.com']);
        $this->actingAs($nonFacilitator)->get('/internal/pilot-eval/facilitator')->assertStatus(403);
        $this->actingAs($nonFacilitator)->get('/internal/pilot-eval/respondent')->assertStatus(403);
        $this->actingAs($nonFacilitator)->postJson('/internal/pilot-eval/session', [])->assertStatus(403);
        $this->actingAs($nonFacilitator)->postJson('/internal/pilot-eval/lock', [])->assertStatus(403);
        $this->actingAs($nonFacilitator)->postJson('/internal/pilot-eval/unlock', [])->assertStatus(403);
        $this->actingAs($nonFacilitator)->postJson('/internal/pilot-eval/step-draft', [])->assertStatus(403);
        $this->actingAs($nonFacilitator)->postJson('/internal/pilot-eval/recommend', [])->assertStatus(403);
        $this->actingAs($nonFacilitator)->postJson('/internal/pilot-eval/interact', [])->assertStatus(403);
        $this->actingAs($nonFacilitator)->postJson('/internal/pilot-eval/responses', [])->assertStatus(403);
        $this->actingAs($nonFacilitator)->postJson('/internal/pilot-eval/reset-adaptive')->assertStatus(403);
        $this->actingAs($nonFacilitator)->getJson('/internal/pilot-eval/facilitator-state')->assertStatus(403);

        // Allowlisted facilitator can access both views with no-store headers
        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);
        $facResp = $this->actingAs($facilitator)->get('/internal/pilot-eval/facilitator')->assertStatus(200);
        $this->assertStringContainsString('no-store', (string) $facResp->headers->get('Cache-Control'));

        $respResp = $this->actingAs($facilitator)->get('/internal/pilot-eval/respondent')->assertStatus(200);
        $this->assertStringContainsString('no-store', (string) $respResp->headers->get('Cache-Control'));
    }

    public function test_f1_facilitator_lock_blocks_back_direct_url_api_and_main_app_routes_until_pin_unlock(): void
    {
        config(['recommendation.pilot_eval.enabled' => true]);
        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);

        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
            'respondent_id' => 'LOCK_R01',
            'presentation_order' => 'A->B',
            'mode_a_variant' => 'baseline_weather_activity',
        ])->assertStatus(200);

        // Lock for respondent handoff with PIN
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/lock', [
            'unlock_pin' => '9482',
        ])->assertStatus(200)->assertJson(['status' => 'locked']);

        // While locked: facilitator page returns 403, no-store, and ZERO blinding leaks
        $lockedFacResp = $this->actingAs($facilitator)->get('/internal/pilot-eval/facilitator')->assertStatus(403);
        $this->assertStringContainsString('no-store', (string) $lockedFacResp->headers->get('Cache-Control'));
        $lockedHtml = (string) $lockedFacResp->getContent();
        foreach (['baseline_weather_activity', 'baseline', 'mode_map', 'mapped_system_variant', 'evaluation_mode'] as $token) {
            $this->assertStringNotContainsStringIgnoringCase($token, $lockedHtml);
        }
        $this->assertDoesNotMatchRegularExpression('/\bcomplete\b/i', $lockedHtml);

        // While locked: facilitator APIs & main app routes return 403
        $this->actingAs($facilitator)->getJson('/internal/pilot-eval/facilitator-state')->assertStatus(403);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [])->assertStatus(403);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/reset-adaptive')->assertStatus(403);
        $this->actingAs($facilitator)->getJson('/profile/comfort/adaptive-weights')->assertStatus(403);
        $this->actingAs($facilitator)->get('/planner/v2')->assertStatus(403);

        // While locked: respondent page remains accessible (200)
        $this->actingAs($facilitator)->get('/internal/pilot-eval/respondent')->assertStatus(200);

        // Wrong PIN fails with 403 and keeps lock active
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/unlock', [
            'unlock_pin' => '0000',
        ])->assertStatus(403);
        $this->actingAs($facilitator)->getJson('/internal/pilot-eval/facilitator-state')->assertStatus(403);

        // Correct PIN unlocks facilitator controls
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/unlock', [
            'unlock_pin' => '9482',
        ])->assertStatus(200)->assertJson(['status' => 'unlocked']);

        $this->actingAs($facilitator)->get('/internal/pilot-eval/facilitator')->assertStatus(200);
        $this->actingAs($facilitator)->getJson('/internal/pilot-eval/facilitator-state')->assertStatus(200);
    }

    public function test_prepare_pilot_eval_db_command_refuses_unsafe_paths_and_creates_isolated_sqlite(): void
    {
        // Missing --confirm-path
        $this->assertNotSame(0, Artisan::call('pilot:prepare-db', [
            '--db' => '/var/tmp/should_not_create.sqlite',
        ]));

        // Mismatched --confirm-path
        $this->assertNotSame(0, Artisan::call('pilot:prepare-db', [
            '--db' => '/var/tmp/should_not_create.sqlite',
            '--confirm-path' => '/var/tmp/other.sqlite',
        ]));

        // Refuses database/ directory (direct and traversal)
        $unsafeDirect = database_path('pilot_forbidden.sqlite');
        $this->assertNotSame(0, Artisan::call('pilot:prepare-db', [
            '--db' => $unsafeDirect,
            '--confirm-path' => $unsafeDirect,
            '--skip-catalog' => true,
        ]));
        $this->assertFileDoesNotExist($unsafeDirect);

        $unsafeTraversal = database_path('..').'/database/pilot_traversal.sqlite';
        $this->assertNotSame(0, Artisan::call('pilot:prepare-db', [
            '--db' => $unsafeTraversal,
            '--confirm-path' => $unsafeTraversal,
            '--skip-catalog' => true,
        ]));
        $this->assertFileDoesNotExist(database_path('pilot_traversal.sqlite'));

        // Valid isolated path succeeds and seeds facilitator + regions + 3 deterministic weather snapshots
        $isoPath = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'phpunit_pilot_iso_'.uniqid('', true).'.sqlite';
        try {
            $exit = Artisan::call('pilot:prepare-db', [
                '--db' => $isoPath,
                '--confirm-path' => $isoPath,
                '--skip-catalog' => true,
                '--password' => 'PilotSecret123!',
            ]);
            $this->assertSame(0, $exit, Artisan::output());
            $this->assertFileExists($isoPath);

            $pdo = new PDO('sqlite:'.$isoPath);
            $userEmail = $pdo->query("SELECT email FROM users WHERE email = 'pilot@eval.local'")->fetchColumn();
            $this->assertSame('pilot@eval.local', $userEmail);

            $snapshots = $pdo->query('SELECT region_code, temperature, humidity, weather_desc, raw_payload FROM weather_snapshots')->fetchAll(PDO::FETCH_ASSOC);
            $this->assertCount(3, $snapshots);
            $byRegion = [];
            foreach ($snapshots as $row) {
                $byRegion[$row['region_code']] = $row;
                $payload = json_decode((string) $row['raw_payload'], true);
                $this->assertTrue($payload['pilot_deterministic'] ?? false);
                $this->assertArrayNotHasKey('notice', $payload);
            }
            $this->assertArrayHasKey('33.74.10.1001', $byRegion);
            $this->assertArrayHasKey('32.71.01.1001', $byRegion);
            $this->assertArrayHasKey('32.73.01.1001', $byRegion);
        } finally {
            @unlink($isoPath);
        }
    }

    public function test_f4_consent_refusal_and_under_18_requires_facilitator_verification(): void
    {
        config(['recommendation.pilot_eval.enabled' => true]);
        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);

        // 1. Consent = Tidak stops immediately without collecting answers
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
            'respondent_id' => 'DRY_REFUSE',
            'presentation_order' => 'A->B',
            'mode_a_variant' => 'baseline_weather_activity',
        ])->assertStatus(200);

        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/responses', [
            'consent_given' => 'Tidak',
        ])->assertStatus(200)
            ->assertJson([
                'status' => 'terminated_without_collection',
                'reason' => 'consent_refused_terminated_immediately',
                'respondent_id' => 'DRY_REFUSE',
            ]);

        // 2. Under-18 WITHOUT facilitator pre-verification stops immediately (respondent cannot self-approve)
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
            'respondent_id' => 'DRY_U18_NO',
            'presentation_order' => 'B->A',
            'mode_a_variant' => 'complete',
            'under_18_guardian_verified' => false,
        ])->assertStatus(200);

        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/responses', [
            'consent_given' => 'Ya',
            'age_group' => '15_17',
            'guardian_or_school_consent' => 'Ya', // Self-claim ignored by server!
        ])->assertStatus(200)
            ->assertJson([
                'status' => 'terminated_without_collection',
                'reason' => 'under_18_missing_facilitator_verified_guardian_consent',
                'respondent_id' => 'DRY_U18_NO',
            ]);

        // 3. Facilitator pre-verification requires non-empty guardian_consent_ref
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
            'respondent_id' => 'DRY_U18_BADREF',
            'presentation_order' => 'A->B',
            'mode_a_variant' => 'complete',
            'under_18_guardian_verified' => true,
        ])->assertStatus(422);

        // 4. Under-18 WITH facilitator pre-verification + form reference proceeds cleanly
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
            'respondent_id' => 'DRY_U18_YES',
            'presentation_order' => 'A->B',
            'mode_a_variant' => 'complete',
            'under_18_guardian_verified' => true,
            'guardian_consent_ref' => 'FORM-WALI-01',
        ])->assertStatus(200);

        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/responses', [
            'consent_given' => 'Ya',
            'age_group' => '15_17',
            'evaluations' => [[
                'scenario_id' => 'S1',
                'shown_mode' => 'Mode A',
                'q1_relevance' => 4,
                'q2_expected_comfort' => 4,
                'q3_activity_weather_fit' => 5,
                'q4_explanation_clarity' => 4,
                'q5_control_ease' => 4,
                'q6_personalization' => 4,
                'recommendations_viewed_count' => 3,
                'did_select_outfit' => true,
            ]],
            'pref_more_relevant_shown' => 'Mode A',
            'pref_more_helpful_shown' => 'Mode A',
        ])->assertStatus(201)->assertJson(['status' => 'saved', 'rows_recorded' => 1]);

        $masterContent = (string) file_get_contents($this->tempOutputDir.'/dry_run/facilitator_master.csv');
        $this->assertStringContainsString('consent_refused_terminated_immediately', $masterContent);
        $this->assertStringContainsString('under_18_missing_facilitator_verified_guardian_consent', $masterContent);
        $this->assertStringContainsString('under_18_facilitator_verified_ref=FORM-WALI-01', $masterContent);
    }

    public function test_f2_f3_f5_f7_f8_draft_recovery_idempotency_s3_isolation_phase_separation_and_csv_sanitization(): void
    {
        config([
            'recommendation.pilot_eval.enabled' => true,
            'recommendation.pilot_eval.study_phase' => 'pilot',
        ]);
        Http::fake(['*' => Http::response([], 500)]);
        $this->seedPilotFixtures();
        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);

        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
            'respondent_id' => 'PILOT_ISO_01',
            'presentation_order' => 'A->B',
            'mode_a_variant' => 'complete',
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'avoided_fits' => ['fitted'],
            'preferred_materials' => ['cotton'],
            'avoided_materials' => ['wool'],
        ])->assertStatus(200);

        $evalUserId = (int) session('pilot_eval_session.evaluation_user_id');
        $this->assertGreaterThan(0, $evalUserId);
        $this->assertNotSame($facilitator->id, $evalUserId);

        // F3: S1 interaction MUST NOT mutate user_adaptive_weights (neither evaluation user nor facilitator)
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/interact', [
            'scenario_id' => 'S1',
            'shown_mode' => 'Mode A',
            'interaction_type' => 'liked',
            'item_identifier' => 'TOP_COT_1',
            'attribute_snapshot' => ['material' => ['cotton'], 'color' => ['navy'], 'fit_type' => 'loose'],
        ])->assertStatus(201);
        $this->assertSame(0, UserAdaptiveWeight::where('user_id', $evalUserId)->count());
        $this->assertSame(0, UserAdaptiveWeight::where('user_id', $facilitator->id)->count());

        // F2: Incremental step draft survives browser refresh
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/step-draft', [
            'consent_given' => 'Ya',
            'age_group' => '18_20',
            'current_step_index' => 1,
            'evaluations' => [[
                'scenario_id' => 'S1',
                'shown_mode' => 'Mode A',
                'q1_relevance' => 4,
                'q2_expected_comfort' => 4,
                'q3_activity_weather_fit' => 5,
                'q4_explanation_clarity' => 4,
                'q5_control_ease' => 4,
                'q6_personalization' => 4,
                'recommendations_viewed_count' => 3,
                'did_select_outfit' => true,
            ]],
        ])->assertStatus(200)->assertJson(['status' => 'draft_saved', 'current_step_index' => 1]);

        $refreshedHtml = (string) $this->actingAs($facilitator)
            ->get('/internal/pilot-eval/respondent')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('"current_step_index":1', $refreshedHtml);

        // F3: S3 Mode A runs Round 1 -> liked -> Round 2 (completed = TRUE),
        // then S3 Mode B starts Round 1 (auto-resets Mode A weights!) and skips Round 2 (completed = FALSE)
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/recommend', [
            'scenario_id' => 'S3', 'shown_mode' => 'Mode A', 'round' => 1,
        ])->assertStatus(200);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/interact', [
            'scenario_id' => 'S3', 'shown_mode' => 'Mode A', 'interaction_type' => 'liked',
            'item_identifier' => 'TOP_COT_1',
            'attribute_snapshot' => ['material' => ['cotton'], 'color' => ['navy'], 'fit_type' => 'loose'],
        ])->assertStatus(201);
        $this->assertGreaterThan(0, UserAdaptiveWeight::where('user_id', $evalUserId)->count());
        $this->assertSame(0, UserAdaptiveWeight::where('user_id', $facilitator->id)->count());
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/recommend', [
            'scenario_id' => 'S3', 'shown_mode' => 'Mode A', 'round' => 2,
        ])->assertStatus(200);

        // Entering S3 Mode B Round 1 automatically resets Mode A adaptive weights on the evaluation user!
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/recommend', [
            'scenario_id' => 'S3', 'shown_mode' => 'Mode B', 'round' => 1,
        ])->assertStatus(200);
        $this->assertSame(0, UserAdaptiveWeight::where('user_id', $evalUserId)->count());
        $this->assertSame(0, UserAdaptiveWeight::where('user_id', $facilitator->id)->count());

        // F5: recommendations_viewed_count = 0 must be rejected (422)
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/responses', [
            'consent_given' => 'Ya',
            'age_group' => '18_20',
            'evaluations' => [[
                'scenario_id' => 'S3', 'shown_mode' => 'Mode A',
                'q1_relevance' => 4, 'q2_expected_comfort' => 4, 'q3_activity_weather_fit' => 4,
                'q4_explanation_clarity' => 4, 'q5_control_ease' => 4, 'q6_personalization' => 4,
                'recommendations_viewed_count' => 0,
            ]],
        ])->assertStatus(422);

        // Valid submission with F8 CSV formula-injection payloads
        $validPayload = [
            'consent_given' => 'Ya',
            'age_group' => '18_20',
            'evaluations' => [
                [
                    'scenario_id' => 'S3', 'shown_mode' => 'Mode A',
                    'q1_relevance' => 5, 'q2_expected_comfort' => 4, 'q3_activity_weather_fit' => 4,
                    'q4_explanation_clarity' => 5, 'q5_control_ease' => 5, 'q6_personalization' => 5,
                    'recommendations_viewed_count' => 3, 'did_select_outfit' => true,
                ],
                [
                    'scenario_id' => 'S3', 'shown_mode' => 'Mode B',
                    'q1_relevance' => 3, 'q2_expected_comfort' => 3, 'q3_activity_weather_fit' => 3,
                    'q4_explanation_clarity' => 3, 'q5_control_ease' => 3, 'q6_personalization' => 3,
                    'recommendations_viewed_count' => 3, 'did_select_outfit' => false,
                ],
            ],
            'pref_more_relevant_shown' => 'Mode A',
            'pref_more_helpful_shown' => 'Mode A',
            'main_reason' => '=CMD|calc',
            'improvement_suggestion' => '+SUM(A1:A2)',
        ];

        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/responses', $validPayload)
            ->assertStatus(201)
            ->assertJson(['status' => 'saved', 'rows_recorded' => 2]);

        // F2: Second submit for same respondent MUST return 409 and write ZERO duplicates
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/responses', $validPayload)
            ->assertStatus(409)
            ->assertJson(['status' => 'already_submitted']);

        // F7: Phase isolation — written strictly under /pilot/, NOT /dry_run/
        $pilotMaster = $this->tempOutputDir.'/pilot/facilitator_master.csv';
        $pilotResp = $this->tempOutputDir.'/pilot/respondent_responses.csv';
        $this->assertFileExists($pilotMaster);
        $this->assertFileExists($pilotResp);
        $this->assertFileDoesNotExist($this->tempOutputDir.'/dry_run/facilitator_master.csv');

        $rows = array_map('str_getcsv', file($pilotMaster, FILE_IGNORE_NEW_LINES) ?: []);
        $this->assertCount(3, $rows); // 1 header + 2 rows (no duplicates!)
        $h = $rows[0];
        $rowA = array_combine($h, $rows[1]);
        $rowB = array_combine($h, $rows[2]);

        // F3: Mode A completed S3 (TRUE), Mode B did NOT run Round 2 (FALSE)
        $this->assertSame('TRUE', $rowA['s3_adaptive_iteration_completed']);
        $this->assertSame('FALSE', $rowB['s3_adaptive_iteration_completed']);

        // F8: Spreadsheet formula characters neutralized with leading quote
        $this->assertSame("'=CMD|calc", $rowB['main_reason']);
        $this->assertSame("'+SUM(A1:A2)", $rowB['improvement_suggestion']);
    }

    public function test_end_to_end_synthetic_dry_run_both_orders_zero_blinding_leak_and_csv_reconciliation(): void
    {
        config([
            'recommendation.pilot_eval.enabled' => true,
            'recommendation.pilot_eval.study_phase' => 'dry_run',
        ]);

        // Prove ZERO external BMKG HTTP calls are made
        Http::fake(['*' => Http::response(['error' => 'network disabled'], 500)]);

        $this->seedPilotFixtures();
        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);

        $templatePath = base_path('tests/Fixtures/human_user_evaluation_template.csv');
        $templateContentBefore = file_get_contents($templatePath);

        $runs = [
            [
                'respondent_id' => 'DRY_R01',
                'presentation_order' => 'A->B',
                'mode_a_variant' => 'baseline_weather_activity',
                'modes' => ['Mode A', 'Mode B'],
                'pref_relevant' => 'Mode B', // maps to complete
                'pref_helpful' => 'Mode B',
            ],
            [
                'respondent_id' => 'DRY_R02',
                'presentation_order' => 'B->A',
                'mode_a_variant' => 'complete',
                'modes' => ['Mode B', 'Mode A'],
                'pref_relevant' => 'Mode A', // maps to complete
                'pref_helpful' => 'Sama saja',
            ],
        ];

        $forbiddenBlindingTokens = [
            'baseline_weather_activity',
            'baseline',
            'complete',
            'mapped_system_variant',
            'mode_map',
            'evaluation_mode',
        ];

        foreach ($runs as $run) {
            // Facilitator configures session with identical comfort profile for both modes
            $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
                'respondent_id' => $run['respondent_id'],
                'presentation_order' => $run['presentation_order'],
                'mode_a_variant' => $run['mode_a_variant'],
                'trigger_preferences' => ['heat_sensitive', 'rough_texture'],
                'fit_preferences' => ['loose', 'breathable_cut'],
                'avoided_fits' => ['fitted'],
                'breathability_preference' => 'high',
                'preferred_materials' => ['cotton', 'linen'],
                'avoided_materials' => ['wool'],
                'preferred_colors' => ['navy', 'white'],
                'strict_exclude_all_layers' => true,
            ])->assertStatus(200);

            // Lock session before respondent handoff
            $this->actingAs($facilitator)->postJson('/internal/pilot-eval/lock', [
                'unlock_pin' => '7319',
            ])->assertStatus(200);

            // Assert Respondent HTML view has ZERO blinding leakage
            $respondentHtml = $this->actingAs($facilitator)
                ->get('/internal/pilot-eval/respondent')
                ->assertStatus(200)
                ->getContent();
            foreach ($forbiddenBlindingTokens as $token) {
                $this->assertStringNotContainsStringIgnoringCase(
                    $token,
                    (string) $respondentHtml,
                    "Blinding leak detected in respondent HTML for token '{$token}'."
                );
            }

            $evaluations = [];

            // S1 (hot_humid) & S2 (rainy)
            foreach (['S1' => 'hot_humid', 'S2' => 'rainy'] as $scId => $expectedWeatherTag) {
                foreach ($run['modes'] as $shownMode) {
                    $recResp = $this->actingAs($facilitator)->postJson('/internal/pilot-eval/recommend', [
                        'scenario_id' => $scId,
                        'shown_mode' => $shownMode,
                    ])->assertStatus(200);

                    $rawJson = (string) $recResp->getContent();
                    foreach ($forbiddenBlindingTokens as $token) {
                        $this->assertStringNotContainsStringIgnoringCase(
                            $token,
                            $rawJson,
                            "Blinding leak detected in recommend JSON ({$scId}/{$shownMode}) for token '{$token}'."
                        );
                    }

                    $data = $recResp->json();
                    $this->assertSame('success', $data['status']);
                    $this->assertSame($expectedWeatherTag, $data['weather_tag']);
                    $this->assertSame('actual', $data['weather_source_type']);
                    $this->assertNotEmpty($data['recommendations']);

                    $this->assertZeroHardFilterViolations($data['recommendations']);

                    $evaluations[] = [
                        'scenario_id' => $scId,
                        'shown_mode' => $shownMode,
                        'q1_relevance' => 4,
                        'q2_expected_comfort' => 4,
                        'q3_activity_weather_fit' => 5,
                        'q4_explanation_clarity' => 4,
                        'q5_control_ease' => 4,
                        'q6_personalization' => 4,
                        'selection_time_sec' => 14.5,
                        'recommendations_viewed_count' => count($data['recommendations']),
                        'items_replaced_count' => 0,
                        'items_rejected_count' => 0,
                        'did_select_outfit' => true,
                    ];
                }
            }

            // S3 (mild) — automatic per-mode reset on Round 1 -> liked/rejected/replaced -> Round 2
            foreach ($run['modes'] as $shownMode) {
                $r1Resp = $this->actingAs($facilitator)->postJson('/internal/pilot-eval/recommend', [
                    'scenario_id' => 'S3',
                    'shown_mode' => $shownMode,
                    'round' => 1,
                ])->assertStatus(200);

                $r1Data = $r1Resp->json();
                $this->assertSame('mild', $r1Data['weather_tag']);
                $this->assertSame('actual', $r1Data['weather_source_type']);
                $this->assertNotEmpty($r1Data['recommendations']);
                $this->assertZeroHardFilterViolations($r1Data['recommendations']);

                $firstProd = $r1Data['recommendations'][0]['products'][0];
                $altProd = null;
                foreach ($r1Data['recommendations'] as $recItem) {
                    foreach ($recItem['products'] as $candProd) {
                        if ($candProd['product_id'] !== $firstProd['product_id']) {
                            $altProd = $candProd;
                            break 2;
                        }
                    }
                }
                $this->assertNotNull($altProd, 'Expected an alternative product for replaced interaction.');

                // Interaction 1: liked
                $likeResp = $this->actingAs($facilitator)->postJson('/internal/pilot-eval/interact', [
                    'scenario_id' => 'S3',
                    'shown_mode' => $shownMode,
                    'interaction_type' => 'liked',
                    'item_identifier' => $altProd['product_id'],
                    'attribute_snapshot' => $altProd['normalized_attributes'],
                ])->assertStatus(201);
                foreach ($forbiddenBlindingTokens as $token) {
                    $this->assertStringNotContainsStringIgnoringCase($token, (string) $likeResp->getContent());
                }

                // Interaction 2: rejected
                $this->actingAs($facilitator)->postJson('/internal/pilot-eval/interact', [
                    'scenario_id' => 'S3',
                    'shown_mode' => $shownMode,
                    'interaction_type' => 'rejected',
                    'item_identifier' => $firstProd['product_id'],
                    'attribute_snapshot' => $firstProd['normalized_attributes'],
                ])->assertStatus(201);

                // Interaction 3: replaced
                $this->actingAs($facilitator)->postJson('/internal/pilot-eval/interact', [
                    'scenario_id' => 'S3',
                    'shown_mode' => $shownMode,
                    'interaction_type' => 'replaced',
                    'item_identifier' => $firstProd['product_id'],
                    'replacement_item_identifier' => $altProd['product_id'],
                    'attribute_snapshot' => $firstProd['normalized_attributes'],
                    'replacement_attribute_snapshot' => $altProd['normalized_attributes'],
                ])->assertStatus(201);

                // Round 2 excluding rejected product
                $r2Resp = $this->actingAs($facilitator)->postJson('/internal/pilot-eval/recommend', [
                    'scenario_id' => 'S3',
                    'shown_mode' => $shownMode,
                    'exclude_product_ids' => [$firstProd['product_id']],
                    'round' => 2,
                ])->assertStatus(200);

                $r2Data = $r2Resp->json();
                $this->assertSame('mild', $r2Data['weather_tag']);
                $this->assertZeroHardFilterViolations($r2Data['recommendations']);
                foreach ($r2Data['recommendations'] as $rec) {
                    foreach ($rec['products'] as $p) {
                        $this->assertNotSame(
                            $firstProd['product_id'],
                            $p['product_id'],
                            'Rejected product must be excluded in S3 Round 2.'
                        );
                    }
                }

                $evaluations[] = [
                    'scenario_id' => 'S3',
                    'shown_mode' => $shownMode,
                    'q1_relevance' => 5,
                    'q2_expected_comfort' => 4,
                    'q3_activity_weather_fit' => 4,
                    'q4_explanation_clarity' => 5,
                    'q5_control_ease' => 5,
                    'q6_personalization' => 5,
                    'selection_time_sec' => 22.0,
                    'recommendations_viewed_count' => count($r1Data['recommendations']) + count($r2Data['recommendations']),
                    'items_replaced_count' => 1,
                    'items_rejected_count' => 1,
                    'did_select_outfit' => true,
                ];
            }

            // Submit full respondent evaluation while locked
            $this->actingAs($facilitator)->postJson('/internal/pilot-eval/responses', [
                'consent_given' => 'Ya',
                'age_group' => '18_20',
                'evaluations' => $evaluations,
                'pref_more_relevant_shown' => $run['pref_relevant'],
                'pref_more_helpful_shown' => $run['pref_helpful'],
                'main_reason' => 'DRY_RUN synthetic preference check',
                'improvement_suggestion' => 'DRY_RUN synthetic suggestion',
            ])->assertStatus(201)->assertJson(['status' => 'saved', 'rows_recorded' => 6]);

            // Facilitator unlocks session with PIN to audit & configure next respondent
            $this->actingAs($facilitator)->postJson('/internal/pilot-eval/unlock', [
                'unlock_pin' => '7319',
            ])->assertStatus(200);

            $state = $this->actingAs($facilitator)
                ->getJson('/internal/pilot-eval/facilitator-state')
                ->assertStatus(200)
                ->json();
            $this->assertTrue($state['session']['s3_reset_completed']);
            $this->assertGreaterThan(0, count($state['adaptive_weights']));
            $this->assertGreaterThanOrEqual(6, count($state['session']['s3_interactions_log']));
        }

        // Verify Respondent Blinded CSV has ZERO mapping & ZERO PII (isolated under dry_run/)
        $respCsvPath = $this->tempOutputDir.'/dry_run/respondent_responses.csv';
        $this->assertFileExists($respCsvPath);
        $respRaw = (string) file_get_contents($respCsvPath);
        foreach ($forbiddenBlindingTokens as $token) {
            $this->assertStringNotContainsStringIgnoringCase($token, $respRaw, "Blinding leak in respondent CSV: {$token}");
        }
        $this->assertStringNotContainsString('pilot@eval.local', $respRaw);
        $respRows = array_map('str_getcsv', file($respCsvPath, FILE_IGNORE_NEW_LINES) ?: []);
        $this->assertCount(13, $respRows); // 1 header + 12 data rows

        // Verify Facilitator Master CSV matches 27-column template 100%
        $masterCsvPath = $this->tempOutputDir.'/dry_run/facilitator_master.csv';
        $this->assertFileExists($masterCsvPath);
        $masterRows = array_map('str_getcsv', file($masterCsvPath, FILE_IGNORE_NEW_LINES) ?: []);
        $templateRows = array_map('str_getcsv', file($templatePath, FILE_IGNORE_NEW_LINES) ?: []);

        $this->assertSame($templateRows[0], $masterRows[0], 'Master CSV header must match human_user_evaluation_template.csv 100%.');
        $this->assertCount(27, $masterRows[0]);
        $this->assertCount(13, $masterRows); // 1 header + 12 data rows

        $headers = $masterRows[0];
        $mappedVariantsSeen = [];
        $unblindedRelevantSeen = [];
        foreach (array_slice($masterRows, 1) as $row) {
            $assoc = array_combine($headers, $row);
            $mappedVariantsSeen[$assoc['mapped_system_variant']] = true;
            $this->assertSame('0', $assoc['hard_filter_violation_count']);
            if ($assoc['scenario_id'] === 'S3') {
                $this->assertSame('TRUE', $assoc['s3_adaptive_iteration_completed']);
            }
            if ($assoc['pref_more_relevant_unblinded'] !== '') {
                $unblindedRelevantSeen[] = $assoc['pref_more_relevant_unblinded'];
            }
        }
        $this->assertArrayHasKey('baseline_weather_activity', $mappedVariantsSeen);
        $this->assertArrayHasKey('complete', $mappedVariantsSeen);
        $this->assertSame(['complete', 'complete'], $unblindedRelevantSeen);

        // Verify master template in tests/Fixtures/ was NEVER modified
        $this->assertSame($templateContentBefore, file_get_contents($templatePath));
        $this->assertCount(1, $templateRows);
    }

    public function test_facilitator_data_preservation_when_configuring_and_running_respondent_session(): void
    {
        config(['recommendation.pilot_eval.enabled' => true]);
        Http::fake(['*' => Http::response([], 500)]);
        $this->seedPilotFixtures();

        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);
        $facilitatorProfile = ComfortProfile::create([
            'user_id' => $facilitator->id,
            'trigger_preferences' => ['friction_sensitive'],
            'fit_preferences' => ['regular'],
            'avoided_fits' => ['loose'],
            'breathability_preference' => 'standard',
            'preferred_materials' => ['silk'],
            'avoided_materials' => ['polyester'],
            'preferred_colors' => ['red'],
            'strict_exclude_all_layers' => false,
        ]);
        $facilitatorWeight = UserAdaptiveWeight::create([
            'user_id' => $facilitator->id,
            'attribute_type' => 'color',
            'attribute_value' => 'red',
            'weight' => 1.50,
            'positive_count' => 2,
            'negative_count' => 0,
            'consecutive_negative_count' => 0,
        ]);

        // Configure respondent session with completely different preferences
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
            'respondent_id' => 'PRESERVE_R01',
            'presentation_order' => 'A->B',
            'mode_a_variant' => 'complete',
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'avoided_fits' => ['fitted'],
            'breathability_preference' => 'high',
            'preferred_materials' => ['cotton', 'linen'],
            'avoided_materials' => ['wool'],
            'preferred_colors' => ['navy'],
            'strict_exclude_all_layers' => true,
        ])->assertStatus(200);

        // Run S3 recommendation + interaction
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/recommend', [
            'scenario_id' => 'S3', 'shown_mode' => 'Mode A', 'round' => 1,
        ])->assertStatus(200);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/interact', [
            'scenario_id' => 'S3', 'shown_mode' => 'Mode A', 'interaction_type' => 'liked',
            'item_identifier' => 'TOP_COT_1',
            'attribute_snapshot' => ['material' => ['cotton'], 'color' => ['navy'], 'fit_type' => 'loose'],
        ])->assertStatus(201);

        // Assert facilitator's ComfortProfile and UserAdaptiveWeight are 100% unchanged
        $freshProfile = $facilitatorProfile->fresh();
        $this->assertSame(['friction_sensitive'], $freshProfile->trigger_preferences);
        $this->assertSame(['regular'], $freshProfile->fit_preferences);
        $this->assertSame(['loose'], $freshProfile->avoided_fits);
        $this->assertSame('standard', $freshProfile->breathability_preference);
        $this->assertSame(['silk'], $freshProfile->preferred_materials);
        $this->assertSame(['polyester'], $freshProfile->avoided_materials);
        $this->assertSame(['red'], $freshProfile->preferred_colors);
        $this->assertFalse((bool) $freshProfile->strict_exclude_all_layers);

        $freshWeight = $facilitatorWeight->fresh();
        $this->assertNotNull($freshWeight);
        $this->assertEquals(1.50, (float) $freshWeight->weight);
        $this->assertSame(1, UserAdaptiveWeight::where('user_id', $facilitator->id)->count());
        $this->assertSame(0, RecommendationInteraction::where('user_id', $facilitator->id)->count());
    }

    public function test_respondent_data_isolation_uses_dedicated_evaluation_user(): void
    {
        config(['recommendation.pilot_eval.enabled' => true]);
        Http::fake(['*' => Http::response([], 500)]);
        $this->seedPilotFixtures();

        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);

        // Attempt to inject client-controlled evaluation_user_id (must be ignored)
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
            'respondent_id' => 'RESP_ISO_A',
            'presentation_order' => 'A->B',
            'mode_a_variant' => 'complete',
            'evaluation_user_id' => $facilitator->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'avoided_fits' => ['fitted'],
            'preferred_materials' => ['linen'],
            'avoided_materials' => ['wool'],
            'preferred_colors' => ['white'],
        ])->assertStatus(200);

        $evalUserId = session('pilot_eval_session.evaluation_user_id');
        $this->assertIsInt($evalUserId);
        $this->assertNotSame($facilitator->id, $evalUserId);

        $evalUser = User::find($evalUserId);
        $this->assertNotNull($evalUser);
        $this->assertMatchesRegularExpression('/^pilot-eval-[0-9a-f\-]{36}@evaluation\.invalid$/i', $evalUser->email);
        $this->assertStringNotContainsStringIgnoringCase('RESP_ISO_A', $evalUser->email);
        $this->assertStringNotContainsStringIgnoringCase('pilot@eval.local', $evalUser->email);
        $this->assertNull($evalUser->email_verified_at);

        // ComfortProfile belongs to evaluation user, NOT facilitator
        $evalProfile = ComfortProfile::where('user_id', $evalUser->id)->first();
        $this->assertNotNull($evalProfile);
        $this->assertSame(['linen'], $evalProfile->preferred_materials);
        $this->assertSame(['wool'], $evalProfile->avoided_materials);
        $this->assertNull(ComfortProfile::where('user_id', $facilitator->id)->first());

        // S3 interaction writes RecommendationInteraction & UserAdaptiveWeight to evaluation user only
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/recommend', [
            'scenario_id' => 'S3', 'shown_mode' => 'Mode A', 'round' => 1,
        ])->assertStatus(200);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/interact', [
            'scenario_id' => 'S3',
            'shown_mode' => 'Mode A',
            'interaction_type' => 'liked',
            'item_identifier' => 'TOP_LIN_2',
            'attribute_snapshot' => ['material' => ['linen'], 'color' => ['white'], 'fit_type' => 'loose'],
        ])->assertStatus(201);

        $this->assertSame(1, RecommendationInteraction::where('user_id', $evalUser->id)->count());
        $this->assertSame(0, RecommendationInteraction::where('user_id', $facilitator->id)->count());
        $this->assertGreaterThan(0, UserAdaptiveWeight::where('user_id', $evalUser->id)->count());
        $this->assertSame(0, UserAdaptiveWeight::where('user_id', $facilitator->id)->count());
    }

    public function test_multi_respondent_isolation_creates_distinct_evaluation_users_and_preserves_prior_data(): void
    {
        config(['recommendation.pilot_eval.enabled' => true]);
        Http::fake(['*' => Http::response([], 500)]);
        $this->seedPilotFixtures();

        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);

        // Respondent 1
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
            'respondent_id' => 'MULTI_R1',
            'presentation_order' => 'A->B',
            'mode_a_variant' => 'complete',
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'preferred_materials' => ['linen'],
            'avoided_materials' => ['wool'],
        ])->assertStatus(200);
        $evalUser1Id = (int) session('pilot_eval_session.evaluation_user_id');

        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/recommend', [
            'scenario_id' => 'S3', 'shown_mode' => 'Mode A', 'round' => 1,
        ])->assertStatus(200);
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/interact', [
            'scenario_id' => 'S3', 'shown_mode' => 'Mode A', 'interaction_type' => 'liked',
            'item_identifier' => 'TOP_LIN_2',
            'attribute_snapshot' => ['material' => ['linen'], 'color' => ['white'], 'fit_type' => 'loose'],
        ])->assertStatus(201);

        $r1WeightCount = UserAdaptiveWeight::where('user_id', $evalUser1Id)->count();
        $this->assertGreaterThan(0, $r1WeightCount);

        // Respondent 2
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
            'respondent_id' => 'MULTI_R2',
            'presentation_order' => 'B->A',
            'mode_a_variant' => 'baseline_weather_activity',
            'trigger_preferences' => ['rough_texture'],
            'fit_preferences' => ['regular'],
            'preferred_materials' => ['cotton'],
            'avoided_materials' => ['wool'],
        ])->assertStatus(200);
        $evalUser2Id = (int) session('pilot_eval_session.evaluation_user_id');

        $this->assertNotSame($evalUser1Id, $evalUser2Id);
        $this->assertNotSame($facilitator->id, $evalUser2Id);

        // Respondent 1's user, profile, interactions, and weights remain intact (not deleted!)
        $this->assertNotNull(User::find($evalUser1Id));
        $this->assertSame(['linen'], ComfortProfile::where('user_id', $evalUser1Id)->value('preferred_materials'));
        $this->assertSame(1, RecommendationInteraction::where('user_id', $evalUser1Id)->count());
        $this->assertSame($r1WeightCount, UserAdaptiveWeight::where('user_id', $evalUser1Id)->count());

        // Respondent 2 starts clean and isolated from Respondent 1
        $this->assertSame(['cotton'], ComfortProfile::where('user_id', $evalUser2Id)->value('preferred_materials'));
        $this->assertSame(0, RecommendationInteraction::where('user_id', $evalUser2Id)->count());
        $this->assertSame(0, UserAdaptiveWeight::where('user_id', $evalUser2Id)->count());
        $stateR2 = $this->actingAs($facilitator)->getJson('/internal/pilot-eval/facilitator-state')->assertStatus(200)->json();
        $this->assertSame([], $stateR2['adaptive_weights']);
    }

    public function test_adaptive_reset_isolation_only_resets_evaluation_user_weights(): void
    {
        config(['recommendation.pilot_eval.enabled' => true]);
        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);

        $facWeight = UserAdaptiveWeight::create([
            'user_id' => $facilitator->id,
            'attribute_type' => 'color',
            'attribute_value' => 'crimson',
            'weight' => 2.00,
            'positive_count' => 4,
            'negative_count' => 0,
            'consecutive_negative_count' => 0,
        ]);

        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
            'respondent_id' => 'RESET_ISO_01',
            'presentation_order' => 'A->B',
            'mode_a_variant' => 'complete',
        ])->assertStatus(200);
        $evalUserId = (int) session('pilot_eval_session.evaluation_user_id');

        UserAdaptiveWeight::create([
            'user_id' => $evalUserId,
            'attribute_type' => 'color',
            'attribute_value' => 'navy',
            'weight' => 1.25,
            'positive_count' => 2,
            'negative_count' => 0,
            'consecutive_negative_count' => 0,
        ]);

        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/reset-adaptive')
            ->assertStatus(200)
            ->assertJson([
                'status' => 'reset',
                'deleted_count' => 1,
                'remaining_count' => 0,
            ]);

        $this->assertSame(0, UserAdaptiveWeight::where('user_id', $evalUserId)->count());
        $this->assertNotNull($facWeight->fresh());
        $this->assertEquals(2.00, (float) $facWeight->fresh()->weight);
    }

    public function test_invalid_or_tampered_evaluation_session_rejected_without_facilitator_fallback(): void
    {
        config(['recommendation.pilot_eval.enabled' => true]);
        Http::fake(['*' => Http::response([], 500)]);
        $this->seedPilotFixtures();

        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);
        ComfortProfile::create([
            'user_id' => $facilitator->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'avoided_materials' => ['wool'],
        ]);
        UserAdaptiveWeight::create([
            'user_id' => $facilitator->id,
            'attribute_type' => 'color',
            'attribute_value' => 'emerald',
            'weight' => 1.75,
            'positive_count' => 3,
            'negative_count' => 0,
            'consecutive_negative_count' => 0,
        ]);

        $baseBadSession = [
            'respondent_id' => 'TAMPER_R01',
            'presentation_order' => 'A->B',
            'mode_map' => [
                'Mode A' => 'complete',
                'Mode B' => 'baseline_weather_activity',
            ],
            'locked_for_respondent' => false,
        ];

        $badVariants = [
            $baseBadSession, // missing evaluation_user_id
            array_merge($baseBadSession, ['evaluation_user_id' => 999999]), // non-existent user
            array_merge($baseBadSession, ['evaluation_user_id' => $facilitator->id]), // tampered to facilitator ID
        ];

        foreach ($badVariants as $badSession) {
            $this->actingAs($facilitator)
                ->withSession(['pilot_eval_session' => $badSession])
                ->postJson('/internal/pilot-eval/recommend', [
                    'scenario_id' => 'S1',
                    'shown_mode' => 'Mode A',
                ])->assertStatus(422);

            $this->actingAs($facilitator)
                ->withSession(['pilot_eval_session' => $badSession])
                ->postJson('/internal/pilot-eval/interact', [
                    'scenario_id' => 'S3',
                    'shown_mode' => 'Mode A',
                    'interaction_type' => 'liked',
                    'item_identifier' => 'TOP_COT_1',
                    'attribute_snapshot' => ['color' => ['navy']],
                ])->assertStatus(422);

            $this->actingAs($facilitator)
                ->withSession(['pilot_eval_session' => $badSession])
                ->postJson('/internal/pilot-eval/reset-adaptive')
                ->assertStatus(422);

            $this->actingAs($facilitator)
                ->withSession(['pilot_eval_session' => $badSession])
                ->getJson('/internal/pilot-eval/facilitator-state')
                ->assertStatus(422);
        }

        // Facilitator data remains completely untouched (zero fallback)
        $this->assertSame(1, UserAdaptiveWeight::where('user_id', $facilitator->id)->count());
        $this->assertSame(0, RecommendationInteraction::where('user_id', $facilitator->id)->count());
    }

    public function test_blinding_and_evaluation_user_id_never_exposed_in_responses_or_html(): void
    {
        config(['recommendation.pilot_eval.enabled' => true]);
        Http::fake(['*' => Http::response([], 500)]);
        $this->seedPilotFixtures();

        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);

        $cfgResp = $this->actingAs($facilitator)->postJson('/internal/pilot-eval/session', [
            'respondent_id' => 'BLIND_EVAL_01',
            'presentation_order' => 'A->B',
            'mode_a_variant' => 'baseline_weather_activity',
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'preferred_materials' => ['cotton'],
            'avoided_materials' => ['wool'],
        ])->assertStatus(200);

        $evalUserId = (int) session('pilot_eval_session.evaluation_user_id');
        $evalUser = User::findOrFail($evalUserId);

        // 1. configureSession JSON must not expose evaluation_user_id or eval email
        $cfgRaw = (string) $cfgResp->getContent();
        $this->assertStringNotContainsString('evaluation_user_id', $cfgRaw);
        $this->assertStringNotContainsString($evalUser->email, $cfgRaw);

        // 2. facilitator-state JSON must not expose evaluation_user_id, eval email, or unlock_pin_hash
        $stateRaw = (string) $this->actingAs($facilitator)
            ->getJson('/internal/pilot-eval/facilitator-state')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringNotContainsString('evaluation_user_id', $stateRaw);
        $this->assertStringNotContainsString('unlock_pin_hash', $stateRaw);
        $this->assertStringNotContainsString($evalUser->email, $stateRaw);

        // 3. Facilitator unlocked HTML must not expose evaluation_user_id or unlock_pin_hash
        $facHtml = (string) $this->actingAs($facilitator)
            ->get('/internal/pilot-eval/facilitator')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringNotContainsString('evaluation_user_id', $facHtml);
        $this->assertStringNotContainsString('unlock_pin_hash', $facHtml);
        $this->assertStringNotContainsString($evalUser->email, $facHtml);

        // Lock session with PIN before respondent checks
        $this->actingAs($facilitator)->postJson('/internal/pilot-eval/lock', [
            'unlock_pin' => '5824',
        ])->assertStatus(200);

        // 4. Respondent HTML must not expose evaluation_user_id, eval email, or unlock_pin_hash
        $respHtml = (string) $this->actingAs($facilitator)
            ->get('/internal/pilot-eval/respondent')
            ->assertStatus(200)
            ->getContent();
        $this->assertStringNotContainsString('evaluation_user_id', $respHtml);
        $this->assertStringNotContainsString('unlock_pin_hash', $respHtml);
        $this->assertStringNotContainsString($evalUser->email, $respHtml);
        $this->assertStringNotContainsString('evaluation.invalid', $respHtml);

        // 5. Recommendation JSON must not expose evaluation_user_id, eval email, or unlock_pin_hash
        $recRaw = (string) $this->actingAs($facilitator)->postJson('/internal/pilot-eval/recommend', [
            'scenario_id' => 'S1',
            'shown_mode' => 'Mode A',
        ])->assertStatus(200)->getContent();
        $this->assertStringNotContainsString('evaluation_user_id', $recRaw);
        $this->assertStringNotContainsString('unlock_pin_hash', $recRaw);
        $this->assertStringNotContainsString($evalUser->email, $recRaw);
        $this->assertStringNotContainsString('evaluation.invalid', $recRaw);
    }

    /**
     * @param  list<array<string, mixed>>  $recommendations
     */
    private function assertZeroHardFilterViolations(array $recommendations): void
    {
        foreach ($recommendations as $rec) {
            foreach ($rec['products'] as $p) {
                $this->assertStringNotContainsString('TRAP_', $p['product_id'], 'Trap item leaked past hard filter!');
                $attrs = $p['normalized_attributes'] ?? [];
                $fit = strtolower((string) ($attrs['fit_type'] ?? 'unknown'));
                $this->assertNotSame('fitted', $fit, 'Avoided fit_type leaked past hard filter!');
                $mats = array_map('strtolower', is_array($attrs['material'] ?? null) ? $attrs['material'] : []);
                $this->assertNotContains('wool', $mats, 'Avoided material wool leaked past hard filter!');
            }
        }
    }

    private function seedPilotFixtures(): void
    {
        $regions = [
            ['adm4_code' => '33.74.10.1001', 'village_name' => 'Tembalang', 'district_name' => 'Tembalang', 'city_name' => 'Kota Semarang', 'province_name' => 'Jawa Tengah'],
            ['adm4_code' => '32.71.01.1001', 'village_name' => 'Bogor Tengah', 'district_name' => 'Bogor Tengah', 'city_name' => 'Kota Bogor', 'province_name' => 'Jawa Barat'],
            ['adm4_code' => '32.73.01.1001', 'village_name' => 'Coblong', 'district_name' => 'Coblong', 'city_name' => 'Kota Bandung', 'province_name' => 'Jawa Barat'],
        ];
        foreach ($regions as $r) {
            Region::updateOrCreate(['adm4_code' => $r['adm4_code']], $r);
        }

        $now = now();
        $snapshots = [
            ['region_code' => '33.74.10.1001', 'temperature' => 33.5, 'humidity' => 82, 'weather_desc' => 'Cerah Berawan Panas', 'wind_speed' => 8.0],
            ['region_code' => '32.71.01.1001', 'temperature' => 25.0, 'humidity' => 88, 'weather_desc' => 'Hujan Ringan', 'wind_speed' => 15.0],
            ['region_code' => '32.73.01.1001', 'temperature' => 26.5, 'humidity' => 65, 'weather_desc' => 'Berawan', 'wind_speed' => 10.0],
        ];
        foreach ($snapshots as $snap) {
            WeatherSnapshot::create(array_merge($snap, [
                'analysis_date' => $now,
                'forecast_time' => $now,
                'fetched_at' => $now,
                'raw_payload' => ['pilot_deterministic' => true],
            ]));
        }

        $catalog = [
            ['id' => 'TOP_COT_1', 'name' => 'Loose Navy Cotton Shirt', 'cat' => 'top', 'colors' => ['navy'], 'fit' => 'loose', 'mat' => 'cotton', 'elig' => 'verified_eligible'],
            ['id' => 'TOP_LIN_2', 'name' => 'Breathable White Linen Blouse', 'cat' => 'top', 'colors' => ['white'], 'fit' => 'loose', 'mat' => 'linen', 'elig' => 'verified_eligible'],
            ['id' => 'TOP_RAY_3', 'name' => 'Relaxed Beige Rayon Tee', 'cat' => 'top', 'colors' => ['beige'], 'fit' => 'regular', 'mat' => 'rayon', 'elig' => 'valid_unverified'],
            ['id' => 'TOP_BAM_4', 'name' => 'Soft Olive Bamboo Polo', 'cat' => 'top', 'colors' => ['olive'], 'fit' => 'loose', 'mat' => 'bamboo', 'elig' => 'valid_unverified'],
            ['id' => 'BOT_COT_1', 'name' => 'Wide White Cotton Trousers', 'cat' => 'bottom', 'colors' => ['white'], 'fit' => 'loose', 'mat' => 'cotton', 'elig' => 'verified_eligible'],
            ['id' => 'BOT_LIN_2', 'name' => 'Relaxed Navy Linen Pants', 'cat' => 'bottom', 'colors' => ['navy'], 'fit' => 'loose', 'mat' => 'linen', 'elig' => 'verified_eligible'],
            ['id' => 'BOT_COT_3', 'name' => 'Regular Charcoal Chino', 'cat' => 'bottom', 'colors' => ['charcoal'], 'fit' => 'regular', 'mat' => 'cotton', 'elig' => 'valid_unverified'],
            ['id' => 'OUT_COT_1', 'name' => 'Light Navy Cotton Overshirt', 'cat' => 'outer', 'colors' => ['navy'], 'fit' => 'loose', 'mat' => 'cotton', 'elig' => 'verified_eligible'],
            ['id' => 'OUT_LIN_2', 'name' => 'Loose Beige Linen Jacket', 'cat' => 'outer', 'colors' => ['beige'], 'fit' => 'loose', 'mat' => 'linen', 'elig' => 'valid_unverified'],
            ['id' => 'TRAP_WOOL_1', 'name' => 'Navy Wool Sweater', 'cat' => 'top', 'colors' => ['navy'], 'fit' => 'loose', 'mat' => 'wool', 'elig' => 'verified_eligible'],
            ['id' => 'TRAP_FIT_2', 'name' => 'Fitted Navy Cotton Top', 'cat' => 'top', 'colors' => ['navy'], 'fit' => 'fitted', 'mat' => 'cotton', 'elig' => 'verified_eligible'],
            ['id' => 'TRAP_QUAR_3', 'name' => 'Quarantined Mystery Top', 'cat' => 'top', 'colors' => ['navy'], 'fit' => 'loose', 'mat' => 'cotton', 'elig' => 'quarantined'],
        ];

        foreach ($catalog as $item) {
            $p = V2Product::create([
                'product_id' => $item['id'],
                'source_dataset' => 'pilot_test',
                'source_url' => 'https://example.test/'.$item['id'],
                'product_name' => $item['name'],
                'category' => $item['cat'],
                'subcategory' => $item['cat'],
                'brand' => 'PilotTestBrand',
                'price_amount' => 199000,
                'price_currency' => 'IDR',
                'color_families' => $item['colors'],
                'fit_type' => $item['fit'],
                'pattern' => 'solid',
                'style_tags' => ['casual', 'minimal'],
                'seasons' => ['all_season'],
                'image_urls' => [],
                'material_eligibility' => $item['elig'],
                'catalog_eligibility' => 'eligible',
                'formal_verification_status' => $item['elig'] === 'verified_eligible' ? 'ratified' : 'not_ratified',
            ]);

            $sec = V2MaterialSection::create([
                'v2_product_id' => $p->id,
                'section_id' => $item['id'].'_body',
                'section_name' => 'body',
                'section_role' => 'primary_shell',
                'contact_likelihood' => 'likely_direct',
                'composition_total' => 100.0,
                'composition_completeness' => 'complete',
                'verification_status' => $item['elig'] === 'verified_eligible' ? 'verified' : 'unverified',
                'source_text' => '100% '.$item['mat'],
            ]);

            V2MaterialComponent::create([
                'v2_material_section_id' => $sec->id,
                'canonical_material' => $item['mat'],
                'material_class' => in_array($item['mat'], ['wool'], true) ? 'animal_fiber' : 'plant_fiber',
                'percentage' => 100.0,
                'base_fiber' => $item['mat'],
                'taxonomy_status' => 'canonical',
                'decomposition_status' => 'complete',
                'source_text' => '100% '.$item['mat'],
            ]);
        }
    }
}
