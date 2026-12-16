<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\Region;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Models\WeatherSnapshot;
use App\Services\Recommendation\V2\V2RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfficeScoringTest extends TestCase
{
    use RefreshDatabase;

    private function createProduct(
        string $productId,
        string $name,
        string $category,
        ?string $subcategory = null
    ): V2Product {
        $product = V2Product::create([
            'product_id' => $productId,
            'source_dataset' => 'asos',
            'source_url' => "https://example.test/{$productId}",
            'product_name' => $name,
            'category' => $category,
            'subcategory' => $subcategory,
            'target_gender' => 'women',
            'color_families' => ['neutral'],
            'fit_type' => 'regular',
            'pattern' => 'solid',
            'style_tags' => ['casual'],
            'seasons' => ['all'],
            'image_urls' => [],
            'material_eligibility' => 'valid_unverified',
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
            'eligibility_reasons' => [],
            'provenance_summary' => [],
        ]);

        $section = V2MaterialSection::create([
            'v2_product_id' => $product->id,
            'section_id' => "{$productId}_body",
            'section_name' => 'body',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'likely_direct',
            'composition_total' => 100.0,
            'composition_completeness' => 'complete',
            'verification_status' => 'vendor_claim',
        ]);

        V2MaterialComponent::create([
            'v2_material_section_id' => $section->id,
            'canonical_material' => 'cotton',
            'material_class' => 'natural_cellulose',
            'percentage' => 100.0,
            'base_fiber' => 'cotton',
            'taxonomy_status' => 'canonical',
            'decomposition_status' => 'clean',
        ]);

        return $product;
    }

    private function seedWeather(string $adm4Code, float $tempC, int $humidity): void
    {
        Region::create([
            'adm4_code' => $adm4Code,
            'province_name' => 'Jawa Tengah',
            'city_name' => 'Kota Semarang',
            'district_name' => 'Tembalang',
            'village_name' => 'Tembalang',
        ]);

        WeatherSnapshot::create([
            'region_code' => $adm4Code,
            'temperature' => $tempC,
            'humidity' => $humidity,
            'weather_desc' => $tempC >= 30.0 ? 'Cerah Terik' : 'Berawan',
            'forecast_time' => now(),
            'fetched_at' => now(),
        ]);
    }

    public function test_t_shirt_is_not_treated_as_shirt_for_office_scoring(): void
    {
        $service = app(V2RecommendationService::class);
        $method = new \ReflectionMethod($service, 'scoreActivitySuitability');
        $method->setAccessible(true);

        $tshirt = $method->invoke($service, 'top', 't-shirt', 'formal', 'mild', 'ASOS DESIGN oversized t-shirt in black');
        $shirt = $method->invoke($service, 'top', 'top', 'formal', 'mild', 'ASOS DESIGN tailored cotton shirt in white');
        $party = $method->invoke($service, 'one_piece', 'maxi dress', 'formal', 'mild', 'ASOS DESIGN satin maxi dress in black');
        $shirtDress = $method->invoke($service, 'one_piece', 'dress', 'formal', 'mild', 'Noisy May shirt dress in navy');

        $this->assertFalse($tshirt['matched']);
        $this->assertLessThan(0, $tshirt['score']);

        $this->assertTrue($shirt['matched']);
        $this->assertGreaterThan(0, $shirt['score']);

        $this->assertLessThan(-5.0, $party['score']);
        $this->assertGreaterThan(0.0, $shirtDress['score']);
    }

    public function test_party_one_piece_does_not_enter_top_3_when_office_top_and_bottom_exist(): void
    {
        config(['skinfit_python.rank_enabled' => false]);
        $this->seedWeather('33.74.10.1001', 26.0, 65);

        $this->createProduct('off-top-1', 'Tailored Cotton Shirt White', 'top', 'top');
        $this->createProduct('off-top-2', 'Office Silk Blouse Cream', 'top', 'top');
        $this->createProduct('off-top-3', 'Oxford Button Shirt Blue', 'top', 'top');
        $this->createProduct('off-bot-1', 'Tailored Suit Trousers Black', 'bottom', 'bottom');
        $this->createProduct('off-bot-2', 'Slim Chino Trousers Navy', 'bottom', 'bottom');
        $this->createProduct('off-bot-3', 'Tailored Pleated Trousers Grey', 'bottom', 'bottom');
        $this->createProduct('party-1', 'Satin Maxi Dress Champagne', 'one_piece', 'maxi dress');
        $this->createProduct('party-2', 'Scoop Back Midi Dress Black', 'one_piece', 'midi dress');
        $this->createProduct('party-3', 'Mini Slip Dress Emerald', 'one_piece', 'mini dress');

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => ['regular'],
        ]);

        /** @var V2RecommendationService $service */
        $service = app(V2RecommendationService::class);

        foreach (['campus_work', 'formal'] as $activity) {
            $res = $service->getRecommendations($user, '33.74.10.1001', $activity);
            $this->assertSame('success', $res['status']);
            $top3Ids = collect($res['recommendations'])
                ->flatMap(fn (array $rec) => array_column($rec['products'], 'product_id'))
                ->all();

            $this->assertNotContains('party-1', $top3Ids);
            $this->assertNotContains('party-2', $top3Ids);
            $this->assertNotContains('party-3', $top3Ids);
            $this->assertContains('off-top-1', $top3Ids);
            $this->assertContains('off-bot-1', $top3Ids);
        }
    }

    public function test_formal_hot_humid_does_not_force_blazer_while_mild_includes_blazer(): void
    {
        config(['skinfit_python.rank_enabled' => false]);
        $this->seedWeather('33.74.10.1002', 33.0, 82);
        $this->seedWeather('33.74.10.1003', 25.0, 62);

        $this->createProduct('f-top-1', 'Tailored Cotton Shirt White', 'top', 'top');
        $this->createProduct('f-bot-1', 'Tailored Suit Trousers Black', 'bottom', 'bottom');
        $this->createProduct('f-out-1', 'Tailored Linen Blazer Navy', 'outer', 'blazer');

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => ['regular'],
        ]);

        /** @var V2RecommendationService $service */
        $service = app(V2RecommendationService::class);

        $hotRes = $service->getRecommendations($user, '33.74.10.1002', 'formal');
        $this->assertSame('success', $hotRes['status']);
        $this->assertSame('top_bottom', $hotRes['recommendations'][0]['outfit_type']);

        $mildRes = $service->getRecommendations($user, '33.74.10.1003', 'formal');
        $this->assertSame('success', $mildRes['status']);
        $this->assertSame('top_bottom_outer', $mildRes['recommendations'][0]['outfit_type']);
    }

    public function test_office_scoring_output_is_deterministic(): void
    {
        config(['skinfit_python.rank_enabled' => false]);
        $this->seedWeather('33.74.10.1004', 26.0, 65);

        $this->createProduct('det-top-1', 'Tailored Cotton Shirt White', 'top', 'top');
        $this->createProduct('det-top-2', 'Office Blouse Blue', 'top', 'top');
        $this->createProduct('det-bot-1', 'Tailored Suit Trousers Black', 'bottom', 'bottom');
        $this->createProduct('det-out-1', 'Longline Blazer Charcoal', 'outer', 'blazer');

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => ['regular'],
        ]);

        /** @var V2RecommendationService $service */
        $service = app(V2RecommendationService::class);
        $run1 = $service->getRecommendations($user, '33.74.10.1004', 'formal');
        $run2 = $service->getRecommendations($user, '33.74.10.1004', 'formal');

        $ids1 = array_map(fn (array $r) => array_column($r['products'], 'product_id'), $run1['recommendations']);
        $ids2 = array_map(fn (array $r) => array_column($r['products'], 'product_id'), $run2['recommendations']);

        $this->assertSame($ids1, $ids2);
    }
}
