<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\Garment;
use App\Models\Material;
use App\Models\Outfit;
use App\Models\Region;
use App\Models\User;
use App\Models\WeatherSnapshot;
use App\Services\Material\MaterialMatchingService;
use App\Services\Recommendation\OutfitFilterService;
use App\Services\Recommendation\OutfitRecommendationService;
use App\Services\Weather\BmkgWeatherService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class SkinAwareBackendTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_populate_required_static_and_demo_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThanOrEqual(10, Material::count());
        $this->assertGreaterThanOrEqual(16, Garment::count());
        $this->assertGreaterThanOrEqual(15, Region::count());

        $demoUser = User::where('email', 'demo@skinaware.test')->first();
        $this->assertNotNull($demoUser);
        $this->assertNotNull($demoUser->comfortProfile);
        $this->assertContains('heat_sensitive', $demoUser->comfortProfile->trigger_preferences);
    }

    public function test_material_matching_anti_hallucination_records_missing_data(): void
    {
        $materialWithMissingData = Material::create([
            'name' => 'Bahan Uji Coba Tanpa Atribut',
            'composition' => null,
            'texture' => null,
            'weight_class' => null,
            'breathability_note' => null,
        ]);

        $garment = Garment::create([
            'name' => 'Baju Eksperimental',
            'category' => 'top',
            'material_id' => $materialWithMissingData->id,
            'fit_type' => 'regular',
            'suitable_activities' => ['casual_outdoor'],
            'weather_tags' => ['hot_humid'],
        ]);

        $profile = new ComfortProfile([
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
        ]);

        $service = app(MaterialMatchingService::class);
        $result = $service->evaluate($garment, $profile);

        $this->assertNotEmpty($result['missing_data']);
        $missingAttrs = $result['missing_data'][0]['missing_attributes'];
        $this->assertContains('komposisi serat', $missingAttrs);
        $this->assertContains('tekstur permukaan', $missingAttrs);
        $this->assertContains('kelas bobot kain', $missingAttrs);
        $this->assertContains('sirkulasi udara (breathability)', $missingAttrs);
    }

    public function test_material_matching_evaluates_heat_and_texture_comfort(): void
    {
        $breathableMaterial = Material::create([
            'name' => 'Katun Combed Super Halus',
            'composition' => '100% Cotton',
            'texture' => 'smooth',
            'weight_class' => 'light',
            'breathability_note' => 'high',
        ]);

        $garment = Garment::create([
            'name' => 'Kaos Katun Lembut',
            'category' => 'top',
            'material_id' => $breathableMaterial->id,
            'fit_type' => 'loose',
            'suitable_activities' => ['casual_outdoor'],
            'weather_tags' => ['hot_humid'],
        ]);

        $profile = new ComfortProfile([
            'trigger_preferences' => ['heat_sensitive', 'rough_texture'],
            'fit_preferences' => ['loose'],
        ]);

        $service = app(MaterialMatchingService::class);
        $result = $service->evaluate($garment, $profile);

        $this->assertTrue($result['is_compatible']);
        $this->assertFalse($result['avoid_recommended']);
        $this->assertEmpty($result['missing_data']);
        $this->assertGreaterThan(10, $result['alignment_weight']);

        $allReasons = implode(' ', $result['reasons']);
        $this->assertStringContainsString('sirkulasi udara baik', $allReasons);
        $this->assertStringContainsString('halus', $allReasons);
        $this->assertStringContainsString('longgar', $allReasons);
    }

    public function test_hard_filter_excludes_avoid_recommended_garments(): void
    {
        $roughWool = Material::create([
            'name' => 'Wol Kasar Uji',
            'composition' => '100% Wool',
            'texture' => 'rough',
            'weight_class' => 'heavy',
            'breathability_note' => 'moderate',
        ]);

        $softCotton = Material::create([
            'name' => 'Katun Halus Uji',
            'composition' => '100% Cotton',
            'texture' => 'smooth',
            'weight_class' => 'light',
            'breathability_note' => 'high',
        ]);

        $roughGarment = Garment::create([
            'name' => 'Sweater Wol Kasar',
            'category' => 'top',
            'material_id' => $roughWool->id,
            'fit_type' => 'regular',
            'suitable_activities' => ['casual_outdoor'],
            'weather_tags' => ['mild'],
        ]);

        $cottonGarment = Garment::create([
            'name' => 'Kaos Katun Halus',
            'category' => 'top',
            'material_id' => $softCotton->id,
            'fit_type' => 'loose',
            'suitable_activities' => ['casual_outdoor'],
            'weather_tags' => ['mild'],
        ]);

        // Provide pants to make valid combinations
        Garment::create([
            'name' => 'Celana Katun Santai',
            'category' => 'bottom',
            'material_id' => $softCotton->id,
            'fit_type' => 'loose',
            'suitable_activities' => ['casual_outdoor'],
            'weather_tags' => ['mild'],
        ]);

        // Add 2 more items so pool doesn't fall back due to small size
        Garment::create([
            'name' => 'Kemeja Katun Cadangan',
            'category' => 'top',
            'material_id' => $softCotton->id,
            'fit_type' => 'loose',
            'suitable_activities' => ['casual_outdoor'],
            'weather_tags' => ['mild'],
        ]);
        Garment::create([
            'name' => 'Celana Chino Cadangan',
            'category' => 'bottom',
            'material_id' => $softCotton->id,
            'fit_type' => 'regular',
            'suitable_activities' => ['casual_outdoor'],
            'weather_tags' => ['mild'],
        ]);

        $profile = new ComfortProfile([
            'trigger_preferences' => ['rough_texture'],
            'fit_preferences' => ['loose'],
        ]);

        $filterService = app(OutfitFilterService::class);
        $candidates = $filterService->generateCandidateOutfits('casual_outdoor', 'mild', $profile);

        // Verify roughGarment was hard-filtered out due to avoid_recommended
        foreach ($candidates as $candidate) {
            foreach ($candidate['garments'] as $g) {
                $this->assertNotEquals($roughGarment->id, $g->id, 'Garment with avoid_recommended must be excluded by hard filter');
            }
        }
    }

    public function test_weather_service_creates_snapshot_and_derives_tags(): void
    {
        $region = Region::create([
            'adm4_code' => '33.74.10.1001',
            'village_name' => 'Tembalang',
            'district_name' => 'Tembalang',
            'city_name' => 'Kota Semarang',
            'province_name' => 'Jawa Tengah',
        ]);

        $weatherService = app(BmkgWeatherService::class);
        $snapshot = $weatherService->getWeatherSnapshot($region->adm4_code);

        $this->assertNotNull($snapshot);
        $this->assertEquals($region->adm4_code, $snapshot->region_code);

        // Test weather tag derivation
        $hotSnapshot = new WeatherSnapshot(['temperature' => 32.0, 'humidity' => 80, 'weather_desc' => 'Cerah']);
        $this->assertEquals('hot_humid', $weatherService->deriveWeatherTag($hotSnapshot));

        $rainySnapshot = new WeatherSnapshot(['temperature' => 25.0, 'humidity' => 90, 'weather_desc' => 'Hujan Sedang']);
        $this->assertEquals('rainy', $weatherService->deriveWeatherTag($rainySnapshot));

        $coolSnapshot = new WeatherSnapshot(['temperature' => 21.0, 'humidity' => 60, 'weather_desc' => 'Berawan']);
        $this->assertEquals('cool_windy', $weatherService->deriveWeatherTag($coolSnapshot));
    }

    public function test_outfit_recommendation_pipeline_end_to_end(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'demo@skinaware.test')->first();
        $recommendationService = app(OutfitRecommendationService::class);

        $result = $recommendationService->getRecommendations($user, '33.74.10.1001', 'casual_outdoor');

        $this->assertArrayHasKey('region_code', $result);
        $this->assertArrayHasKey('weather', $result);
        $this->assertArrayHasKey('weather_tag', $result);
        $this->assertArrayHasKey('recommendations', $result);
        $this->assertNotEmpty($result['recommendations']);

        $firstRec = $result['recommendations'][0];
        $this->assertNotEmpty($firstRec['garments']);
        $this->assertNotEmpty($firstRec['reasons']);
        $this->assertArrayHasKey('headline', $firstRec);

        // Verify explainability does not contain forbidden medical words or fake percentages
        foreach ($firstRec['reasons'] as $reason) {
            $this->assertStringNotContainsString('% cocok', $reason);
            $this->assertStringNotContainsString('diagnosis', strtolower($reason));
            $this->assertStringNotContainsString('penyakit', strtolower($reason));
            $this->assertStringNotContainsString('alergi', strtolower($reason));
        }

        // Test saving selected outfit
        $garmentIds = array_map(fn ($g) => $g->id, $firstRec['garments']);
        $savedOutfit = $recommendationService->saveSelectedOutfit(
            $user,
            '33.74.10.1001',
            'casual_outdoor',
            $garmentIds,
            $result['weather']['id'],
            $firstRec['reasons'],
            $firstRec['missing_data']
        );

        $this->assertDatabaseHas('outfits', [
            'id' => $savedOutfit->id,
            'user_id' => $user->id,
            'region_code' => '33.74.10.1001',
        ]);
    }

    public function test_policies_prevent_idor_cross_account_access(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $profileA = ComfortProfile::create([
            'user_id' => $userA->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
        ]);

        $outfitA = Outfit::create([
            'user_id' => $userA->id,
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
            'selected_garment_ids' => [1, 2],
            'recommendation_reasons' => ['Kombinasi nyaman'],
            'missing_data' => [],
        ]);

        // User A can view and update their own profile
        $this->assertTrue(Gate::forUser($userA)->allows('view', $profileA));
        $this->assertTrue(Gate::forUser($userA)->allows('update', $profileA));
        $this->assertTrue(Gate::forUser($userA)->allows('view', $outfitA));

        // User B CANNOT view or update user A's profile or outfit (IDOR prevention)
        $this->assertFalse(Gate::forUser($userB)->allows('view', $profileA));
        $this->assertFalse(Gate::forUser($userB)->allows('update', $profileA));
        $this->assertFalse(Gate::forUser($userB)->allows('view', $outfitA));
    }
}
