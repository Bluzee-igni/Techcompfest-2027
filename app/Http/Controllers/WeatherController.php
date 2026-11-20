<?php

namespace App\Http\Controllers;

use App\Models\Region;
use App\Services\Weather\BmkgWeatherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WeatherController extends Controller
{
    public function __construct(
        protected BmkgWeatherService $weatherService
    ) {}

    /**
     * Search and autocomplete regions for BMKG weather.
     */
    public function regions(Request $request): JsonResponse
    {
        $query = trim((string) $request->input('q', ''));

        $regions = Region::query()
            ->when($query !== '', function ($builder) use ($query) {
                $builder->where('village_name', 'like', "%{$query}%")
                    ->orWhere('city_name', 'like', "%{$query}%")
                    ->orWhere('district_name', 'like', "%{$query}%")
                    ->orWhere('adm4_code', 'like', "{$query}%");
            })
            ->limit(20)
            ->get(['adm4_code', 'village_name', 'district_name', 'city_name', 'province_name']);

        return response()->json([
            'data' => $regions,
        ]);
    }

    /**
     * Get latest weather snapshot and derived tag for a region.
     */
    public function current(Request $request, string $adm4Code): JsonResponse
    {
        $region = Region::where('adm4_code', $adm4Code)->first();
        if (! $region) {
            return response()->json([
                'message' => 'Kode wilayah tidak ditemukan.',
            ], 404);
        }

        $snapshot = $this->weatherService->getWeatherSnapshot($adm4Code);
        $tag = $this->weatherService->deriveWeatherTag($snapshot);

        return response()->json([
            'region' => $region,
            'weather' => [
                'id' => $snapshot->id,
                'temperature' => $snapshot->temperature,
                'humidity' => $snapshot->humidity,
                'weather_desc' => $snapshot->weather_desc,
                'wind_speed' => $snapshot->wind_speed,
                'forecast_time' => $snapshot->forecast_time?->toIso8601String(),
                'fetched_at' => $snapshot->fetched_at?->toIso8601String(),
                'is_fallback' => ! empty($snapshot->raw_payload['notice']),
            ],
            'weather_tag' => $tag,
        ]);
    }
}
