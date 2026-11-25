<?php

namespace App\Services\Weather;

use App\Models\Region;
use App\Models\WeatherSnapshot;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BmkgWeatherService
{
    public const ATTRIBUTION = 'Data cuaca bersumber resmi dari Badan Meteorologi, Klimatologi, dan Geofisika (BMKG) Indonesia';

    /**
     * Get or fetch the latest weather snapshot with complete status metadata.
     *
     * @return array{
     *     snapshot: ?WeatherSnapshot,
     *     region_code: string,
     *     temperature: ?float,
     *     humidity: ?int,
     *     weather_desc: ?string,
     *     wind_speed: ?float,
     *     analysis_date: ?string,
     *     forecast_time: ?string,
     *     fetched_at: ?string,
     *     is_stale: bool,
     *     source_status: 'live'|'cached_fresh'|'fallback_stale'|'unavailable',
     *     attribution: string,
     *     weather_tag: string
     * }
     */
    public function getWeatherWithMeta(string $adm4Code, bool $forceRefresh = false): array
    {
        $startTime = hrtime(true);
        $cooldownKey = "bmkg_cooldown_{$adm4Code}";
        $canForceRefresh = $forceRefresh && ! Cache::has($cooldownKey);

        // 1. Check if we have a fresh snapshot cached within the last 180 minutes (3 hours)
        if (! $canForceRefresh) {
            $cachedFresh = WeatherSnapshot::where('region_code', $adm4Code)
                ->where('fetched_at', '>=', Carbon::now()->subMinutes(180))
                ->whereRaw("JSON_EXTRACT(raw_payload, '$.notice') IS NULL")
                ->latest('fetched_at')
                ->first();

            if ($cachedFresh) {
                $latencyMs = round((hrtime(true) - $startTime) / 1e6, 2);

                Log::info('BMKG weather retrieved from fresh cache', [
                    'region_code' => $adm4Code,
                    'source_status' => 'cached_fresh',
                    'http_status' => null,
                    'latency_ms' => $latencyMs,
                    'fetched_at' => $cachedFresh->fetched_at?->toIso8601String(),
                    'is_stale' => false,
                ]);

                return $this->formatResult($cachedFresh, 'cached_fresh', false, $adm4Code);
            }
        }

        // 2. Fetch live data from BMKG open weather API with Cache lock, connectTimeout(3), and timeout(5)
        $httpStatus = null;
        $lock = Cache::lock("bmkg_fetch_{$adm4Code}", 10);

        try {
            $liveSnapshot = $lock->get(function () use ($adm4Code, &$httpStatus) {
                // Double check if another process just finished fetching a fresh snapshot
                $recentlyFetched = WeatherSnapshot::where('region_code', $adm4Code)
                    ->where('fetched_at', '>=', Carbon::now()->subSeconds(30))
                    ->whereRaw("JSON_EXTRACT(raw_payload, '$.notice') IS NULL")
                    ->latest('fetched_at')
                    ->first();

                if ($recentlyFetched) {
                    return $recentlyFetched;
                }

                $response = Http::timeout(5)
                    ->connectTimeout(3)
                    ->acceptJson()
                    ->get('https://api.bmkg.go.id/publik/prakiraan-cuaca', [
                        'adm4' => $adm4Code,
                    ]);

                $httpStatus = $response->status();

                if ($response->successful()) {
                    $payload = $response->json();

                    return $this->parseAndStorePayload($adm4Code, $payload);
                }

                return null;
            });

            $latencyMs = round((hrtime(true) - $startTime) / 1e6, 2);

            if ($liveSnapshot) {
                Cache::put($cooldownKey, true, now()->addMinutes(5));

                Log::info('BMKG weather live fetch succeeded', [
                    'region_code' => $adm4Code,
                    'source_status' => 'live',
                    'http_status' => $httpStatus ?? 200,
                    'latency_ms' => $latencyMs,
                    'fetched_at' => $liveSnapshot->fetched_at?->toIso8601String(),
                    'is_stale' => false,
                ]);

                return $this->formatResult($liveSnapshot, 'live', false, $adm4Code);
            }
        } catch (\Throwable $e) {
            $latencyMs = round((hrtime(true) - $startTime) / 1e6, 2);

            Log::warning("BMKG API weather fetch failed for region {$adm4Code}: {$e->getMessage()}", [
                'region_code' => $adm4Code,
                'source_status' => 'unavailable',
                'http_status' => $httpStatus,
                'latency_ms' => $latencyMs,
                'fetched_at' => Carbon::now()->toIso8601String(),
                'is_stale' => true,
                'error' => $e->getMessage(),
            ]);
        }

        // 3. Fallback to latest existing snapshot if available in DB (fallback_stale)
        $fallbackStale = WeatherSnapshot::where('region_code', $adm4Code)
            ->latest('fetched_at')
            ->first();

        if ($fallbackStale) {
            $isNotice = ! empty($fallbackStale->raw_payload['notice']);
            $status = $isNotice ? 'unavailable' : 'fallback_stale';
            $latencyMs = round((hrtime(true) - $startTime) / 1e6, 2);

            Log::warning('BMKG weather using fallback snapshot', [
                'region_code' => $adm4Code,
                'source_status' => $status,
                'http_status' => $httpStatus,
                'latency_ms' => $latencyMs,
                'fetched_at' => $fallbackStale->fetched_at?->toIso8601String(),
                'is_stale' => true,
            ]);

            return $this->formatResult($fallbackStale, $status, true, $adm4Code);
        }

        // 4. If no record exists at all (unavailable)
        $defaultSnapshot = $this->createDefaultSnapshot($adm4Code);
        $latencyMs = round((hrtime(true) - $startTime) / 1e6, 2);

        Log::warning('BMKG weather unavailable, using default snapshot', [
            'region_code' => $adm4Code,
            'source_status' => 'unavailable',
            'http_status' => $httpStatus,
            'latency_ms' => $latencyMs,
            'fetched_at' => $defaultSnapshot->fetched_at?->toIso8601String(),
            'is_stale' => true,
        ]);

        return $this->formatResult($defaultSnapshot, 'unavailable', true, $adm4Code);
    }

    /**
     * Get or fetch the latest weather snapshot model for a region.
     */
    public function getWeatherSnapshot(string $adm4Code, bool $forceRefresh = false): WeatherSnapshot
    {
        $res = $this->getWeatherWithMeta($adm4Code, $forceRefresh);

        return $res['snapshot'] ?? $this->createDefaultSnapshot($adm4Code);
    }

    /**
     * Format result payload conforming to PRD specifications.
     */
    protected function formatResult(WeatherSnapshot $snapshot, string $sourceStatus, bool $isStale, string $adm4Code): array
    {
        return [
            'snapshot' => $snapshot,
            'region_code' => $adm4Code,
            'temperature' => $snapshot->temperature,
            'humidity' => $snapshot->humidity,
            'weather_desc' => $snapshot->weather_desc,
            'wind_speed' => $snapshot->wind_speed,
            'analysis_date' => $snapshot->analysis_date?->toIso8601String(),
            'forecast_time' => $snapshot->forecast_time?->toIso8601String(),
            'fetched_at' => $snapshot->fetched_at?->toIso8601String(),
            'is_stale' => $isStale,
            'source_status' => $sourceStatus,
            'attribution' => self::ATTRIBUTION,
            'weather_tag' => $this->deriveWeatherTag($snapshot),
        ];
    }

    /**
     * Parse BMKG API payload and store a new snapshot.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function parseAndStorePayload(string $adm4Code, array $payload): ?WeatherSnapshot
    {
        $cuacaList = $payload['data'][0]['cuaca'] ?? [];

        if (empty($cuacaList)) {
            return null;
        }

        $now = Carbon::now();
        $selectedSlot = null;
        $minDiff = PHP_INT_MAX;

        foreach ($cuacaList as $dayGroup) {
            $slots = isset($dayGroup[0]) && is_array($dayGroup) ? $dayGroup : [$dayGroup];

            foreach ($slots as $slot) {
                if (! isset($slot['local_datetime'])) {
                    continue;
                }
                $slotTime = Carbon::parse($slot['local_datetime']);
                $diff = abs($now->diffInSeconds($slotTime));
                if ($diff < $minDiff) {
                    $minDiff = $diff;
                    $selectedSlot = $slot;
                }
            }
        }

        if (! $selectedSlot) {
            $selectedSlot = $cuacaList[0][0] ?? $cuacaList[0];
        }

        $temperature = (float) ($selectedSlot['t'] ?? $selectedSlot['temperature'] ?? 29.0);
        $humidity = (int) ($selectedSlot['hu'] ?? $selectedSlot['humidity'] ?? 75);
        $weatherDesc = (string) ($selectedSlot['weather_desc'] ?? $selectedSlot['cuaca_desc'] ?? 'Cerah Berawan');
        $windSpeed = isset($selectedSlot['ws']) ? (float) $selectedSlot['ws'] : (isset($selectedSlot['wind_speed']) ? (float) $selectedSlot['wind_speed'] : 10.0);
        $forecastTime = isset($selectedSlot['local_datetime']) ? Carbon::parse($selectedSlot['local_datetime']) : Carbon::now();

        return WeatherSnapshot::create([
            'region_code' => $adm4Code,
            'temperature' => $temperature,
            'humidity' => $humidity,
            'weather_desc' => $weatherDesc,
            'wind_speed' => $windSpeed,
            'analysis_date' => Carbon::now(),
            'forecast_time' => $forecastTime,
            'fetched_at' => Carbon::now(),
            'raw_payload' => $payload,
        ]);
    }

    /**
     * Create a realistic default snapshot when BMKG API is unreachable.
     */
    protected function createDefaultSnapshot(string $adm4Code): WeatherSnapshot
    {
        return WeatherSnapshot::create([
            'region_code' => $adm4Code,
            'temperature' => 29.5,
            'humidity' => 78,
            'weather_desc' => 'Cerah Berawan',
            'wind_speed' => 9.0,
            'analysis_date' => Carbon::now(),
            'forecast_time' => Carbon::now(),
            'fetched_at' => Carbon::now(),
            'raw_payload' => ['notice' => 'Estimasi parameter cuaca regional saat koneksi BMKG belum terhubung.'],
        ]);
    }

    /**
     * Derive dominant weather tag from snapshot for outfit filtering.
     *
     * @return 'hot_humid'|'mild'|'cool_windy'|'rainy'
     */
    public function deriveWeatherTag(?WeatherSnapshot $snapshot): string
    {
        if (! $snapshot) {
            return 'mild';
        }

        $desc = strtolower($snapshot->weather_desc);
        if (str_contains($desc, 'hujan') || str_contains($desc, 'gerimis') || str_contains($desc, 'petir')) {
            return 'rainy';
        }

        if ($snapshot->temperature < 24.0 || ($snapshot->wind_speed !== null && $snapshot->wind_speed >= 22.0)) {
            return 'cool_windy';
        }

        if ($snapshot->temperature >= 30.0 || ($snapshot->temperature >= 27.5 && $snapshot->humidity >= 75)) {
            return 'hot_humid';
        }

        return 'mild';
    }
}
