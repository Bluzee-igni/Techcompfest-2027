<?php

namespace App\Services\Python;

use App\Services\Python\Exceptions\InvalidProfileInferenceResponseException;
use App\Services\Python\Exceptions\ProfileInferenceAuthenticationException;
use App\Services\Python\Exceptions\ProfileInferenceConflictException;
use App\Services\Python\Exceptions\ProfileInferenceConnectionException;
use App\Services\Python\Exceptions\ProfileInferenceTimeoutException;
use App\Services\Python\Exceptions\ProfileInferenceUnavailableException;
use App\Services\Python\Exceptions\ProfileInferenceValidationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Thin HTTP adapter for POST /api/v1/profile/infer (Stage 5.3).
 *
 * Transport only: the caller prepares the B-1 request array; this client
 * sends it, maps transport/HTTP failures onto typed exceptions, and
 * strictly validates the response before returning anything. No inference
 * logic, no database access, no automatic retry (retry policy is OPEN),
 * and no logging of payloads, evidence, or the service token.
 */
class ProfileInferenceClient
{
    /**
     * @param  array<string, mixed>  $request  Prepared B-1 InferenceRequest payload.
     * @return array<string, mixed> Validated InferenceResponse payload.
     */
    public function infer(array $request): array
    {
        $baseUrl = rtrim((string) config('skinfit_python.base_url', 'http://127.0.0.1:8000'), '/');
        $token = (string) (config('skinfit_python.service_token') ?? '');
        $timeout = (int) config('skinfit_python.timeout_seconds', 5);
        if ($timeout <= 0) {
            $timeout = 5;
        }

        $headers = ['Accept' => 'application/json'];
        if ($token !== '') {
            $headers['X-Service-Token'] = $token;
        }

        try {
            $response = Http::withHeaders($headers)
                ->timeout($timeout)
                ->post($baseUrl.'/api/v1/profile/infer', $request);
        } catch (ConnectionException $e) {
            $message = strtolower($e->getMessage());
            if (str_contains($message, 'timed out') || str_contains($message, 'timeout')) {
                throw new ProfileInferenceTimeoutException('Python profile inference timed out.');
            }

            throw new ProfileInferenceConnectionException('Could not connect to the Python profile inference service.');
        }

        $status = $response->status();
        $body = $response->json();
        $pythonCode = is_array($body) && isset($body['code']) ? (string) $body['code'] : null;
        $pythonMessage = is_array($body) && isset($body['message']) ? (string) $body['message'] : 'Python inference request failed.';

        if ($status === 401) {
            throw new ProfileInferenceAuthenticationException($pythonMessage, $status, $pythonCode);
        }
        if ($status === 409) {
            throw new ProfileInferenceConflictException($pythonMessage, $status, $pythonCode);
        }
        if ($status === 413 || $status === 422) {
            throw new ProfileInferenceValidationException($pythonMessage, $status, $pythonCode);
        }
        if ($status >= 500) {
            throw new ProfileInferenceUnavailableException($pythonMessage, $status, $pythonCode);
        }
        if ($status !== 200) {
            throw new ProfileInferenceValidationException($pythonMessage, $status, $pythonCode);
        }
        if (! is_array($body)) {
            throw new InvalidProfileInferenceResponseException('Profile inference response was not valid JSON.', $status);
        }

        $this->validateResponse($body, $request);

        return $body;
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  array<string, mixed>  $request
     */
    private function validateResponse(array $response, array $request): void
    {
        foreach (['contract_version', 'batch_id', 'base_revision', 'evaluation_scope', 'evidence_cutoff', 'user_ref', 'algorithm_version', 'taxonomy_version', 'inferred', 'evaluations'] as $key) {
            if (! array_key_exists($key, $response)) {
                throw new InvalidProfileInferenceResponseException("Profile inference response is missing '{$key}'.", 200);
            }
        }

        if ($response['contract_version'] !== 'inference-1') {
            throw new InvalidProfileInferenceResponseException('Profile inference response has an unsupported contract_version.', 200);
        }
        if ((string) $response['batch_id'] !== (string) ($request['batch_id'] ?? '')) {
            throw new InvalidProfileInferenceResponseException('Profile inference response batch_id does not match the request.', 200);
        }
        if ((int) $response['base_revision'] !== (int) ($request['base_revision'] ?? -1)) {
            throw new InvalidProfileInferenceResponseException('Profile inference response base_revision does not match the request.', 200);
        }
        if ((string) $response['user_ref'] !== (string) ($request['user_ref'] ?? '')) {
            throw new InvalidProfileInferenceResponseException('Profile inference response user_ref does not match the request.', 200);
        }
        if ((string) $response['evaluation_scope'] !== (string) ($request['evaluation_scope'] ?? 'full_profile')) {
            throw new InvalidProfileInferenceResponseException('Profile inference response evaluation_scope does not match the request.', 200);
        }
        if (strtotime((string) $response['evidence_cutoff']) !== strtotime((string) ($request['evidence_cutoff'] ?? ''))) {
            throw new InvalidProfileInferenceResponseException('Profile inference response evidence_cutoff does not match the request.', 200);
        }
        if (($request['request_id'] ?? null) !== null && ($response['request_id'] ?? null) !== $request['request_id']) {
            throw new InvalidProfileInferenceResponseException('Profile inference response request_id does not match the request.', 200);
        }
        if (! is_string($response['algorithm_version']) || trim($response['algorithm_version']) === '') {
            throw new InvalidProfileInferenceResponseException('Profile inference response algorithm_version must be a non-empty string.', 200);
        }

        $expectedTaxonomy = config('skinfit_python.python_taxonomy_version');
        if (is_string($expectedTaxonomy) && trim($expectedTaxonomy) !== '' && (string) $response['taxonomy_version'] !== trim($expectedTaxonomy)) {
            throw new InvalidProfileInferenceResponseException('Profile inference response taxonomy_version does not match the configured pin.', 200);
        }

        if (! is_array($response['inferred']) || ! is_array($response['evaluations'])) {
            throw new InvalidProfileInferenceResponseException('Profile inference inferred/evaluations must be arrays.', 200);
        }

        $evidenceKeys = [];
        foreach ((array) $request['evidence'] as $row) {
            $evidenceKeys[$this->keyOf(is_array($row) ? $row : [])] = true;
        }

        $evaluationKeys = [];
        $emittedKeys = [];
        foreach ($response['evaluations'] as $evaluation) {
            if (! is_array($evaluation)) {
                throw new InvalidProfileInferenceResponseException('Profile inference evaluation entry must be an object.', 200);
            }
            foreach (['attribute_type', 'attribute_value', 'weather_bucket', 'activity_bucket', 'outcome'] as $key) {
                if (! array_key_exists($key, $evaluation)) {
                    throw new InvalidProfileInferenceResponseException("Profile inference evaluation is missing '{$key}'.", 200);
                }
            }
            $outcome = (string) $evaluation['outcome'];
            if (! in_array($outcome, ['emitted', 'conflicting', 'stale', 'insufficient', 'weak', 'suppressed_by_explicit'], true)) {
                throw new InvalidProfileInferenceResponseException("Unknown evaluation outcome '{$outcome}'.", 200);
            }
            $key = $this->keyOf($evaluation);
            if (isset($evaluationKeys[$key])) {
                throw new InvalidProfileInferenceResponseException('Duplicate evaluation key in profile inference response.', 200);
            }
            $evaluationKeys[$key] = true;
            if ($outcome === 'emitted') {
                $emittedKeys[$key] = true;
            }
        }

        if ($evaluationKeys != $evidenceKeys) {
            throw new InvalidProfileInferenceResponseException('Profile inference evaluations must cover exactly the submitted evidence keys.', 200);
        }

        $inferredKeys = [];
        foreach ($response['inferred'] as $item) {
            if (! is_array($item)) {
                throw new InvalidProfileInferenceResponseException('Profile inference inferred entry must be an object.', 200);
            }
            foreach (['attribute_type', 'attribute_value', 'weather_bucket', 'activity_bucket', 'direction', 'confidence_tier', 'positive_count', 'negative_count', 'consecutive_negative_count', 'positive_ratio', 'negative_ratio', 'total_evidence'] as $key) {
                if (! array_key_exists($key, $item)) {
                    throw new InvalidProfileInferenceResponseException("Profile inference inferred entry is missing '{$key}'.", 200);
                }
            }
            if ($item['confidence_tier'] !== 'strong') {
                throw new InvalidProfileInferenceResponseException('Profile inference confidence_tier must be strong.', 200);
            }
            if (! in_array($item['direction'], ['positive', 'negative'], true)) {
                throw new InvalidProfileInferenceResponseException('Profile inference direction is invalid.', 200);
            }
            foreach (['positive_count', 'negative_count', 'consecutive_negative_count', 'total_evidence'] as $countKey) {
                if (! is_int($item[$countKey]) || $item[$countKey] < 0) {
                    throw new InvalidProfileInferenceResponseException("Profile inference {$countKey} must be a non-negative integer.", 200);
                }
            }
            if ($item['consecutive_negative_count'] > $item['negative_count']) {
                throw new InvalidProfileInferenceResponseException('Profile inference consecutive_negative_count exceeds negative_count.', 200);
            }
            if ($item['total_evidence'] !== $item['positive_count'] + $item['negative_count']) {
                throw new InvalidProfileInferenceResponseException('Profile inference total_evidence does not equal the sum of counts.', 200);
            }
            foreach (['positive_ratio', 'negative_ratio'] as $ratioKey) {
                $ratio = $item[$ratioKey];
                if (! is_numeric($ratio) || ! is_finite((float) $ratio) || (float) $ratio < 0.0 || (float) $ratio > 1.0) {
                    throw new InvalidProfileInferenceResponseException("Profile inference {$ratioKey} must be a finite number in [0,1].", 200);
                }
            }
            $total = $item['total_evidence'];
            if ($total > 0) {
                if (abs((float) $item['positive_ratio'] - $item['positive_count'] / $total) > 1e-6
                    || abs((float) $item['negative_ratio'] - $item['negative_count'] / $total) > 1e-6) {
                    throw new InvalidProfileInferenceResponseException('Profile inference ratios do not match the counts.', 200);
                }
            }

            $key = $this->keyOf($item);
            if (isset($inferredKeys[$key])) {
                throw new InvalidProfileInferenceResponseException('Duplicate inferred bucket key in profile inference response.', 200);
            }
            $inferredKeys[$key] = true;
        }

        if ($inferredKeys != $emittedKeys) {
            throw new InvalidProfileInferenceResponseException('Profile inference emitted evaluations do not match inferred buckets.', 200);
        }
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
