<?php

namespace App\Services\Python;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin HTTP adapter for POST /api/v1/rank.
 *
 * Transport only: sends the prepared contract payload with the service
 * token, no retry, and maps failures to generic exceptions. Payloads and
 * tokens are never logged here.
 */
class PythonRankClient
{
    /**
     * @param  array<string, mixed>  $request  Prepared RankRequest payload.
     * @return array<string, mixed> Decoded RankResponse payload on HTTP 200.
     */
    public function rank(array $request): array
    {
        $baseUrl = rtrim((string) config('skinfit_python.base_url', 'http://127.0.0.1:8000'), '/');
        $token = (string) (config('skinfit_python.service_token') ?? '');
        $timeout = (int) config('skinfit_python.rank_timeout_seconds', 2);
        if ($timeout <= 0) {
            $timeout = 2;
        }

        $headers = ['Accept' => 'application/json'];
        if ($token !== '') {
            $headers['X-Service-Token'] = $token;
        }

        try {
            $response = Http::withHeaders($headers)
                ->timeout($timeout)
                ->post($baseUrl.'/api/v1/rank', $request);
        } catch (ConnectionException) {
            throw new RuntimeException('Python rank request failed.');
        }

        if ($response->status() !== 200) {
            throw new RuntimeException('Python rank request failed with status '.$response->status().'.');
        }

        $body = $response->json();
        if (! is_array($body)) {
            throw new RuntimeException('Python rank response was not valid JSON.');
        }

        return $body;
    }
}
