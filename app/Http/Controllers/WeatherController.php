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
    public function current(Request $request, ?string $adm4Code = null): JsonResponse
    {
        $code = $adm4Code ?? (string) $request->input('adm4', '');

        if (empty($code)) {
            return response()->json([
                'message' => 'Parameter kode wilayah (adm4) wajib disertakan.',
                'errors' => [
                    'adm4_code' => ['Parameter kode wilayah adm4 wajib disertakan.'],
                ],
            ], 422);
        }

        $region = Region::where('adm4_code', $code)->first();
        if (! $region) {
            return response()->json([
                'message' => 'Kode wilayah tidak valid.',
                'errors' => [
                    'adm4_code' => ['Kode wilayah adm4 tidak ditemukan dalam referensi BMKG.'],
                ],
            ], 422);
        }

        $forceRefresh = $request->boolean('force_refresh', false);
        $result = $this->weatherService->getWeatherWithMeta($code, $forceRefresh);
        $snapshot = $result['snapshot'];

        return response()->json([
            'region' => $region,
            'weather' => [
                'id' => $snapshot?->id,
                'temperature' => $result['temperature'],
                'humidity' => $result['humidity'],
                'weather_desc' => $result['weather_desc'],
                'wind_speed' => $result['wind_speed'],
                'forecast_time' => $result['forecast_time'],
                'analysis_date' => $result['analysis_date'],
                'fetched_at' => $result['fetched_at'],
                'is_stale' => $result['is_stale'],
                'source_status' => $result['source_status'],
            ],
            'weather_tag' => $result['weather_tag'],
            'attribution' => $result['attribution'],
        ]);
    }
}
