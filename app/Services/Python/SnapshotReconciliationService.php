<?php

namespace App\Services\Python;

use App\Models\AiInferredPreference;
use App\Models\AiUserProfile;
use App\Models\User;
use App\Services\Python\Exceptions\StaleProfileRevisionException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Applies a validated Python inference response to the stored AI profile
 * snapshot (Stage 5.4). Laravel is the only writer; Python remains stateless.
 *
 * Guarantees:
 * - The whole batch applies inside one transaction on a locked profile row.
 * - `batch_id` idempotency and `base_revision` optimistic concurrency are
 *   checked AFTER locking, inside the transaction.
 * - Failed/invalid/stale batches change nothing (rollback by transaction).
 * - Empty batches are heartbeats: revision/batch metadata advance, but no
 *   bucket status changes.
 * - Explicit preferences are never mutated here; they only suppress.
 */
class SnapshotReconciliationService
{
    private const RECENCY_DAYS = 90;

    /**
     * @param  array<string, mixed>  $request   Original InferenceRequest payload sent to Python.
     * @param  array<string, mixed>  $response  Validated InferenceResponse payload.
     * @return array{profile: AiUserProfile, applied: bool, deduplicated: bool}
     */
    public function apply(User $user, array $request, array $response): array
    {
        $batchId = (string) $response['batch_id'];
        $baseRevision = (int) $request['base_revision'];
        $scope = (string) $response['evaluation_scope'];
        $scopedKeys = $this->scopedKeySet($request);

        $attempt = 0;
        while (true) {
        try {
            return DB::transaction(function () use ($user, $request, $response, $batchId, $baseRevision, $scope, $scopedKeys): array {
            $profile = AiUserProfile::firstOrCreate(
                ['user_id' => $user->id],
                ['schema_version' => 1, 'revision' => 0],
            );
            $locked = AiUserProfile::whereKey($profile->getKey())->lockForUpdate()->firstOrFail();

            $alreadyApplied = $locked->revisions()->where('batch_id', $batchId)->exists();
            if ($alreadyApplied) {
                return ['profile' => $locked, 'applied' => false, 'deduplicated' => true];
            }

            if ((int) $locked->revision !== $baseRevision) {
                throw new StaleProfileRevisionException(
                    "Stale base_revision {$baseRevision}; current revision is {$locked->revision}."
                );
            }

            $previousAlgorithm = $locked->inference_algorithm_version;
            $now = now();
            $evaluations = is_array($response['evaluations'] ?? null) ? $response['evaluations'] : [];
            $inferred = is_array($response['inferred'] ?? null) ? $response['inferred'] : [];
            $inferredByKey = [];
            foreach ($inferred as $bucket) {
                $inferredByKey[$this->keyOf(is_array($bucket) ? $bucket : [])] = $bucket;
            }
            $evidenceByKey = [];
            foreach ((array) ($request['evidence'] ?? []) as $row) {
                if (is_array($row)) {
                    $evidenceByKey[$this->keyOf($row)] = $row;
                }
            }
            [$preferredTerms, $avoidedTerms] = $this->explicitTerms($user);

            $evaluatedKeys = [];
            foreach ($evaluations as $evaluation) {
                if (! is_array($evaluation)) {
                    continue;
                }
                $key = $this->keyOf($evaluation);
                if (! $this->inScope($key, $scope, $scopedKeys)) {
                    continue;
                }
                $evaluatedKeys[$key] = true;
                $outcome = (string) ($evaluation['outcome'] ?? '');

                if ($outcome === 'emitted') {
                    $bucket = $inferredByKey[$key] ?? null;
                    if (is_array($bucket)) {
                        $this->upsertBucket($locked, $bucket, $response, $evidenceByKey[$key] ?? [], $batchId, $now);
                    }
                } elseif ($outcome === 'stale') {
                    $this->transition($locked, $key, 'stale', $now);
                } elseif ($outcome === 'suppressed_by_explicit') {
                    $this->transition($locked, $key, 'suppressed_by_explicit', $now);
                }
                // conflicting / insufficient / weak: snapshot stays as it was.
            }

            $batchNonempty = $evaluations !== [] || $inferred !== [];
            if ($batchNonempty) {
                $cutoff = $now->copy()->subDays(self::RECENCY_DAYS);
                foreach ($locked->inferredPreferences()->get() as $existing) {
                    $key = $this->keyOf([
                        'attribute_type' => $existing->attribute_type,
                        'attribute_value' => $existing->attribute_value,
                        'weather_bucket' => $existing->weather_bucket,
                        'activity_bucket' => $existing->activity_bucket,
                    ]);
                    if (isset($evaluatedKeys[$key]) || ! $this->inScope($key, $scope, $scopedKeys)) {
                        continue;
                    }

                    if ($previousAlgorithm !== null && (string) $response['algorithm_version'] !== $previousAlgorithm) {
                        $this->transitionRow($existing, 'superseded', $now);
                    } elseif ($this->isExplicitlySuppressed($existing, $preferredTerms, $avoidedTerms)) {
                        $this->transitionRow($existing, 'suppressed_by_explicit', $now);
                    } elseif (isset($evidenceByKey[$key])) {
                        $last = $evidenceByKey[$key]['last_evidence_at'] ?? null;
                        if (is_string($last) && strtotime($last) < $cutoff->timestamp) {
                            $this->transitionRow($existing, 'stale', $now);
                        }
                    }
                    // No evidence row for this key: absence proves nothing.
                }
            }

            $newRevision = (int) $locked->revision + 1;
            $locked->update([
                'revision' => $newRevision,
                'last_batch_id' => $batchId,
                'inference_algorithm_version' => (string) $response['algorithm_version'],
                'last_inference_at' => $now,
            ]);

            $locked->revisions()->create([
                'revision' => $newRevision,
                'batch_id' => $batchId,
                'algorithm_version' => (string) $response['algorithm_version'],
                'action' => 'applied',
                'summary' => [
                    'evaluations' => count($evaluations),
                    'inferred' => count($inferred),
                    'evaluation_scope' => $scope,
                ],
            ]);

            return ['profile' => $locked->fresh(), 'applied' => true, 'deduplicated' => false];
        });
        } catch (UniqueConstraintViolationException|QueryException $e) {
            // Concurrent first-create races surface here as unique violations
            // (profile/revision rows). The transaction rolled back wholly, so
            // retrying re-enters dedupe/revision checks cleanly. Permanent
            // errors are never retried.
            if (! $this->isUniqueViolation($e) && ! $this->isTransientDatabaseError($e)) {
                throw $e;
            }
            if (++$attempt >= 3) {
                throw $e;
            }
            usleep(50_000 * $attempt);
        }
        }
    }

    /**
     * Retention candidates only (no deletion): stale/superseded snapshots
     * whose status began more than $retentionDays ago. Valid snapshots are
     * never candidates, and revision metadata is never touched here.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, AiInferredPreference>
     */
    public function retentionCandidates(User $user, int $retentionDays = 90): \Illuminate\Database\Eloquent\Collection
    {
        if ($retentionDays < 0) {
            throw new \InvalidArgumentException('retentionDays must be >= 0.');
        }

        $profile = AiUserProfile::where('user_id', $user->id)->first();
        if ($profile === null) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        return $profile->inferredPreferences()
            ->whereIn('status', ['stale', 'superseded'])
            ->where('status_since', '<', now()->subDays($retentionDays))
            ->orderBy('status_since')
            ->get();
    }

    private function isUniqueViolation(\Throwable $e): bool
    {
        if ($e instanceof UniqueConstraintViolationException) {
            return true;
        }

        return $e instanceof QueryException && (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    private function isTransientDatabaseError(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? '');
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        if ($sqlState === '40001') {
            return true;
        }
        if (in_array($driverCode, [1205, 1213], true)) {
            return true;
        }

        return $sqlState === 'HY000' && in_array($driverCode, [5, 6], true);
    }

    /**
     * @param  array<string, mixed>  $bucket
     * @param  array<string, mixed>  $response
     * @param  array<string, mixed>  $evidenceRow
     */
    private function upsertBucket(AiUserProfile $profile, array $bucket, array $response, array $evidenceRow, string $batchId, $now): void
    {
        $keyAttributes = [
            'ai_user_profile_id' => $profile->id,
            'attribute_type' => (string) $bucket['attribute_type'],
            'attribute_value' => (string) $bucket['attribute_value'],
            'weather_bucket' => (string) $bucket['weather_bucket'],
            'activity_bucket' => (string) ($bucket['activity_bucket'] ?? 'any'),
        ];

        $existing = AiInferredPreference::where($keyAttributes)->first();
        $statusSince = ($existing !== null && $existing->status === 'valid')
            ? $existing->status_since
            : $now;

        AiInferredPreference::updateOrCreate($keyAttributes, [
            'direction' => (string) $bucket['direction'],
            'confidence_tier' => (string) $bucket['confidence_tier'],
            'positive_count' => (int) $bucket['positive_count'],
            'negative_count' => (int) $bucket['negative_count'],
            'consecutive_negative_count' => (int) $bucket['consecutive_negative_count'],
            'positive_ratio' => (float) $bucket['positive_ratio'],
            'negative_ratio' => (float) $bucket['negative_ratio'],
            'total_evidence' => (int) $bucket['total_evidence'],
            'source' => 'interaction-derived',
            'status' => 'valid',
            'algorithm_version' => (string) $response['algorithm_version'],
            'taxonomy_version' => (string) $response['taxonomy_version'],
            'batch_id' => $batchId,
            'last_evidence_at' => $evidenceRow['last_evidence_at'] ?? $now,
            'status_since' => $statusSince,
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function transition(AiUserProfile $profile, string $key, string $status, $now): void
    {
        [$type, $value, $weather, $activity] = explode('|', $key, 4);
        $row = AiInferredPreference::where([
            'ai_user_profile_id' => $profile->id,
            'attribute_type' => $type,
            'attribute_value' => $value,
            'weather_bucket' => $weather,
            'activity_bucket' => $activity,
        ])->first();

        if ($row !== null) {
            $this->transitionRow($row, $status, $now);
        }
    }

    private function transitionRow(AiInferredPreference $row, string $status, $now): void
    {
        if ($row->status !== $status) {
            $row->update(['status' => $status, 'status_since' => $now]);
        }
    }

    private function isExplicitlySuppressed(AiInferredPreference $row, array $preferred, array $avoided): bool
    {
        if ($row->attribute_type !== 'material') {
            return false;
        }
        $value = strtolower($row->attribute_value);

        return ($row->direction === 'positive' && in_array($value, $avoided, true))
            || ($row->direction === 'negative' && in_array($value, $preferred, true));
    }

    /**
     * @return array{0: list<string>, 1: list<string>}
     */
    private function explicitTerms(User $user): array
    {
        $profile = $user->comfortProfile;
        if ($profile === null) {
            return [[], []];
        }

        $normalize = static fn (mixed $terms): array => is_array($terms)
            ? array_values(array_map(static fn ($t): string => strtolower(trim((string) $t)), $terms))
            : [];

        return [
            $normalize($profile->preferred_materials ?? []),
            $normalize($profile->avoided_materials ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, true>
     */
    private function scopedKeySet(array $request): array
    {
        $set = [];
        foreach ((array) ($request['scoped_keys'] ?? []) as $key) {
            if (is_array($key)) {
                $set[$this->keyOf($key)] = true;
            }
        }

        return $set;
    }

    private function inScope(string $key, string $scope, array $scopedKeys): bool
    {
        return $scope !== 'partial' || isset($scopedKeys[$key]);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function keyOf(array $row): string
    {
        return implode('|', [
            (string) ($row['attribute_type'] ?? ''),
            (string) ($row['attribute_value'] ?? ''),
            (string) ($row['weather_bucket'] ?? ''),
            (string) ($row['activity_bucket'] ?? 'any'),
        ]);
    }
}
