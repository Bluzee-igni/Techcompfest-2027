<?php

namespace App\Services\Weather;

use App\Models\Region;
use App\Models\WeatherSnapshot;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BmkgWeatherService
{
    /**
     * Get or fetch the latest weather snapshot for a specific region.
     */
    public function getWeatherSnapshot(string $adm4Code): WeatherSnapshot
    {
        // 1. Check if we have a fresh snapshot cached within the last 2 hours
        $existing = WeatherSnapshot::where('region_code', $adm4Code)
            ->where('fetched_at', '>=', Carbon::now()->subHours(2))
            ->latest('fetched_at')
            ->first();

        if ($existing) {
            return $existing;
        }

        // 2. Fetch from BMKG open weather API
        try {
            $response = Http::timeout(5)
                ->acceptJson()
                ->get('https://api.bmkg.go.id/publik/prakiraan-cuaca', [
                    'adm4' => $adm4Code,
                ]);

            if ($response->successful()) {
                $payload = $response->json();
                $snapshot = $this->parseAndStorePayload($adm4Code, $payload);
                if ($snapshot) {
                    return $snapshot;
                }
            }
        } catch (\Throwable $e) {
            Log::warning("BMKG API weather fetch failed for region {$adm4Code}: {$e->getMessage()}");
        }

        // 3. Fallback to latest existing snapshot if available
        $fallback = WeatherSnapshot::where('region_code', $adm4Code)
            ->latest('fetched_at')
            ->first();

        if ($fallback) {
            return $fallback;
        }

        // 4. Default safe regional snapshot if no prior data exists
        return $this->createDefaultSnapshot($adm4Code);
    }

    /**
     * Parse BMKG API payload and store a new snapshot.
     *
     * @param array<string, mixed> $payload
     */
    protected function parseAndStorePayload(string $adm4Code, array $payload): ?WeatherSnapshot
    {
        // BMKG payload structure typically contains:
        // data[0]['cuaca'] array of time slots or single forecast entries
        $cuacaList = $payload['data'][0]['cuaca'] ?? [];

        if (empty($cuacaList)) {
            return null;
        }

        // Find the closest forecast to the current hour
        $now = Carbon::now();
        $selectedSlot = null;
        $minDiff = PHP_INT_MAX;

        foreach ($cuacaList as $dayGroup) {
            // BMKG may group by day or provide flat array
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
    public function deriveWeatherTag(WeatherSnapshot $snapshot): string
    {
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
