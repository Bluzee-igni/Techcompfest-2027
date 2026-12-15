<?php

namespace App\Services\Python;

use App\Models\AiUserProfile;
use App\Models\RecommendationInteraction;
use App\Models\User;
use App\Services\Python\Exceptions\InvalidProfileInferenceResponseException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Orchestrates one profile-inference run (Stage 5.5):
 * aggregate evidence -> pseudonymize -> call Python -> validate -> persist
 * via SnapshotReconciliationService. Laravel owns identity, storage, and
 * revision state; Python only infers. No automatic retry: a failed run
 * persists nothing and the caller decides whether to start a new batch.
 */
class ProfileInferenceOrchestrator
{
    private const POLARITY = [
        'liked' => 1,
        'selected' => 1,
        'disliked' => -1,
        'rejected' => -1,
        // 'replaced' intentionally absent: unknown evidence, never negative.
    ];

    public function __construct(
        private readonly ProfileInferenceClient $client,
        private readonly SnapshotReconciliationService $reconciliation,
    ) {}

    /**
     * @param  list<array<string, string>>  $scopedKeys  {attribute_type, attribute_value, weather_bucket, activity_bucket?}
     * @return array{applied: bool, deduplicated: bool, revision: int, batch_id: string, inferred_count: int}
     */
    public function run(User $user, ?string $evaluationScope = null, array $scopedKeys = [], ?CarbonImmutable $cutoff = null): array
    {
        $this->assertProductUser($user);
        $secret = $this->requireSecret();

        $cutoff ??= CarbonImmutable::now();
        $scope = $evaluationScope ?? 'full_profile';
        if ($scope !== 'full_profile' && $scope !== 'partial') {
            throw new InvalidArgumentException("Unknown evaluation_scope '{$scope}'.");
        }
        if ($scope === 'partial' && $scopedKeys === []) {
            throw new InvalidArgumentException('Partial evaluation requires scoped_keys.');
        }

        $evidence = $this->aggregateEvidence($user, $cutoff);
        $request = [
            'contract_version' => 'inference-1',
            'request_id' => 'req-'.Str::uuid()->toString(),
            'batch_id' => (string) Str::uuid(),
            'base_revision' => (int) (AiUserProfile::where('user_id', $user->id)->value('revision') ?? 0),
            'evidence_cutoff' => $cutoff->toIso8601String(),
            'user_ref' => $this->pseudonymize('user', (string) $user->id, $secret),
            'evaluation_scope' => $scope,
            'evidence' => $evidence,
        ];

        if ($scope === 'partial') {
            $request['scoped_keys'] = array_values(array_map(static fn (array $k): array => [
                'attribute_type' => (string) $k['attribute_type'],
                'attribute_value' => (string) $k['attribute_value'],
                'weather_bucket' => (string) $k['weather_bucket'],
                'activity_bucket' => (string) ($k['activity_bucket'] ?? 'any'),
            ], $scopedKeys));
        }

        $explicit = $this->filteredExplicit($user, $evidence);
        if ($explicit !== null) {
            $request['explicit'] = $explicit;
        }

        $response = $this->client->infer($request);
        $this->assertResponseShape($response);

        $result = $this->reconciliation->apply($user, $request, $response);

        return [
            'applied' => $result['applied'],
            'deduplicated' => $result['deduplicated'],
            'revision' => (int) $result['profile']->revision,
            'batch_id' => $request['batch_id'],
            'inferred_count' => count($response['inferred'] ?? []),
        ];
    }

    private function assertProductUser(User $user): void
    {
        $email = strtolower(trim((string) ($user->email ?? '')));
        if ($email === '') {
            throw new InvalidArgumentException('Cannot run inference for an account without a determinable email.');
        }
        if (str_ends_with($email, '@evaluation.invalid')) {
            throw new InvalidArgumentException('Pilot evaluation accounts are excluded from profile inference.');
        }
        if (in_array($email, $this->facilitatorEmails(), true)) {
            throw new InvalidArgumentException('Facilitator accounts are excluded from profile inference.');
        }
        if (str_ends_with($email, '.test')) {
            throw new InvalidArgumentException('Demo/test accounts are excluded from profile inference.');
        }
    }

    /**
     * @return list<string>
     */
    private function facilitatorEmails(): array
    {
        $configured = config('recommendation.pilot_eval.facilitator_emails', ['pilot@eval.local']);
        if (! is_array($configured)) {
            return ['pilot@eval.local'];
        }
        $emails = [];
        foreach ($configured as $email) {
            $normalized = strtolower(trim((string) $email));
            if ($normalized !== '') {
                $emails[] = $normalized;
            }
        }

        return $emails === [] ? ['pilot@eval.local'] : $emails;
    }

    private function requireSecret(): string
    {
        $secret = config('skinfit_python.dataset_hmac_secret');
        if (! is_string($secret) || mb_strlen($secret) < 32) {
            throw new RuntimeException(
                'SKINFIT_DATASET_HMAC_SECRET (>= 32 chars) is required for profile inference pseudonymization.'
            );
        }

        return $secret;
    }

    private function pseudonymize(string $scope, string $identifier, string $secret): string
    {
        return 'u_'.substr(hash_hmac('sha256', $scope.':'.$identifier, $secret), 0, 32);
    }

    /**
     * Aggregate v2 interactions into evidence rows. Pilot rows (context
     * markers) are skipped; `replaced` and unknown types contribute nothing;
     * rows after the cutoff are excluded (temporal consistency).
     *
     * @return list<array<string, mixed>>
     */
    private function aggregateEvidence(User $user, CarbonImmutable $cutoff): array
    {
        $groups = [];

        $interactions = RecommendationInteraction::query()
            ->where('user_id', $user->id)
            ->where('catalog_version', 'v2')
            ->where('created_at', '<=', $cutoff)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($interactions as $interaction) {
            $polarity = self::POLARITY[$interaction->interaction_type] ?? null;
            if ($polarity === null) {
                continue; // replaced / unknown: never evidence
            }
            $context = is_array($interaction->context_snapshot) ? $interaction->context_snapshot : [];
            if (array_key_exists('pilot_respondent_id', $context) || array_key_exists('scenario_id', $context)) {
                continue;
            }

            $weather = $this->weatherBucket($context);
            $activity = $this->clean((string) ($context['activity_type'] ?? 'any')) ?? 'any';

            foreach ($this->attributePairs(is_array($interaction->attribute_snapshot) ? $interaction->attribute_snapshot : []) as [$type, $value]) {
                $key = implode('|', [$type, $value, $weather, $activity]);
                $groups[$key] ??= [
                    'attribute_type' => $type,
                    'attribute_value' => $value,
                    'weather_bucket' => $weather,
                    'activity_bucket' => $activity,
                    'positive_count' => 0,
                    'negative_count' => 0,
                    'consecutive_negative_count' => 0,
                    'last_evidence_at' => null,
                    '_polarities' => [],
                ];
                if ($polarity > 0) {
                    $groups[$key]['positive_count']++;
                } else {
                    $groups[$key]['negative_count']++;
                }
                $groups[$key]['_polarities'][] = $polarity;
                $at = $interaction->created_at;
                if ($at !== null && ($groups[$key]['last_evidence_at'] === null || $at->greaterThan($groups[$key]['last_evidence_at']))) {
                    $groups[$key]['last_evidence_at'] = $at;
                }
            }
        }

        ksort($groups);
        $rows = [];
        foreach ($groups as $group) {
            $streak = 0;
            foreach (array_reverse($group['_polarities']) as $polarity) {
                if ($polarity !== -1) {
                    break;
                }
                $streak++;
            }
            unset($group['_polarities']);
            $group['consecutive_negative_count'] = $streak;
            $group['last_evidence_at'] = $group['last_evidence_at']?->toIso8601String();
            $rows[] = $group;
        }

        return $rows;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function attributePairs(array $snapshot): array
    {
        $pairs = [];
        $materials = $snapshot['canonical_materials'] ?? $snapshot['material'] ?? [];
        if (is_array($materials)) {
            foreach ($materials as $material) {
                $value = $this->clean((string) $material);
                if ($value !== null) {
                    $pairs[] = ['material', $value];
                }
            }
        }
        $colors = $snapshot['color_families'] ?? $snapshot['color_family'] ?? [];
        if (is_array($colors)) {
            foreach ($colors as $color) {
                $value = $this->clean((string) $color);
                if ($value !== null) {
                    $pairs[] = ['color_family', $value];
                }
            }
        }
        foreach (['pattern', 'fit_type', 'outfit_type'] as $scalar) {
            if (isset($snapshot[$scalar])) {
                $value = $this->clean((string) $snapshot[$scalar]);
                if ($value !== null) {
                    $pairs[] = [$scalar, $value];
                }
            }
        }

        $unique = [];
        $seen = [];
        foreach ($pairs as [$type, $value]) {
            $key = $type.':'.$value;
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = [$type, $value];
            }
        }

        return $unique;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function weatherBucket(array $context): string
    {
        foreach (['feels_like_c', 'temperature_c'] as $key) {
            $value = $context[$key] ?? null;
            if (is_numeric($value)) {
                $temp = (float) $value;

                return $temp >= 28.0 ? 'hot' : ($temp <= 12.0 ? 'cold' : 'mild');
            }
        }

        return match ((string) ($context['weather_tag'] ?? '')) {
            'hot_humid' => 'hot',
            'rainy', 'cool_windy' => 'cold',
            'mild' => 'mild',
            default => 'unknown',
        };
    }

    /**
     * Explicit terms minimized to those intersecting evidence material values.
     *
     * @param  list<array<string, mixed>>  $evidence
     * @return array{preferred_materials: list<string>, avoided_materials: list<string>}|null
     */
    private function filteredExplicit(User $user, array $evidence): ?array
    {
        $profile = $user->comfortProfile;
        if ($profile === null) {
            return null;
        }

        $materialValues = [];
        foreach ($evidence as $row) {
            if (($row['attribute_type'] ?? null) === 'material') {
                $materialValues[strtolower((string) $row['attribute_value'])] = true;
            }
        }

        $filter = static function (mixed $terms) use ($materialValues): array {
            if (! is_array($terms)) {
                return [];
            }

            return array_values(array_filter(
                array_map(static fn ($t): string => trim((string) $t), $terms),
                static fn (string $t): bool => isset($materialValues[strtolower($t)]),
            ));
        };

        $preferred = $filter($profile->preferred_materials ?? []);
        $avoided = $filter($profile->avoided_materials ?? []);

        if ($preferred === [] && $avoided === []) {
            return null;
        }

        return ['preferred_materials' => $preferred, 'avoided_materials' => $avoided];
    }

    /**
     * Defense-in-depth shape check (the client already validates fully on
     * the real path; this guards mocked/alternate clients).
     *
     * @param  array<string, mixed>  $response
     */
    private function assertResponseShape(array $response): void
    {
        foreach (['batch_id', 'base_revision', 'inferred', 'evaluations'] as $key) {
            if (! array_key_exists($key, $response)) {
                throw new InvalidProfileInferenceResponseException(
                    "Profile inference response is missing '{$key}'.",
                );
            }
        }
    }

    private function clean(string $value): ?string
    {
        $normalized = strtolower(trim($value));

        return ($normalized === '' || $normalized === 'unknown') ? null : $normalized;
    }
}
