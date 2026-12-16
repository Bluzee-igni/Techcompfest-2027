<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\Outfit;
use App\Models\Region;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SixStepFlowConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_exposes_profile_cache_signature_fields(): void
    {
        Region::create([
            'adm4_code' => '33.74.10.1001',
            'village_name' => 'Tembalang',
            'district_name' => 'Tembalang',
            'city_name' => 'Kota Semarang',
            'province_name' => 'Jawa Tengah',
        ]);

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'preferred_materials' => ['cotton'],
            'avoided_materials' => ['polyester'],
            'catalog_scope' => 'unisex',
            'default_region_code' => '33.74.10.1001',
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('hasComfortProfile', true)
                ->where('profileSummary.catalog_scope', 'unisex')
                ->where('profileSummary.preferred_materials', ['cotton'])
                ->where('profileSummary.avoided_materials', ['polyester'])
                ->has('profileSummary.updated_at')
            );
    }

    public function test_outfit_history_includes_v2_product_summaries_with_materials(): void
    {
        $product = V2Product::create([
            'product_id' => 'hist-v2-top',
            'source_dataset' => 'asos',
            'source_url' => 'https://example.test/hist-v2-top',
            'product_name' => 'Relaxed Linen Shirt',
            'category' => 'top',
            'target_gender' => 'unisex',
            'color_families' => ['white'],
            'fit_type' => 'loose',
            'pattern' => 'solid',
            'style_tags' => ['casual'],
            'seasons' => ['all'],
            'image_urls' => ['https://example.test/shirt.jpg'],
            'material_eligibility' => 'valid_unverified',
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
            'eligibility_reasons' => [],
            'provenance_summary' => [],
        ]);

        $section = V2MaterialSection::create([
            'v2_product_id' => $product->id,
            'section_id' => 'body',
            'section_name' => 'Body',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'likely_direct',
            'composition_total' => 100.0,
            'composition_completeness' => 'complete',
            'verification_status' => 'vendor_claim',
        ]);

        V2MaterialComponent::create([
            'v2_material_section_id' => $section->id,
            'canonical_material' => 'linen',
            'material_class' => 'natural_cellulose',
            'percentage' => 100.0,
            'base_fiber' => 'linen',
            'taxonomy_status' => 'canonical',
            'decomposition_status' => 'clean',
        ]);

        $user = User::factory()->create();
        $outfit = Outfit::create([
            'user_id' => $user->id,
            'catalog_version' => 'v2',
            'activity' => 'casual_outdoor',
            'selected_garment_ids' => [],
            'selected_v2_product_ids' => ['hist-v2-top'],
            'recommendation_reasons' => ['Adem di kulit'],
            'missing_data' => [],
            'v2_context' => ['outfit_type' => 'top'],
        ]);

        $this->actingAs($user)
            ->get('/outfits')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outfits/history')
                ->where('outfits.data.0.id', $outfit->id)
                ->where('outfits.data.0.v2_product_summaries.0.product_name', 'Relaxed Linen Shirt')
                ->where('outfits.data.0.v2_product_summaries.0.materials.0', 'linen')
            );
    }

    public function test_domain_actions_keep_session_status_intact(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/profile/comfort')
            ->put('/profile/comfort', [
                'trigger_preferences' => ['heat_sensitive'],
                'fit_preferences' => ['loose'],
                'catalog_scope' => 'all',
            ])
            ->assertRedirect('/profile/comfort')
            ->assertSessionHas('status', 'Profil preferensi kenyamanan berhasil diperbarui.');

        $outfit = Outfit::create([
            'user_id' => $user->id,
            'catalog_version' => 'v2',
            'activity' => 'casual_outdoor',
            'selected_garment_ids' => [],
            'selected_v2_product_ids' => [],
            'recommendation_reasons' => [],
            'missing_data' => [],
        ]);

        $this->actingAs($user)
            ->from("/outfits/{$outfit->id}")
            ->post('/feedback', [
                'outfit_id' => $outfit->id,
                'comfort_status' => 'uncomfortable',
                'reason_tags' => ['friction'],
            ])
            ->assertRedirect("/outfits/{$outfit->id}")
            ->assertSessionHas('status', 'Feedback tersimpan; kamu dapat memperbarui preferensi jika diperlukan.');
    }
}
