<?php

namespace Tests\Feature;

use App\Models\AiInferredPreference;
use App\Models\AiUserProfile;
use App\Models\ComfortProfile;
use App\Models\User;
use App\Services\Python\Exceptions\StaleProfileRevisionException;
use App\Services\Python\SnapshotReconciliationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Stage 5.4 persistence/reconciliation tests (synthetic data, sqlite).
 * Explicit ComfortProfile values are asserted unchanged throughout.
 */
class SnapshotReconciliationPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $this->user->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'preferred_materials' => ['cotton'],
            'avoided_materials' => ['wool'],
            'preferred_colors' => ['blue'],
        ]);
    }

    private function evidenceRow(array $overrides = []): array
    {
        return array_merge([
            'attribute_type' => 'material',
            'attribute_value' => 'cotton',
            'weather_bucket' => 'hot',
            'activity_bucket' => 'any',
            'positive_count' => 8,
            'negative_count' => 1,
            'consecutive_negative_count' => 0,
            'last_evidence_at' => '2026-12-11T12:00:00+00:00',
        ], $overrides);
    }

    private function request(array $overrides = []): array
    {
        return array_merge([
            'contract_version' => 'inference-1',
            'request_id' => 'req-1',
            'batch_id' => 'batch-1',
            'base_revision' => 0,
            'evidence_cutoff' => '2026-12-12T12:00:00+00:00',
            'user_ref' => 'u_pseudonym_echo_only',
            'expected_taxonomy_version' => '1.0.0',
            'evaluation_scope' => 'full_profile',
            'evidence' => [$this->evidenceRow()],
        ], $overrides);
    }

    private function bucket(array $overrides = []): array
    {
        return array_merge([
            'attribute_type' => 'material',
            'attribute_value' => 'cotton',
            'weather_bucket' => 'hot',
            'activity_bucket' => 'any',
            'direction' => 'positive',
            'confidence_tier' => 'strong',
            'positive_count' => 8,
            'negative_count' => 1,
            'consecutive_negative_count' => 0,
            'positive_ratio' => 8 / 9,
            'negative_ratio' => 1 / 9,
            'total_evidence' => 9,
        ], $overrides);
    }

    private function response(array $overrides = []): array
    {
        return array_merge([
            'contract_version' => 'inference-1',
            'request_id' => 'req-1',
            'batch_id' => 'batch-1',
            'base_revision' => 0,
            'evaluation_scope' => 'full_profile',
            'evidence_cutoff' => '2026-12-12T12:00:00+00:00',
            'user_ref' => 'u_pseudonym_echo_only',
            'algorithm_version' => 'preference-inference-1',
            'taxonomy_version' => '1.0.0',
            'inferred' => [$this->bucket()],
            'evaluations' => [[
                'attribute_type' => 'material',
                'attribute_value' => 'cotton',
                'weather_bucket' => 'hot',
                'activity_bucket' => 'any',
                'outcome' => 'emitted',
            ]],
        ], $overrides);
    }

    private function service(): SnapshotReconciliationService
    {
        return app(SnapshotReconciliationService::class);
    }

    private function cottonRow(): ?AiInferredPreference
    {
        // Scoped to this test user's profile: the shared MySQL testing
        // database may legitimately contain other tests' committed rows.
        return AiInferredPreference::where('attribute_value', 'cotton')
            ->whereHas('profile', fn ($q) => $q->where('user_id', $this->user->id))
            ->first();
    }

    private function ownPreferenceCount(): int
    {
        return AiInferredPreference::whereHas(
            'profile',
            fn ($q) => $q->where('user_id', $this->user->id),
        )->count();
    }

    public function test_first_apply_creates_profile_row_and_revision(): void
    {
        $result = $this->service()->apply($this->user, $this->request(), $this->response());

        $this->assertTrue($result['applied']);
        $this->assertFalse($result['deduplicated']);
        $this->assertSame(1, $result['profile']->revision);
        $row = $this->cottonRow();
        $this->assertNotNull($row);
        $this->assertSame('valid', $row->status);
        $this->assertSame(8, $row->positive_count);
        $this->assertSame(1, $row->profile->revisions()->count());
        $this->assertSame('batch-1', $row->profile->revisions()->first()->batch_id);
        // Explicit profile untouched.
        $this->assertSame(['cotton'], $this->user->comfortProfile->fresh()->preferred_materials);
        $this->assertSame(['wool'], $this->user->comfortProfile->fresh()->avoided_materials);
    }

    public function test_duplicate_batch_is_idempotent_noop(): void
    {
        $this->service()->apply($this->user, $this->request(), $this->response());

        $again = $this->service()->apply($this->user, $this->request(), $this->response());

        $this->assertFalse($again['applied']);
        $this->assertTrue($again['deduplicated']);
        $this->assertSame(1, $again['profile']->revision);
        $this->assertSame(1, $this->ownPreferenceCount());
        $this->assertSame(1, $again['profile']->revisions()->count());
    }

    public function test_stale_base_revision_rejected_without_changes(): void
    {
        $this->service()->apply($this->user, $this->request(), $this->response());

        $this->expectException(StaleProfileRevisionException::class);
        $this->service()->apply(
            $this->user,
            $this->request(['batch_id' => 'batch-2', 'base_revision' => 0]),
            $this->response(['batch_id' => 'batch-2', 'base_revision' => 0]),
        );
    }

    public function test_opposite_direction_upserts_same_row(): void
    {
        $this->service()->apply($this->user, $this->request(), $this->response());

        $request2 = $this->request([
            'batch_id' => 'batch-2',
            'base_revision' => 1,
            'evidence' => [$this->evidenceRow(['positive_count' => 1, 'negative_count' => 8, 'consecutive_negative_count' => 5])],
        ]);
        $response2 = $this->response([
            'batch_id' => 'batch-2',
            'base_revision' => 1,
            'inferred' => [$this->bucket(['direction' => 'negative', 'positive_count' => 1, 'negative_count' => 8, 'consecutive_negative_count' => 5, 'positive_ratio' => 1 / 9, 'negative_ratio' => 8 / 9])],
        ]);
        $this->service()->apply($this->user, $request2, $response2);

        $this->assertSame(1, $this->ownPreferenceCount());
        $this->assertSame('negative', $this->cottonRow()->direction);
        $this->assertSame('valid', $this->cottonRow()->status);
    }

    public function test_non_emitted_outcomes_leave_valid_row_unchanged(): void
    {
        $this->service()->apply($this->user, $this->request(), $this->response());

        foreach (['conflicting', 'insufficient', 'weak'] as $i => $outcome) {
            $response = $this->response([
                'batch_id' => 'batch-x'.$i,
                'base_revision' => 1 + $i,
                'inferred' => [],
                'evaluations' => [[
                    'attribute_type' => 'material',
                    'attribute_value' => 'cotton',
                    'weather_bucket' => 'hot',
                    'activity_bucket' => 'any',
                    'outcome' => $outcome,
                ]],
            ]);
            $request = $this->request([
                'batch_id' => 'batch-x'.$i,
                'base_revision' => 1 + $i,
                'evidence' => [$this->evidenceRow()],
            ]);
            $this->service()->apply($this->user, $request, $response);
            $this->assertSame('valid', $this->cottonRow()->fresh()->status, $outcome);
            $this->assertSame(8, $this->cottonRow()->fresh()->positive_count, $outcome);
        }
    }

    public function test_stale_and_suppressed_outcomes_transition_existing_row(): void
    {
        $this->service()->apply($this->user, $this->request(), $this->response());

        $staleResponse = $this->response([
            'batch_id' => 'batch-stale',
            'base_revision' => 1,
            'inferred' => [],
            'evaluations' => [[
                'attribute_type' => 'material', 'attribute_value' => 'cotton',
                'weather_bucket' => 'hot', 'activity_bucket' => 'any', 'outcome' => 'stale',
            ]],
        ]);
        $this->service()->apply($this->user, $this->request(['batch_id' => 'batch-stale', 'base_revision' => 1]), $staleResponse);
        $this->assertSame('stale', $this->cottonRow()->fresh()->status);

        $suppressedResponse = $this->response([
            'batch_id' => 'batch-sup',
            'base_revision' => 2,
            'inferred' => [],
            'evaluations' => [[
                'attribute_type' => 'material', 'attribute_value' => 'cotton',
                'weather_bucket' => 'hot', 'activity_bucket' => 'any', 'outcome' => 'suppressed_by_explicit',
            ]],
        ]);
        $this->service()->apply($this->user, $this->request(['batch_id' => 'batch-sup', 'base_revision' => 2]), $suppressedResponse);
        $this->assertSame('suppressed_by_explicit', $this->cottonRow()->fresh()->status);
    }

    public function test_empty_batch_heartbeat_changes_no_bucket_status(): void
    {
        $this->service()->apply($this->user, $this->request(), $this->response());

        $result = $this->service()->apply(
            $this->user,
            $this->request(['batch_id' => 'batch-empty', 'base_revision' => 1, 'evidence' => []]),
            $this->response_route_placeholder(),
        );

        $this->assertTrue($result['applied']);
        $this->assertSame(2, $result['profile']->revision);
        $this->assertSame('valid', $this->cottonRow()->fresh()->status);
    }

    private function response_route_placeholder(): array
    {
        return $this->response([
            'batch_id' => 'batch-empty',
            'base_revision' => 1,
            'inferred' => [],
            'evaluations' => [],
        ]);
    }

    public function test_algorithm_change_supersedes_unmatched_in_scope_only(): void
    {
        $this->service()->apply($this->user, $this->request(), $this->response());

        $woolBucket = $this->bucket(['attribute_value' => 'wool', 'positive_count' => 9, 'negative_count' => 0, 'positive_ratio' => 1.0, 'negative_ratio' => 0.0, 'total_evidence' => 9]);
        $response2 = $this->response([
            'batch_id' => 'batch-v2',
            'base_revision' => 1,
            'algorithm_version' => 'preference-inference-2',
            'inferred' => [$woolBucket],
            'evaluations' => [[
                'attribute_type' => 'material', 'attribute_value' => 'wool',
                'weather_bucket' => 'hot', 'activity_bucket' => 'any', 'outcome' => 'emitted',
            ]],
        ]);
        $request2 = $this->request([
            'batch_id' => 'batch-v2',
            'base_revision' => 1,
            'evidence' => [$this->evidenceRow(['attribute_value' => 'wool', 'positive_count' => 9, 'negative_count' => 0])],
        ]);
        $this->service()->apply($this->user, $request2, $response2);

        $this->assertSame('superseded', $this->cottonRow()->fresh()->status);
        $wool = AiInferredPreference::where('attribute_value', 'wool')->first();
        $this->assertSame('valid', $wool->status);
        $this->assertSame('preference-inference-2', $wool->algorithm_version);
    }

    public function test_failed_second_bucket_rolls_back_whole_batch(): void
    {
        $badBucket = $this->bucket(['attribute_value' => ['not-a-string']]);
        $response = $this->response([
            'inferred' => [$this->bucket(), $badBucket],
            'evaluations' => [
                ['attribute_type' => 'material', 'attribute_value' => 'cotton', 'weather_bucket' => 'hot', 'activity_bucket' => 'any', 'outcome' => 'emitted'],
                ['attribute_type' => 'material', 'attribute_value' => 'wool', 'weather_bucket' => 'hot', 'activity_bucket' => 'any', 'outcome' => 'emitted'],
            ],
        ]);

        try {
            $this->service()->apply($this->user, $this->request(), $response);
            $this->fail('Expected batch application to fail on the malformed bucket.');
        } catch (\Throwable) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(0, $this->ownPreferenceCount());
        $profile = AiUserProfile::where('user_id', $this->user->id)->first();
        $this->assertTrue($profile === null || (int) $profile->revision === 0);
        $this->assertSame(0, $profile?->revisions()->count() ?? 0);
    }

    public function test_unique_constraint_on_bucket_key(): void
    {
        $this->service()->apply($this->user, $this->request(), $this->response());

        $this->expectException(QueryException::class);
        AiInferredPreference::create([
            'ai_user_profile_id' => $this->cottonRow()->ai_user_profile_id,
            'attribute_type' => 'material',
            'attribute_value' => 'cotton',
            'weather_bucket' => 'hot',
            'activity_bucket' => 'any',
            'direction' => 'positive',
            'confidence_tier' => 'strong',
            'positive_count' => 1,
            'negative_count' => 0,
            'consecutive_negative_count' => 0,
            'positive_ratio' => 1.0,
            'negative_ratio' => 0.0,
            'total_evidence' => 1,
            'source' => 'interaction-derived',
            'status' => 'valid',
            'algorithm_version' => 'preference-inference-1',
            'taxonomy_version' => '1.0.0',
            'batch_id' => 'batch-duplicate-key',
            'last_evidence_at' => now(),
            'status_since' => now(),
        ]);
    }

    public function test_retention_candidates_exclude_valid_and_keep_revisions(): void
    {
        $this->service()->apply($this->user, $this->request(), $this->response());
        $row = $this->cottonRow();

        // Valid snapshot, however old its status start, is never a candidate.
        $row->forceFill(['status_since' => now()->subDays(200)])->save();
        $this->assertCount(0, $this->service()->retentionCandidates($this->user));

        $row->forceFill(['status' => 'stale', 'status_since' => now()->subDays(10)])->save();
        $this->assertCount(0, $this->service()->retentionCandidates($this->user));

        $row->forceFill(['status_since' => now()->subDays(91)])->save();
        $candidates = $this->service()->retentionCandidates($this->user);
        $this->assertCount(1, $candidates);
        $this->assertSame($row->id, $candidates->first()->id);

        // Revision metadata untouched by evaluation (no deletion anywhere).
        $this->assertSame(1, $row->profile->revisions()->count());
        $this->assertSame(1, $this->ownPreferenceCount());
    }
}
