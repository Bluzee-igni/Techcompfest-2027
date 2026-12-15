<?php

namespace Tests\Feature;

use App\Services\Python\Exceptions\InvalidProfileInferenceResponseException;
use App\Services\Python\Exceptions\ProfileInferenceAuthenticationException;
use App\Services\Python\Exceptions\ProfileInferenceConflictException;
use App\Services\Python\Exceptions\ProfileInferenceConnectionException;
use App\Services\Python\Exceptions\ProfileInferenceTimeoutException;
use App\Services\Python\Exceptions\ProfileInferenceUnavailableException;
use App\Services\Python\Exceptions\ProfileInferenceValidationException;
use App\Services\Python\ProfileInferenceClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Stage 5.3 adapter tests: synthetic payloads only, HTTP fully faked.
 * No database, no real Python server, no network.
 */
class ProfileInferenceClientTest extends TestCase
{
    private string $token = 'test-service-token-do-not-log-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('skinfit_python.base_url', 'http://127.0.0.1:8000');
        Config::set('skinfit_python.service_token', $this->token);
        Config::set('skinfit_python.timeout_seconds', 7);
        Config::set('skinfit_python.python_taxonomy_version', '1.0.0');
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'contract_version' => 'inference-1',
            'request_id' => 'req-ep-1',
            'batch_id' => 'batch-ep-1',
            'base_revision' => 3,
            'evidence_cutoff' => '2026-12-12T12:00:00+00:00',
            'user_ref' => 'u_pseudonym_echo_only',
            'expected_taxonomy_version' => '1.0.0',
            'explicit' => ['preferred_materials' => ['cotton'], 'avoided_materials' => []],
            'evaluation_scope' => 'full_profile',
            'evidence' => [[
                'attribute_type' => 'material',
                'attribute_value' => 'cotton',
                'weather_bucket' => 'hot',
                'activity_bucket' => 'any',
                'positive_count' => 8,
                'negative_count' => 1,
                'consecutive_negative_count' => 0,
                'last_evidence_at' => '2026-12-11T12:00:00+00:00',
            ]],
        ], $overrides);
    }

    private function validResponse(array $overrides = []): array
    {
        return array_merge([
            'contract_version' => 'inference-1',
            'request_id' => 'req-ep-1',
            'batch_id' => 'batch-ep-1',
            'base_revision' => 3,
            'evaluation_scope' => 'full_profile',
            'evidence_cutoff' => '2026-12-12T12:00:00+00:00',
            'user_ref' => 'u_pseudonym_echo_only',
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

    private function fakeJson(array $body, int $status = 200): void
    {
        Http::fake(['127.0.0.1:8000/*' => Http::response($body, $status)]);
    }

    public function test_sends_contract_request_with_token_header(): void
    {
        $this->fakeJson($this->validResponse());

        (new ProfileInferenceClient)->infer($this->payload());

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'http://127.0.0.1:8000/api/v1/profile/infer'
                && $request->header('X-Service-Token')[0] === $this->token
                && $request['batch_id'] === 'batch-ep-1'
                && $request['contract_version'] === 'inference-1'
                && count($request['evidence']) === 1;
        });
    }

    public function test_base_url_comes_from_config(): void
    {
        Config::set('skinfit_python.base_url', 'http://python.internal:9999');
        Http::fake(['python.internal:9999/*' => Http::response($this->validResponse(), 200)]);

        (new ProfileInferenceClient)->infer($this->payload());

        Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'http://python.internal:9999/api/v1/profile/infer'));
    }

    public function test_valid_response_is_returned(): void
    {
        $this->fakeJson($this->validResponse());

        $result = (new ProfileInferenceClient)->infer($this->payload());

        $this->assertSame('cotton', $result['inferred'][0]['attribute_value']);
        $this->assertSame('emitted', $result['evaluations'][0]['outcome']);
    }

    public function test_batch_id_mismatch_rejected(): void
    {
        $this->fakeJson($this->validResponse(['batch_id' => 'batch-other']));
        $this->expectException(InvalidProfileInferenceResponseException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_revision_mismatch_rejected(): void
    {
        $this->fakeJson($this->validResponse(['base_revision' => 99]));
        $this->expectException(InvalidProfileInferenceResponseException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_user_ref_mismatch_rejected(): void
    {
        $this->fakeJson($this->validResponse(['user_ref' => 'u_someone_else']));
        $this->expectException(InvalidProfileInferenceResponseException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_taxonomy_mismatch_rejected(): void
    {
        $this->fakeJson($this->validResponse(['taxonomy_version' => '2.0.0']));
        $this->expectException(InvalidProfileInferenceResponseException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_duplicate_evaluation_key_rejected(): void
    {
        $response = $this->validResponse();
        $response['evaluations'][] = $response['evaluations'][0];
        $this->fakeJson($response);
        $this->expectException(InvalidProfileInferenceResponseException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_missing_evaluation_key_rejected(): void
    {
        $this->fakeJson($this->validResponse(['evaluations' => []]));
        $this->expectException(InvalidProfileInferenceResponseException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_emitted_without_inferred_bucket_rejected(): void
    {
        $this->fakeJson($this->validResponse(['inferred' => []]));
        $this->expectException(InvalidProfileInferenceResponseException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_invalid_counts_and_ratios_rejected(): void
    {
        $badCount = $this->validResponse();
        $badCount['inferred'][0]['negative_count'] = -1;
        Http::fake(['127.0.0.1:8000/*' => Http::response($badCount, 200)]);
        try {
            (new ProfileInferenceClient)->infer($this->payload());
            $this->fail('Expected invalid response for negative count.');
        } catch (InvalidProfileInferenceResponseException) {
            $this->addToAssertionCount(1);
        }

        $badRatio = $this->validResponse();
        $badRatio['inferred'][0]['positive_ratio'] = 1.5;
        Http::fake(['127.0.0.1:8000/*' => Http::response($badRatio, 200)]);
        $this->expectException(InvalidProfileInferenceResponseException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_invalid_confidence_tier_rejected(): void
    {
        $response = $this->validResponse();
        $response['inferred'][0]['confidence_tier'] = 'weak';
        $this->fakeJson($response);
        $this->expectException(InvalidProfileInferenceResponseException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_401_maps_to_authentication_exception_without_token_leak(): void
    {
        $this->fakeJson(['code' => 'authentication_failed', 'message' => 'bad token', 'details' => null, 'request_id' => 'r1'], 401);

        try {
            (new ProfileInferenceClient)->infer($this->payload());
            $this->fail('Expected authentication exception.');
        } catch (ProfileInferenceAuthenticationException $e) {
            $this->assertStringNotContainsString($this->token, $e->getMessage());
            $this->assertSame('authentication_failed', $e->pythonCode);
        }
    }

    public function test_409_maps_to_conflict_exception(): void
    {
        $this->fakeJson(['code' => 'contract_version_mismatch', 'message' => 'nope', 'details' => null, 'request_id' => 'r1'], 409);

        try {
            (new ProfileInferenceClient)->infer($this->payload());
            $this->fail('Expected conflict exception.');
        } catch (ProfileInferenceConflictException $e) {
            $this->assertSame('contract_version_mismatch', $e->pythonCode);
            $this->assertSame(409, $e->status);
        }
    }

    public function test_413_and_422_map_to_validation_exception(): void
    {
        Http::fake(['127.0.0.1:8000/*' => Http::response(['code' => 'payload_too_large', 'message' => 'big', 'details' => null, 'request_id' => 'r1'], 413)]);
        try {
            (new ProfileInferenceClient)->infer($this->payload());
            $this->fail('Expected validation exception for 413.');
        } catch (ProfileInferenceValidationException $e) {
            $this->assertSame('payload_too_large', $e->pythonCode);
        }

        Http::fake(['127.0.0.1:8000/*' => Http::response(['code' => 'validation_error', 'message' => 'bad', 'details' => ['errors' => []], 'request_id' => 'r2'], 422)]);
        $this->expectException(ProfileInferenceValidationException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_503_maps_to_unavailable_exception(): void
    {
        $this->fakeJson(['code' => 'taxonomy_unavailable', 'message' => 'down', 'details' => null, 'request_id' => 'r1'], 503);
        $this->expectException(ProfileInferenceUnavailableException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_timeout_maps_to_timeout_exception(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $this->expectException(ProfileInferenceTimeoutException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_connection_error_maps_to_connection_exception(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('cURL error 7: Failed to connect');
        });

        $this->expectException(ProfileInferenceConnectionException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }

    public function test_malformed_json_response_rejected(): void
    {
        Http::fake(['127.0.0.1:8000/*' => Http::response('not-json', 200, ['Content-Type' => 'application/json'])]);

        $this->expectException(InvalidProfileInferenceResponseException::class);
        (new ProfileInferenceClient)->infer($this->payload());
    }
}
