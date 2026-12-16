<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\Garment;
use App\Models\Material;
use App\Models\Region;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Models\WeatherSnapshot;
use App\Services\Recommendation\OutfitFilterService;
use App\Services\Recommendation\OutfitRecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

class QaComplianceFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_simple_eight_char_password_passes_in_production_and_registers_to_onboarding(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Pengguna Baru',
            'email' => 'baru@example.com',
            'password' => 'simple88',
            'password_confirmation' => 'simple88',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('onboarding.show', absolute: false));

        $this->app->detectEnvironment(fn () => 'production');
        $validator = Validator::make(
            ['password' => 'simple88'],
            ['password' => [Password::default()]],
        );
        $this->app->detectEnvironment(fn () => 'testing');
        $this->assertFalse($validator->fails(), 'Simple 8-char password should pass default production rules');
    }

    public function test_v0_outfit_filter_never_bypasses_hard_filter_even_with_fewer_than_four_safe_items(): void
    {
        $roughWool = Material::create([
            'name' => 'Wol Kasar Uji',
            'composition' => '100% Wol',
            'texture' => 'rough',
            'weight_class' => 'heavy',
            'breathability_note' => 'low',
        ]);

        $softCotton = Material::create([
            'name' => 'Katun Halus Uji',
            'composition' => '100% Katun',
            'texture' => 'smooth',
            'weight_class' => 'light',
            'breathability_note' => 'high',
        ]);

        $unsafeTop = Garment::create([
            'name' => 'Sweter Wol Pemicu',
            'category' => 'top',
            'material_id' => $roughWool->id,
            'fit_type' => 'regular',
            'suitable_activities' => ['casual_outdoor'],
            'weather_tags' => ['mild'],
        ]);

        $safeTop = Garment::create([
            'name' => 'Kaos Katun Aman',
            'category' => 'top',
            'material_id' => $softCotton->id,
            'fit_type' => 'loose',
            'suitable_activities' => ['casual_outdoor'],
            'weather_tags' => ['mild'],
        ]);

        $safeBottom = Garment::create([
            'name' => 'Celana Katun Aman',
            'category' => 'bottom',
            'material_id' => $softCotton->id,
            'fit_type' => 'loose',
            'suitable_activities' => ['casual_outdoor'],
            'weather_tags' => ['mild'],
        ]);

        $profile = new ComfortProfile([
            'trigger_preferences' => ['rough_texture'],
            'fit_preferences' => ['loose'],
        ]);

        $filterService = app(OutfitFilterService::class);
        $candidates = $filterService->generateCandidateOutfits('casual_outdoor', 'mild', $profile);

        $this->assertCount(1, $candidates);
        $returnedIds = collect($candidates)->flatMap(fn (array $c) => collect($c['garments'])->pluck('id'))->all();
        $this->assertContains($safeTop->id, $returnedIds);
        $this->assertContains($safeBottom->id, $returnedIds);
        $this->assertNotContains($unsafeTop->id, $returnedIds);

        // Removing safeTop leaves 0 safe tops and 1 unsafe wool top: must return empty, never fall back to wool
        $safeTop->delete();
        $emptyCandidates = $filterService->generateCandidateOutfits('casual_outdoor', 'mild', $profile);
        $this->assertSame([], $emptyCandidates);

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['rough_texture'],
            'fit_preferences' => ['loose'],
        ]);
        $recommendationResult = app(OutfitRecommendationService::class)->getRecommendations(
            $user->fresh(),
            null,
            'casual_outdoor'
        );
        $this->assertSame('empty', $recommendationResult['status']);
    }

    public function test_unverified_user_can_delete_account_without_email_verification(): void
    {
        $user = User::factory()->unverified()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
        ]);

        $response = $this->actingAs($user)->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

        $response->assertRedirect('/');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('comfort_profiles', ['user_id' => $user->id]);
    }

    public function test_comfort_profile_update_accepts_empty_optional_fields(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->put('/profile/comfort', [
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'avoided_fits' => ['fitted'],
            'breathability_preference' => '',
            'preferred_materials' => ['katun'],
            'avoided_materials' => ['wol'],
            'preferred_colors' => ['navy'],
            'max_price' => '',
            'strict_price_filter' => false,
            'strict_exclude_all_layers' => false,
            'notes' => 'Nyaman untuk harian.',
            'default_region_code' => '',
        ]);

        $response->assertSessionHasNoErrors();

        $profile = ComfortProfile::where('user_id', $user->id)->firstOrFail();
        $this->assertNull($profile->breathability_preference);
        $this->assertNull($profile->default_region_code);
        $this->assertNull($profile->max_price);
        $this->assertSame(['fitted'], $profile->avoided_fits);
    }

    public function test_v2_recommendations_weather_context_includes_fetched_at_and_attribution(): void
    {
        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'default_region_code' => '33.74.10.1001',
        ]);

        $region = Region::create([
            'adm4_code' => '33.74.10.1001',
            'village_name' => 'Tembalang',
            'district_name' => 'Tembalang',
            'city_name' => 'Kota Semarang',
            'province_name' => 'Jawa Tengah',
        ]);

        WeatherSnapshot::create([
            'region_code' => $region->adm4_code,
            'temperature' => 29.0,
            'humidity' => 70,
            'weather_desc' => 'Cerah Berawan',
            'wind_speed' => 8.5,
            'analysis_date' => now(),
            'forecast_time' => now(),
            'fetched_at' => now(),
            'raw_payload' => ['source' => 'bmkg_test'],
        ]);

        $createV2Item = function (string $productId, string $name, string $category, string $material): void {
            $product = V2Product::create([
                'product_id' => $productId,
                'source_dataset' => 'asos',
                'source_url' => "https://example.com/{$productId}",
                'product_name' => $name,
                'category' => $category,
                'brand' => 'SkinFitTest',
                'price_amount' => 150000,
                'price_currency' => 'IDR',
                'color_families' => ['white'],
                'fit_type' => 'loose',
                'material_eligibility' => 'valid_unverified',
                'catalog_eligibility' => 'eligible',
                'formal_verification_status' => 'not_ratified',
                'image_urls' => [],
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
        };

        $createV2Item('v2_qa_top_1', 'Kemeja Katun Tembalang', 'top', 'cotton');
        $createV2Item('v2_qa_top_2', 'Blus Linen Undip', 'top', 'linen');
        $createV2Item('v2_qa_bottom', 'Celana Linen Nyaman', 'bottom', 'linen');

        $response = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
        ]);

        $response->assertOk();
        $response->assertJsonStructure([
            'weather' => [
                'region_code',
                'temperature',
                'humidity',
                'weather_desc',
                'fetched_at',
                'source_status',
                'is_stale',
                'attribution',
            ],
        ]);
        $this->assertNotEmpty($response->json('weather.fetched_at'));
        $this->assertNotEmpty($response->json('weather.attribution'));

        $swapped = $this->actingAs($user)->postJson('/planner/v2/recommendations', [
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
            'exclude_product_ids' => ['v2_qa_top_1'],
        ]);
        $swapped->assertOk();
        $returnedProductIds = collect($swapped->json('recommendations'))
            ->flatMap(fn (array $rec) => collect($rec['products'])->pluck('product_id'))
            ->all();
        $this->assertNotContains('v2_qa_top_1', $returnedProductIds);
    }
}
