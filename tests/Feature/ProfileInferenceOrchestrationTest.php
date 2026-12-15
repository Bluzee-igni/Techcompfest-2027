<?php

namespace Tests\Feature;

use App\Models\AiInferredPreference;
use App\Models\AiUserProfile;
use App\Models\ComfortProfile;
use App\Models\RecommendationInteraction;
use App\Models\User;
use App\Services\Python\Exceptions\InvalidProfileInferenceResponseException;
use App\Services\Python\Exceptions\ProfileInferenceTimeoutException;
use App\Services\Python\ProfileInferenceClient;
use App\Services\Python\ProfileInferenceOrchestrator;
use App\Services\Python\SnapshotReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Mockery;
use Tests\TestCase;

/**
 * Stage 5.5 orchestration tests: mocked Python client + one Http::fake
 * integration. Synthetic users/interactions only; no real network, no
 * production data.
 */
class ProfileInferenceOrchestrationTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-only-hmac-secret-for-orchestration-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('skinfit_python.dataset_hmac_secret', self::SECRET);
        Config::set('skinfit_python.base_url', 'http://127.0.0.1:8000');
        Config::set('skinfit_python.service_token', 'test-service-token-do-not-log-0123456789');
        Config::set('skinfit_python.python_taxonomy_version', '1.0.0');
    }

    private function userWithProfile(array $overrides = []): User
    {
        $user = User::factory()->create($overrides);
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'preferred_materials' => ['cotton', 'linen'],
            'avoided_materials' => ['wool'],
            'preferred_colors' => ['blue'],
        ]);

        return $user;
    }

    private function interact(User $user, string $type, string $item, array $snapshot = [], array $context = []): void
    {
        RecommendationInteraction::create([
            'user_id' => $user->id,
            'catalog_version' => 'v2',
            'interaction_type' => $type,
            'item_identifier' => $item,
            'context_snapshot' => $context === [] ? null : $context,
            'attribute_snapshot' => $snapshot === [] ? ['canonical_materials' => ['cotton']] : $snapshot,
        ]);
    }

    private function seedEvidence(User $user): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->interact($user, 'liked', 'synthetic-prod-a', context: ['temperature_c' => 35]);
        }
        $this->interact($user, 'disliked', 'synthetic-prod-a', context: ['temperature_c' => 35]);
        $this->interact($user, 'liked', 'synthetic-prod-b', ['canonical_materials' => ['wool']]);
        // Future-dated interaction: must be excluded by the cutoff.
        $future = RecommendationInteraction::create([
            'user_id' => $user->id,
            'catalog_version' => 'v2',
            'interaction_type' => 'liked',
            'item_identifier' => 'synthetic-prod-a',
            'attribute_snapshot' => ['canonical_materials' => ['cotton']],
        ]);
        $future->forceFill(['created_at' => now()->addDays(5)])->save();
    }

    private function echoResponse(array $request, array $overrides = []): array
    {
        return array_merge([
            'contract_version' => 'inference-1',
            'request_id' => $request['request_id'] ?? null,
            'batch_id' => $request['batch_id'],
            'base_revision' => $request['base_revision'],
            'evaluation_scope' => $request['evaluation_scope'],
            'evidence_cutoff' => $request['evidence_cutoff'],
            'user_ref' => $request['user_ref'],
            'algorithm_version' => 'preference-inference-1',
            'taxonomy_version' => '1.0.0',
            'inferred' => [[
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
            ]],
            'evaluations' => [[
                'attribute_type' => 'material',
                'attribute_value' => 'cotton',
                'weather_bucket' => 'hot',
                'activity_bucket' => 'any',
                'outcome' => 'emitted',
            ]],
        ], $overrides);
    }

    private function mockClientReturning(callable $responder): Mockery\MockInterface
    {
        $mock = Mockery::mock(ProfileInferenceClient::class);
        $mock->shouldReceive('infer')->once()->andReturnUsing($responder);
        $this->app->instance(ProfileInferenceClient::class, $mock);

        return $mock;
    }

    public function test_happy_path_builds_filtered_request_and_persists_snapshot(): void
    {
        $user = $this->userWithProfile();
        $this->seedEvidence($user);
        $captured = null;

        $this->mockClientReturning(function (array $request) use (&$captured): array {
            $captured = $request;

            return $this->echoResponse($request);
        });

        $result = app(ProfileInferenceOrchestrator::class)->run($user);

        $this->assertTrue($result['applied']);
        $this->assertSame(1, $result['revision']);
        // Pseudonymized, no identity/PII, evidence counts from DB aggregates.
        $this->assertStringStartsWith('u_', $captured['user_ref']);
        $this->assertStringNotContainsString('@', json_encode($captured, JSON_THROW_ON_ERROR));
        $cotton = collect($captured['evidence'])->firstWhere('attribute_value', 'cotton');
        $this->assertSame(8, $cotton['positive_count']); // future interaction excluded by cutoff
        $this->assertSame(1, $cotton['negative_count']);
        // Explicit minimized to evidence intersection: linen (preferred) not in evidence.
        $this->assertSame(['cotton'], $captured['explicit']['preferred_materials']);
        $this->assertSame(['wool'], $captured['explicit']['avoided_materials']);
        // Persistence happened via reconciliation.
        $this->assertSame('valid', AiInferredPreference::where('attribute_value', 'cotton')->first()->status);
        // Explicit profile untouched.
        $this->assertSame(['cotton', 'linen'], $user->comfortProfile->fresh()->preferred_materials);
    }

    public function test_pilot_and_facilitator_accounts_are_refused(): void
    {
        $pilot = User::factory()->create(['email' => 'pilot-eval-11111111-2222-4333-8444-555555555555@evaluation.invalid']);
        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);
        $mock = Mockery::mock(ProfileInferenceClient::class);
        $mock->shouldNotReceive('infer');
        $this->app->instance(ProfileInferenceClient::class, $mock);

        foreach ([$pilot, $facilitator] as $nonProduct) {
            try {
                app(ProfileInferenceOrchestrator::class)->run($nonProduct);
                $this->fail('Expected refusal for non-product account.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, AiUserProfile::count());
    }

    public function test_client_timeout_persists_nothing(): void
    {
        $user = $this->userWithProfile();
        $this->seedEvidence($user);
        $mock = Mockery::mock(ProfileInferenceClient::class);
        $mock->shouldReceive('infer')->once()->andThrow(new ProfileInferenceTimeoutException('timed out'));
        $this->app->instance(ProfileInferenceClient::class, $mock);

        $this->expectException(ProfileInferenceTimeoutException::class);
        try {
            app(ProfileInferenceOrchestrator::class)->run($user);
        } finally {
            $this->assertSame(0, AiUserProfile::count());
        }
    }

    public function test_malformed_response_persists_nothing(): void
    {
        $user = $this->userWithProfile();
        $this->seedEvidence($user);
        $this->mockClientReturning(fn (array $request): array => ['batch_id' => $request['batch_id']]);

        try {
            app(ProfileInferenceOrchestrator::class)->run($user);
            $this->fail('Expected invalid response exception.');
        } catch (InvalidProfileInferenceResponseException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, AiUserProfile::count());
    }

    public function test_empty_evidence_heartbeats_without_inferred_rows(): void
    {
        $user = $this->userWithProfile();
        $this->mockClientReturning(fn (array $request): array => $this->echoResponse($request, [
            'inferred' => [],
            'evaluations' => [],
        ]));

        $result = app(ProfileInferenceOrchestrator::class)->run($user);

        $this->assertTrue($result['applied']);
        $this->assertSame(0, AiInferredPreference::count());
        $this->assertSame(1, $result['revision']);
    }

    public function test_http_fake_integration_end_to_end(): void
    {
        $user = $this->userWithProfile();
        $this->seedEvidence($user);
        Http::fake(function ($request) {
            $data = $request->data();
            $response = $this->echoResponse($data);
            $response['evaluations'] = array_map(
                static fn (array $row): array => [
                    'attribute_type' => $row['attribute_type'],
                    'attribute_value' => $row['attribute_value'],
                    'weather_bucket' => $row['weather_bucket'],
                    'activity_bucket' => $row['activity_bucket'],
                    'outcome' => $row['attribute_value'] === 'cotton' ? 'emitted' : 'insufficient',
                ],
                $data['evidence'],
            );

            return Http::response($response, 200);
        });

        $result = app(ProfileInferenceOrchestrator::class)->run($user);

        $this->assertTrue($result['applied']);
        $this->assertSame('valid', AiInferredPreference::where('attribute_value', 'cotton')->first()->status);
        Http::assertSent(fn ($r): bool => str_contains($r->url(), '/api/v1/profile/infer')
            && ($r->header('X-Service-Token')[0] ?? '') === 'test-service-token-do-not-log-0123456789');
    }

    public function test_replaced_and_unknown_types_contribute_no_evidence(): void
    {
        $user = $this->userWithProfile();
        $this->interact($user, 'replaced', 'synthetic-prod-a');
        $this->interact($user, 'liked', 'synthetic-prod-a', context: ['temperature_c' => '35']);

        $captured = null;
        $this->mockClientReturning(function (array $request) use (&$captured): array {
            $captured = $request;

            return $this->echoResponse($request);
        });

        app(ProfileInferenceOrchestrator::class)->run($user);

        $cotton = collect($captured['evidence'])->firstWhere('attribute_value', 'cotton');
        $this->assertSame(1, $cotton['positive_count']); // only the liked event
        $this->assertSame(0, $cotton['negative_count']); // replaced is never negative evidence
        $this->assertSame('hot', $cotton['weather_bucket']); // numeric-string temperature accepted
    }

    public function test_missing_attribute_snapshot_contributes_nothing(): void
    {
        $user = $this->userWithProfile();
        RecommendationInteraction::create([
            'user_id' => $user->id,
            'catalog_version' => 'v2',
            'interaction_type' => 'liked',
            'item_identifier' => 'synthetic-prod-a',
            'attribute_snapshot' => null,
        ]);
        $captured = null;
        $this->mockClientReturning(function (array $request) use (&$captured): array {
            $captured = $request;

            return $this->echoResponse($request, ['inferred' => [], 'evaluations' => []]);
        });

        app(ProfileInferenceOrchestrator::class)->run($user);

        $this->assertSame([], $captured['evidence']);
    }
}
