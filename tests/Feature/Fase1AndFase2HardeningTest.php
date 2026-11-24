<?php

namespace Tests\Feature;

use App\Enums\FeedbackComfortStatus;
use App\Enums\FeedbackReasonTag;
use App\Enums\MaterialMatchStatus;
use App\Models\Feedback;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\User;
use App\Models\WeatherSnapshot;
use App\Services\Recommendation\OutfitRecommendationService;
use App\Services\Weather\BmkgWeatherService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class Fase1AndFase2HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_fase1_backed_enums_have_exact_prd_values(): void
    {
        $this->assertEquals([
            'compatible',
            'partial',
            'avoid_recommended',
            'insufficient_data',
        ], MaterialMatchStatus::values());

        $this->assertEquals([
            'comfortable',
            'uncomfortable',
            'not_worn',
        ], FeedbackComfortStatus::values());

        $this->assertEquals([
            'heat',
            'texture',
            'friction',
            'activity',
            'other',
        ], FeedbackReasonTag::values());
    }

    public function test_fase1_feedback_comfort_status_and_reason_tags_validation(): void
    {
        $demoUser = User::where('email', 'demo@skinaware.test')->first();

        $outfit = Outfit::create([
            'user_id' => $demoUser->id,
            'region_code' => '33.74.10.1001',
            'activity' => 'campus_work',
            'selected_garment_ids' => [1],
            'recommendation_reasons' => ['Kombinasi kasual'],
            'missing_data' => [],
        ]);

        // Invalid comfort status (e.g., 'acceptable' from old incorrect spec)
        $response = $this->actingAs($demoUser)->postJson(route('feedback.store'), [
            'outfit_id' => $outfit->id,
            'comfort_status' => 'acceptable',
            'reason_tags' => ['heat'],
        ]);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors('comfort_status');

        // Invalid reason tags
        $response = $this->actingAs($demoUser)->postJson(route('feedback.store'), [
            'outfit_id' => $outfit->id,
            'comfort_status' => 'comfortable',
            'reason_tags' => ['breathable'], // Invalid per PRD enum
        ]);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors('reason_tags.0');

        // Valid submission
        $response = $this->actingAs($demoUser)->postJson(route('feedback.store'), [
            'outfit_id' => $outfit->id,
            'comfort_status' => 'not_worn',
            'reason_tags' => ['heat', 'friction'],
        ]);
        $response->assertOk();

        $feedback = Feedback::where('outfit_id', $outfit->id)->first();
        $this->assertInstanceOf(FeedbackComfortStatus::class, $feedback->comfort_status);
        $this->assertEquals(FeedbackComfortStatus::NotWorn, $feedback->comfort_status);
        $this->assertEquals(['heat', 'friction'], $feedback->reason_tags);
    }

    public function test_fase1_exclude_garment_ids_filters_candidates_without_mutating_profile(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();
        $initialTriggers = $user->comfortProfile->trigger_preferences;
        $initialFits = $user->comfortProfile->fit_preferences;

        $allGarments = Garment::all();
        $excludedId = $allGarments->first()->id;

        $response = $this->actingAs($user)->postJson(route('outfits.generate'), [
            'region_code' => '33.74.10.1001',
            'activity' => 'campus_work',
            'exclude_garment_ids' => [$excludedId],
        ]);

        $response->assertOk();
        $data = $response->json();

        $this->assertEquals('success', $data['status']);

        // Assert excluded garment ID does not appear in any recommendations
        foreach ($data['recommendations'] as $rec) {
            $garmentIds = array_column($rec['garments'], 'id');
            $this->assertNotContains($excludedId, $garmentIds, "Garment {$excludedId} was expected to be excluded.");
        }

        // Assert comfort profile was NOT mutated
        $user->refresh();
        $this->assertEquals($initialTriggers, $user->comfortProfile->trigger_preferences);
        $this->assertEquals($initialFits, $user->comfortProfile->fit_preferences);
    }

    public function test_fase1_outerwear_and_hijab_categories_are_completely_optional(): void
    {
        $user = User::where('email', 'demo@skinaware.test')->first();
        $service = app(OutfitRecommendationService::class);

        // Delete all outerwear and hijab garments to test empty outerwear pool
        Garment::whereIn('category', ['outerwear', 'outer', 'hijab'])->delete();

        $this->assertEquals(0, Garment::whereIn('category', ['outerwear', 'outer', 'hijab'])->count());

        // Should execute seamlessly without throwing any exceptions
        $result = $service->getRecommendations($user, '33.74.10.1001', 'indoor_ac');

        $this->assertEquals('success', $result['status']);
        $this->assertNotEmpty($result['recommendations']);
    }

    public function test_fase1_do_no_harm_disclaimer_is_present_in_frontend_pages(): void
    {
        $disclaimer = 'Bukan alat medis, bukan penentu kondisi kulit, dan tidak menjamin keamanan universal bahan — seluruh saran berbasis preferensi kenyamanan yang kamu pilih';

        $welcomePath = resource_path('js/pages/welcome.tsx');
        $editProfilePath = resource_path('js/pages/comfort-profile/edit.tsx');
        $recommendPath = resource_path('js/pages/outfits/recommend.tsx');

        $this->assertFileExists($welcomePath);
        $this->assertFileExists($editProfilePath);
        $this->assertFileExists($recommendPath);

        $this->assertStringContainsString($disclaimer, File::get($welcomePath));
        $this->assertStringContainsString($disclaimer, File::get($editProfilePath));
        $this->assertStringContainsString($disclaimer, File::get($recommendPath));
    }

    public function test_fase1_openapi_enums_match_100_percent(): void
    {
        $openapiPath = public_path('openapi.yaml');
        $this->assertFileExists($openapiPath);
        $content = File::get($openapiPath);

        // MaterialMatchStatus enum in OpenAPI
        $this->assertStringContainsString('enum: [compatible, partial, avoid_recommended, insufficient_data]', $content);
        $this->assertStringNotContainsString('enum: [compatible, caution, avoid, insufficient_data]', $content);

        // FeedbackComfortStatus enum in OpenAPI
        $this->assertStringContainsString('enum: [comfortable, uncomfortable, not_worn]', $content);
        $this->assertStringNotContainsString('enum: [comfortable, acceptable, uncomfortable]', $content);

        // FeedbackReasonTag enum in OpenAPI
        $this->assertStringContainsString('enum: [heat, texture, friction, activity, other]', $content);

        // exclude_garment_ids documented
        $this->assertStringContainsString('exclude_garment_ids:', $content);
    }

    public function test_fase2_routes_have_throttle_middleware(): void
    {
        $routes = Route::getRoutes();

        // /internal/weather/{adm4Code?} has throttle:20,1
        $weatherRoute = $routes->getByName('weather.current');
        $this->assertNotNull($weatherRoute);
        $this->assertContains('throttle:20,1', $weatherRoute->middleware());

        // /internal/regions has throttle:60,1
        $regionsRoute = $routes->getByName('weather.regions');
        $this->assertNotNull($regionsRoute);
        $this->assertContains('throttle:60,1', $regionsRoute->middleware());

        // /planner/recommendations has throttle:30,1
        $recommendRoute = $routes->getByName('outfits.generate');
        $this->assertNotNull($recommendRoute);
        $this->assertContains('throttle:30,1', $recommendRoute->middleware());

        // /materials/match has throttle:30,1
        $matchRoute = $routes->getByName('materials.match');
        $this->assertNotNull($matchRoute);
        $this->assertContains('throttle:30,1', $matchRoute->middleware());

        // /feedback has throttle:20,1
        $feedbackRoute = $routes->getByName('feedback.store');
        $this->assertNotNull($feedbackRoute);
        $this->assertContains('throttle:20,1', $feedbackRoute->middleware());
    }

    public function test_fase2_bmkg_weather_service_180_minute_cache_threshold(): void
    {
        $service = app(BmkgWeatherService::class);
        $adm4Code = '33.74.10.1001';

        // Clear existing snapshots for clean testing
        WeatherSnapshot::where('region_code', $adm4Code)->delete();

        // Create a snapshot from 120 minutes ago (within 180 min threshold)
        $cachedSnapshot = WeatherSnapshot::create([
            'region_code' => $adm4Code,
            'temperature' => 28.5,
            'humidity' => 80,
            'weather_desc' => 'Cerah Berawan',
            'wind_speed' => 12.0,
            'analysis_date' => Carbon::now()->subMinutes(120),
            'forecast_time' => Carbon::now()->subMinutes(120),
            'fetched_at' => Carbon::now()->subMinutes(120),
            'raw_payload' => ['sample' => true],
        ]);

        // With snapshot within 180 minutes, it returns cached_fresh
        $result = $service->getWeatherWithMeta($adm4Code);

        $this->assertEquals('cached_fresh', $result['source_status']);
        $this->assertEquals(28.5, $result['temperature']);
        $this->assertFalse($result['is_stale']);

        // Now delete snapshot and create one from 200 minutes ago (beyond 180 min threshold)
        WeatherSnapshot::where('region_code', $adm4Code)->delete();
        WeatherSnapshot::create([
            'region_code' => $adm4Code,
            'temperature' => 24.0,
            'humidity' => 85,
            'weather_desc' => 'Hujan Sedang',
            'wind_speed' => 14.0,
            'analysis_date' => Carbon::now()->subMinutes(200),
            'forecast_time' => Carbon::now()->subMinutes(200),
            'fetched_at' => Carbon::now()->subMinutes(200),
            'raw_payload' => ['stale' => true],
        ]);

        // Beyond 180 min threshold, triggers live fetch (which returns 30.5 from BMKG mock)
        $result2 = $service->getWeatherWithMeta($adm4Code);

        $this->assertEquals('live', $result2['source_status']);
        $this->assertEquals(30.5, $result2['temperature']);
        $this->assertFalse($result2['is_stale']);
    }

    public function test_fase2_bmkg_force_refresh_with_5_minute_cooldown(): void
    {
        $service = app(BmkgWeatherService::class);
        $adm4Code = '33.74.10.1001';

        // Clear cooldown and existing snapshots
        Cache::forget("bmkg_cooldown_{$adm4Code}");
        WeatherSnapshot::where('region_code', $adm4Code)->delete();

        // Create fresh snapshot from 30 minutes ago
        WeatherSnapshot::create([
            'region_code' => $adm4Code,
            'temperature' => 25.0,
            'humidity' => 80,
            'weather_desc' => 'Hujan Ringan',
            'wind_speed' => 10.0,
            'analysis_date' => Carbon::now()->subMinutes(30),
            'forecast_time' => Carbon::now()->subMinutes(30),
            'fetched_at' => Carbon::now()->subMinutes(30),
            'raw_payload' => ['cached' => true],
        ]);

        // Force refresh=true with no active cooldown -> fetches live (30.5)
        $result = $service->getWeatherWithMeta($adm4Code, forceRefresh: true);
        $this->assertEquals('live', $result['source_status']);
        $this->assertEquals(30.5, $result['temperature']);
        $this->assertTrue(Cache::has("bmkg_cooldown_{$adm4Code}"));

        // Second force refresh=true with ACTIVE cooldown -> honors cooldown and uses cached_fresh (the one just saved at 30.5)
        $result2 = $service->getWeatherWithMeta($adm4Code, forceRefresh: true);
        $this->assertEquals('cached_fresh', $result2['source_status']);
        $this->assertEquals(30.5, $result2['temperature']);
    }

    public function test_fase2_regions_expanded_to_27_major_indonesian_regions(): void
    {
        $regionsPath = database_path('data/regions.json');
        $this->assertFileExists($regionsPath);

        $regions = json_decode(File::get($regionsPath), true);
        $this->assertGreaterThanOrEqual(25, count($regions));
        $this->assertLessThanOrEqual(30, count($regions));

        $cityNames = array_column($regions, 'city_name');
        $districtNames = array_column($regions, 'district_name');

        // Check required cities / districts
        $this->assertContains('Kota Semarang', $cityNames);
        $this->assertContains('Tembalang', $districtNames);
        $this->assertContains('Banyumanik', $districtNames);
        $this->assertContains('Kota Surabaya', $cityNames);
        $this->assertContains('Kabupaten Sidoarjo', $cityNames);
        $this->assertContains('Kota Malang', $cityNames);
        $this->assertContains('Kota Jakarta Pusat', $cityNames);
        $this->assertContains('Kota Jakarta Selatan', $cityNames);
        $this->assertContains('Kota Depok', $cityNames);
        $this->assertContains('Kota Bogor', $cityNames);
        $this->assertContains('Kota Bandung', $cityNames);
        $this->assertContains('Kota Yogyakarta', $cityNames);
        $this->assertContains('Kota Surakarta', $cityNames);
        $this->assertContains('Kota Denpasar', $cityNames);
        $this->assertContains('Kota Medan', $cityNames);
        $this->assertContains('Kota Palembang', $cityNames);
        $this->assertContains('Kota Makassar', $cityNames);
        $this->assertContains('Kota Balikpapan', $cityNames);
        $this->assertContains('Kota Pontianak', $cityNames);
        $this->assertContains('Kota Banjarmasin', $cityNames);
        $this->assertContains('Kota Manado', $cityNames);
    }
}
