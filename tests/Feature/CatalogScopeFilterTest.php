<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Services\Recommendation\V2\V2RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CatalogScopeFilterTest extends TestCase
{
    use RefreshDatabase;

    private function createProduct(string $productId, string $name, string $category, string $targetGender): V2Product
    {
        $product = V2Product::create([
            'product_id' => $productId,
            'source_dataset' => 'asos',
            'source_url' => "https://example.test/{$productId}",
            'product_name' => $name,
            'category' => $category,
            'target_gender' => $targetGender,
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

    public function test_migration_adds_target_gender_and_catalog_scope_columns_with_defaults(): void
    {
        $this->assertTrue(Schema::hasColumn('v2_products', 'target_gender'));
        $this->assertTrue(Schema::hasColumn('comfort_profiles', 'catalog_scope'));

        $user = User::factory()->create();
        $profile = ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
        ])->fresh();

        $this->assertSame('all', $profile->catalog_scope);

        $product = $this->createProduct('p-default', 'Default Cotton Top', 'top', 'women');
        $this->assertSame('women', $product->fresh()->target_gender);
    }

    public function test_default_all_scope_preserves_existing_results_including_women_and_unisex(): void
    {
        $this->createProduct('w-top-1', 'Women Cotton Top', 'top', 'women');
        $this->createProduct('w-bot-1', 'Women Cotton Trousers', 'bottom', 'women');
        $this->createProduct('u-top-1', 'COLLUSION Unisex Cotton Tee', 'top', 'unisex');
        $this->createProduct('u-bot-1', 'COLLUSION Unisex Cotton Joggers', 'bottom', 'unisex');

        $userNoProfile = User::factory()->create();
        $userAllScope = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $userAllScope->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'catalog_scope' => 'all',
        ]);

        /** @var V2RecommendationService $service */
        $service = app(V2RecommendationService::class);

        $resNoProfile = $service->getRecommendations($userNoProfile, null, 'casual_outdoor');
        $resAllScope = $service->getRecommendations($userAllScope, null, 'casual_outdoor');

        $idsNoProfile = collect($resNoProfile['recommendations'])
            ->flatMap(fn (array $rec) => array_column($rec['products'], 'product_id'))
            ->unique()
            ->values()
            ->all();

        $idsAllScope = collect($resAllScope['recommendations'])
            ->flatMap(fn (array $rec) => array_column($rec['products'], 'product_id'))
            ->unique()
            ->values()
            ->all();

        $this->assertSame('success', $resAllScope['status']);
        $this->assertSame($idsNoProfile, $idsAllScope);
        $this->assertContains('w-top-1', $idsAllScope);
    }

    public function test_unisex_catalog_scope_never_returns_women_products(): void
    {
        $this->createProduct('w-top-1', 'Women Cotton Blouse', 'top', 'women');
        $this->createProduct('w-bot-1', 'Women Cotton Skirt', 'bottom', 'women');
        $this->createProduct('w-dress-1', 'Women Cotton Midi Dress', 'one_piece', 'women');
        $this->createProduct('u-top-1', 'COLLUSION Unisex Cotton Tee', 'top', 'unisex');
        $this->createProduct('u-bot-1', 'New Balance Unisex Cotton Joggers', 'bottom', 'unisex');

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'catalog_scope' => 'unisex',
        ]);

        /** @var V2RecommendationService $service */
        $service = app(V2RecommendationService::class);
        $result = $service->getRecommendations($user, null, 'casual_outdoor');

        $this->assertSame('success', $result['status']);
        $returnedIds = collect($result['recommendations'])
            ->flatMap(fn (array $rec) => array_column($rec['products'], 'product_id'))
            ->unique()
            ->values()
            ->all();

        $this->assertNotEmpty($returnedIds);
        foreach ($returnedIds as $pid) {
            $gender = V2Product::where('product_id', $pid)->value('target_gender');
            $this->assertSame('unisex', $gender, "Product {$pid} should be unisex, got {$gender}");
        }
        $this->assertNotContains('w-top-1', $returnedIds);
        $this->assertNotContains('w-bot-1', $returnedIds);
        $this->assertNotContains('w-dress-1', $returnedIds);
    }

    public function test_comfort_profile_update_persists_catalog_scope_and_validates_values(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/profile/comfort', [
                'trigger_preferences' => ['heat_sensitive'],
                'fit_preferences' => ['loose'],
                'catalog_scope' => 'unisex',
            ])
            ->assertRedirect();

        $this->assertSame('unisex', $user->fresh()->comfortProfile->catalog_scope);

        $this->actingAs($user)
            ->put('/profile/comfort', [
                'trigger_preferences' => ['heat_sensitive'],
                'fit_preferences' => ['loose'],
                'catalog_scope' => 'invalid_scope',
            ])
            ->assertSessionHasErrors('catalog_scope');
    }

    public function test_import_command_reads_target_gender_and_defaults_to_women(): void
    {
        $tmpPath = storage_path('framework/testing/v2_scoped_test.json');
        @mkdir(dirname($tmpPath), 0775, true);
        file_put_contents($tmpPath, json_encode([
            [
                'product_id' => 'imp-u-1',
                'source_dataset' => 'asos',
                'source_url' => 'https://example.test/imp-u-1',
                'product_name' => 'COLLUSION Unisex Tee',
                'category' => 'top',
                'target_gender' => 'unisex',
                'eligibility' => ['material_eligibility' => 'valid_unverified', 'catalog_eligibility' => 'eligible'],
                'material_provenance' => ['formal_verification' => ['status' => 'not_ratified']],
                'material_sections' => [],
            ],
            [
                'product_id' => 'imp-w-1',
                'source_dataset' => 'asos',
                'source_url' => 'https://example.test/imp-w-1',
                'product_name' => 'ASOS Blouse',
                'category' => 'top',
                'eligibility' => ['material_eligibility' => 'valid_unverified', 'catalog_eligibility' => 'eligible'],
                'material_provenance' => ['formal_verification' => ['status' => 'not_ratified']],
                'material_sections' => [],
            ],
            [
                'product_id' => 'imp-u-inferred',
                'source_dataset' => 'asos',
                'source_url' => 'https://example.test/imp-u-inferred',
                'product_name' => 'Reclaimed Vintage Unisex Shirt',
                'category' => 'top',
                'eligibility' => ['material_eligibility' => 'valid_unverified', 'catalog_eligibility' => 'eligible'],
                'material_provenance' => ['formal_verification' => ['status' => 'not_ratified']],
                'material_sections' => [],
            ],
        ]));

        try {
            $this->artisan('catalog:import-v2', ['--path' => $tmpPath])
                ->assertSuccessful();

            $this->assertSame('unisex', V2Product::where('product_id', 'imp-u-1')->value('target_gender'));
            $this->assertSame('women', V2Product::where('product_id', 'imp-w-1')->value('target_gender'));
            $this->assertSame('unisex', V2Product::where('product_id', 'imp-u-inferred')->value('target_gender'));
        } finally {
            @unlink($tmpPath);
        }
    }
}
