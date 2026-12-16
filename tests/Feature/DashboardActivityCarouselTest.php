<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\Region;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Models\WeatherSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardActivityCarouselTest extends TestCase
{
    use RefreshDatabase;

    protected function seedV2Item(
        string $productId,
        string $category,
        ?string $subcategory,
        string $material = 'cotton'
    ): V2Product {
        $product = V2Product::create([
            'product_id' => $productId,
            'source_dataset' => 'asos',
            'source_url' => "https://example.com/{$productId}",
            'product_name' => "Item {$productId}",
            'category' => $category,
            'subcategory' => $subcategory,
            'brand' => 'SkinFitTest',
            'price_amount' => 150000,
            'price_currency' => 'IDR',
            'color_families' => ['navy'],
            'fit_type' => 'loose',
            'material_eligibility' => 'valid_unverified',
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
            'image_urls' => ["https://example.com/{$productId}.jpg"],
            'eligibility_reasons' => [],
            'provenance_summary' => [],
        ]);

        $section = V2MaterialSection::create([
            'v2_product_id' => $product->id,
            'section_id' => 'main',
            'section_name' => 'Bahan Utama',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'likely_direct',
            'composition_total' => 100.0,
            'composition_completeness' => 'complete_100',
            'verification_status' => 'unverified_extracted',
            'provenance' => [],
        ]);

        V2MaterialComponent::create([
            'v2_material_section_id' => $section->id,
            'canonical_material' => $material,
            'material_class' => 'fiber',
            'base_fiber' => $material,
            'percentage' => 100.0,
            'taxonomy_status' => 'canonical',
            'decomposition_status' => 'exact_base',
            'provenance' => [],
        ]);

        return $product;
    }

    protected function seedDefaultRegionWithWeather(): Region
    {
        $region = Region::create([
            'adm4_code' => '33.74.10.1001',
            'village_name' => 'Tembalang',
            'district_name' => 'Tembalang',
            'city_name' => 'Kota Semarang',
            'province_name' => 'Jawa Tengah',
        ]);

        WeatherSnapshot::create([
            'region_code' => $region->adm4_code,
            'temperature' => 27.0,
            'humidity' => 68,
            'weather_desc' => 'Cerah Berawan',
            'wind_speed' => 7.0,
            'analysis_date' => now(),
            'forecast_time' => now(),
            'fetched_at' => now(),
            'raw_payload' => ['source' => 'bmkg_test'],
        ]);

        return $region;
    }

    public function test_v2_recommendations_limit_parameter_returns_five_diverse_outfits_while_default_stays_three(): void
    {
        $this->seedDefaultRegionWithWeather();
        $user = User::factory()->create();

        for ($i = 1; $i <= 6; $i++) {
            $this->seedV2Item("top_{$i}", 'top', 'shirt');
            $this->seedV2Item("bot_{$i}", 'bottom', 'trousers');
        }

        $defaultRes = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'region_code' => '33.74.10.1001',
            'activity' => 'campus_work',
        ]);
        $defaultRes->assertOk();
        $this->assertCount(3, $defaultRes->json('recommendations'));

        $dashboardRes = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'region_code' => '33.74.10.1001',
            'activity' => 'campus_work',
            'limit' => 5,
        ]);
        $dashboardRes->assertOk();
        $recs = $dashboardRes->json('recommendations');
        $this->assertCount(5, $recs);

        $primaryIds = array_map(fn (array $rec) => $rec['products'][0]['product_id'], $recs);
        $this->assertCount(5, array_unique($primaryIds), 'Five returned outfits should not duplicate the same primary garment.');

        $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', ['limit' => 0])
            ->assertStatus(422);

        $this->actingAs($user)
            ->postJson('/planner/v2/recommendations', ['limit' => 11])
            ->assertStatus(422);
    }

    public function test_v2_recommendations_differentiate_formal_and_light_exercise_while_enforcing_hard_filter(): void
    {
        $this->seedDefaultRegionWithWeather();
        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['rough_texture'],
            'fit_preferences' => ['loose'],
            'avoided_materials' => ['wool'],
        ]);

        $this->seedV2Item('wool_blazer_excluded', 'top', 'blazer', 'wool');
        $this->seedV2Item('formal_shirt', 'top', 'shirt', 'cotton');
        $this->seedV2Item('formal_trousers', 'bottom', 'trousers', 'cotton');
        $this->seedV2Item('sport_top', 'top', 'sports top', 'cotton');
        $this->seedV2Item('sport_joggers', 'bottom', 'joggers', 'cotton');

        $formalRes = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'region_code' => '33.74.10.1001',
            'activity' => 'formal',
            'limit' => 5,
        ]);
        $formalRes->assertOk();
        $formalFirstIds = collect($formalRes->json('recommendations.0.products'))->pluck('product_id')->all();
        $allFormalIds = collect($formalRes->json('recommendations'))
            ->flatMap(fn (array $rec) => collect($rec['products'])->pluck('product_id'))
            ->all();

        $this->assertNotContains('wool_blazer_excluded', $allFormalIds);
        $this->assertSame(['formal_shirt', 'formal_trousers'], $formalFirstIds);

        $exerciseRes = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'region_code' => '33.74.10.1001',
            'activity' => 'light_exercise',
            'limit' => 5,
        ]);
        $exerciseRes->assertOk();
        $exerciseFirstIds = collect($exerciseRes->json('recommendations.0.products'))->pluck('product_id')->all();

        $this->assertSame(['sport_top', 'sport_joggers'], $exerciseFirstIds);
    }

    public function test_dashboard_provides_valid_fallback_region_when_user_has_no_comfort_profile(): void
    {
        $this->seedDefaultRegionWithWeather();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('dashboard')
            ->where('defaultRegion.adm4_code', '33.74.10.1001')
        );
    }
}
