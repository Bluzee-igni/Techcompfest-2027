<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\Feedback;
use App\Models\Outfit;
use App\Models\Region;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Services\Recommendation\V2\V2OutfitPersistenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SavedOutfitMixMatchTest extends TestCase
{
    use RefreshDatabase;

    private function createRegion(string $adm4 = '33.74.10.1001'): Region
    {
        return Region::firstOrCreate(
            ['adm4_code' => $adm4],
            [
                'province_name' => 'Jawa Tengah',
                'city_name' => 'Kota Semarang',
                'district_name' => 'Tembalang',
                'village_name' => 'Tembalang',
            ]
        );
    }

    private function createProduct(
        string $productId,
        string $category,
        string $name,
        string $canonicalMaterial = 'cotton',
        string $materialEligibility = 'valid_unverified'
    ): V2Product {
        $product = V2Product::create([
            'product_id' => $productId,
            'source_dataset' => 'asos',
            'source_url' => "https://example.com/{$productId}",
            'product_name' => $name,
            'category' => $category,
            'subcategory' => $category === 'bottom' ? 'trousers' : 'shirt',
            'brand' => 'SkinFitTest',
            'price_amount' => 45.0,
            'color_families' => ['black'],
            'material_eligibility' => $materialEligibility,
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
            'image_urls' => ["https://example.com/img/{$productId}.jpg"],
            'eligibility_reasons' => [],
            'provenance_summary' => [],
        ]);

        $section = V2MaterialSection::create([
            'v2_product_id' => $product->id,
            'section_id' => 'sec_01_main',
            'section_name' => 'main',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'likely_direct',
            'composition_total' => 100.0,
            'composition_completeness' => 'complete_100',
            'verification_status' => 'unverified_extracted',
            'provenance' => [],
        ]);

        V2MaterialComponent::create([
            'v2_material_section_id' => $section->id,
            'canonical_material' => $canonicalMaterial,
            'material_class' => 'fiber',
            'percentage' => 100.0,
            'base_fiber' => $canonicalMaterial,
            'taxonomy_status' => 'canonical',
            'decomposition_status' => 'exact_base',
            'provenance' => [],
        ]);

        return $product;
    }

    private function saveOutfitForUser(
        User $user,
        array $productIds,
        string $outfitType = 'top_bottom',
        string $activity = 'campus_work',
        string $regionCode = '33.74.10.1001'
    ): Outfit {
        /** @var V2OutfitPersistenceService $service */
        $service = app(V2OutfitPersistenceService::class);
        $result = $service->saveOutfit(
            $user,
            $regionCode,
            $activity,
            $productIds,
            [
                'outfit_type' => $outfitType,
                'mode' => 'personalized',
                'weather_source_type' => 'fallback_mild',
                'weather_tag' => 'mild',
            ],
            null,
            ['Alasan awal yang aman.'],
            []
        );

        return $result['outfit'];
    }

    public function test_owner_can_open_saved_outfit_customize_and_receives_scoped_wardrobe_candidates(): void
    {
        $this->createRegion();

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        ComfortProfile::create([
            'user_id' => $owner->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'default_region_code' => '33.74.10.1001',
        ]);
        ComfortProfile::create([
            'user_id' => $otherUser->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'default_region_code' => '33.74.10.1001',
        ]);

        $top1 = $this->createProduct('owner-top-1', 'top', 'Kemeja Katun 1', 'cotton');
        $bottom1 = $this->createProduct('owner-bot-1', 'bottom', 'Celana Linen 1', 'linen');
        $outer1 = $this->createProduct('owner-out-1', 'outerwear', 'Cardigan Katun 1', 'cotton');

        $top2 = $this->createProduct('owner-top-2', 'top', 'Blus Katun 2', 'cotton');
        $bottom2 = $this->createProduct('owner-bot-2', 'bottom', 'Rok Katun 2', 'cotton');

        $otherTop = $this->createProduct('other-top-1', 'top', 'Atasan Milik User Lain', 'cotton');
        $otherBottom = $this->createProduct('other-bot-1', 'bottom', 'Bawahan Milik User Lain', 'cotton');

        $targetOutfit = $this->saveOutfitForUser(
            $owner,
            [$top1->product_id, $bottom1->product_id, $outer1->product_id],
            'top_bottom_outer'
        );
        $this->saveOutfitForUser($owner, [$top2->product_id, $bottom2->product_id], 'top_bottom');
        $this->saveOutfitForUser($otherUser, [$otherTop->product_id, $otherBottom->product_id], 'top_bottom');

        Feedback::create([
            'user_id' => $owner->id,
            'outfit_id' => $targetOutfit->id,
            'comfort_status' => 'comfortable',
            'reason_tags' => [],
        ]);

        $this->actingAs($owner)
            ->get("/outfits/{$targetOutfit->id}/customize")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('outfits/customize-v2')
                ->where('editingOutfit.id', $targetOutfit->id)
                ->where('editingOutfit.has_feedback', true)
                ->where('editingOutfit.region_code', '33.74.10.1001')
                ->where('initialOption.outfit_type', 'top_bottom_outer')
                ->has('initialOption.products', 3)
                ->where('initialOption.products.0.product_id', $top1->product_id)
                ->where('initialOption.products.1.product_id', $bottom1->product_id)
                ->where('initialOption.products.2.product_id', $outer1->product_id)
                ->where('initialOption.products.2.category', 'outer')
                ->has('savedWardrobeCandidates.top', 1)
                ->where('savedWardrobeCandidates.top.0.product.product_id', $top2->product_id)
                ->has('savedWardrobeCandidates.bottom', 1)
                ->where('savedWardrobeCandidates.bottom.0.product.product_id', $bottom2->product_id)
            );
    }

    public function test_anti_idor_blocks_other_user_from_viewing_or_updating_saved_outfit(): void
    {
        $this->createRegion();

        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $top1 = $this->createProduct('idor-top-1', 'top', 'Kemeja Owner', 'cotton');
        $bottom1 = $this->createProduct('idor-bot-1', 'bottom', 'Celana Owner', 'linen');
        $top2 = $this->createProduct('idor-top-2', 'top', 'Kemeja Pengganti', 'cotton');

        $outfit = $this->saveOutfitForUser($owner, [$top1->product_id, $bottom1->product_id]);

        $this->actingAs($intruder)
            ->get("/outfits/{$outfit->id}/customize")
            ->assertForbidden();

        $this->actingAs($intruder)
            ->patchJson("/outfits/{$outfit->id}/v2", [
                'v2_product_ids' => [$top2->product_id, $bottom1->product_id],
                'outfit_type' => 'top_bottom',
                'region_code' => '33.74.10.1001',
                'activity' => 'campus_work',
                'mode' => 'personalized',
                'weather_source_type' => 'fallback_mild',
                'weather_tag' => 'mild',
                'weather_snapshot_id' => null,
                'recommendation_reasons' => ['Updated'],
                'missing_data' => [],
            ])
            ->assertForbidden();

        $this->assertContains($top1->product_id, $outfit->fresh()->selected_v2_product_ids);
    }

    public function test_owner_can_update_saved_v2_outfit_preserving_id_and_feedback(): void
    {
        $this->createRegion();

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'default_region_code' => '33.74.10.1001',
        ]);

        $top1 = $this->createProduct('upd-top-1', 'top', 'Atasan Awal', 'cotton');
        $top2 = $this->createProduct('upd-top-2', 'top', 'Atasan Pengganti', 'linen');
        $bottom1 = $this->createProduct('upd-bot-1', 'bottom', 'Bawahan Tetap', 'cotton');

        $outfit = $this->saveOutfitForUser($user, [$top1->product_id, $bottom1->product_id]);
        $originalFingerprint = $outfit->v2_fingerprint;

        $feedback = Feedback::create([
            'user_id' => $user->id,
            'outfit_id' => $outfit->id,
            'comfort_status' => 'comfortable',
            'reason_tags' => [],
        ]);

        $this->actingAs($user)
            ->patchJson("/outfits/{$outfit->id}/v2", [
                'v2_product_ids' => [$top2->product_id, $bottom1->product_id],
                'outfit_type' => 'top_bottom',
                'region_code' => '33.74.10.1001',
                'activity' => 'campus_work',
                'mode' => 'personalized',
                'weather_source_type' => 'fallback_mild',
                'weather_tag' => 'mild',
                'weather_snapshot_id' => null,
                'recommendation_reasons' => ['Dipadukan ulang oleh pengguna.'],
                'missing_data' => [],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'updated')
            ->assertJsonPath('outfit_id', $outfit->id);

        $fresh = $outfit->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame($outfit->id, $fresh->id);
        $this->assertSame([$bottom1->product_id, $top2->product_id], $fresh->selected_v2_product_ids);
        $this->assertNotSame($originalFingerprint, $fresh->v2_fingerprint);
        $this->assertDatabaseHas('feedback', [
            'id' => $feedback->id,
            'outfit_id' => $outfit->id,
        ]);
    }

    public function test_update_returns_422_on_duplicate_fingerprint_with_another_saved_outfit(): void
    {
        $this->createRegion();

        $user = User::factory()->create();
        $top1 = $this->createProduct('dup-top-1', 'top', 'Atasan 1', 'cotton');
        $top2 = $this->createProduct('dup-top-2', 'top', 'Atasan 2', 'linen');
        $bottom1 = $this->createProduct('dup-bot-1', 'bottom', 'Bawahan 1', 'cotton');

        $outfit1 = $this->saveOutfitForUser($user, [$top1->product_id, $bottom1->product_id]);
        $this->saveOutfitForUser($user, [$top2->product_id, $bottom1->product_id]);

        $this->actingAs($user)
            ->patchJson("/outfits/{$outfit1->id}/v2", [
                'v2_product_ids' => [$top2->product_id, $bottom1->product_id],
                'outfit_type' => 'top_bottom',
                'region_code' => '33.74.10.1001',
                'activity' => 'campus_work',
                'mode' => 'personalized',
                'weather_source_type' => 'fallback_mild',
                'weather_tag' => 'mild',
                'weather_snapshot_id' => null,
                'recommendation_reasons' => ['Coba duplikat'],
                'missing_data' => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['v2_product_ids'])
            ->assertJsonPath(
                'errors.v2_product_ids.0',
                'Kombinasi outfit yang persis sama sudah ada di riwayatmu.'
            );

        $this->assertSame([$bottom1->product_id, $top1->product_id], $outfit1->fresh()->selected_v2_product_ids);
    }

    public function test_update_enforces_fail_closed_avoided_materials_eligibility_and_composition(): void
    {
        $this->createRegion();

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'avoided_materials' => ['wool'],
            'default_region_code' => '33.74.10.1001',
        ]);

        $safeTop = $this->createProduct('fc-top-safe', 'top', 'Kemeja Katun', 'cotton');
        $safeBottom = $this->createProduct('fc-bot-safe', 'bottom', 'Celana Katun', 'cotton');
        $woolTop = $this->createProduct('fc-top-wool', 'top', 'Sweater Wol', 'wool');
        $ineligibleTop = $this->createProduct('fc-top-inelig', 'top', 'Atasan Belum Layak', 'cotton', 'missing_material');
        $anotherTop = $this->createProduct('fc-top-2', 'top', 'Kemeja Linen', 'linen');

        $outfit = $this->saveOutfitForUser($user, [$safeTop->product_id, $safeBottom->product_id]);

        // 1. Rejects avoided material ('wool')
        $this->actingAs($user)
            ->patchJson("/outfits/{$outfit->id}/v2", [
                'v2_product_ids' => [$woolTop->product_id, $safeBottom->product_id],
                'outfit_type' => 'top_bottom',
                'region_code' => '33.74.10.1001',
                'activity' => 'campus_work',
                'mode' => 'personalized',
                'weather_source_type' => 'fallback_mild',
                'weather_tag' => 'mild',
                'weather_snapshot_id' => null,
                'recommendation_reasons' => [],
                'missing_data' => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['v2_product_ids']);

        // 2. Rejects Eligibility Gate failure
        $this->actingAs($user)
            ->patchJson("/outfits/{$outfit->id}/v2", [
                'v2_product_ids' => [$ineligibleTop->product_id, $safeBottom->product_id],
                'outfit_type' => 'top_bottom',
                'region_code' => '33.74.10.1001',
                'activity' => 'campus_work',
                'mode' => 'personalized',
                'weather_source_type' => 'fallback_mild',
                'weather_tag' => 'mild',
                'weather_snapshot_id' => null,
                'recommendation_reasons' => [],
                'missing_data' => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['v2_product_ids']);

        // 3. Rejects invalid slot composition (two tops for top_bottom)
        $this->actingAs($user)
            ->patchJson("/outfits/{$outfit->id}/v2", [
                'v2_product_ids' => [$safeTop->product_id, $anotherTop->product_id],
                'outfit_type' => 'top_bottom',
                'region_code' => '33.74.10.1001',
                'activity' => 'campus_work',
                'mode' => 'personalized',
                'weather_source_type' => 'fallback_mild',
                'weather_tag' => 'mild',
                'weather_snapshot_id' => null,
                'recommendation_reasons' => [],
                'missing_data' => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['outfit_type']);

        $this->assertSame([$safeBottom->product_id, $safeTop->product_id], $outfit->fresh()->selected_v2_product_ids);
    }

    public function test_non_v2_outfit_cannot_enter_saved_v2_customize_or_update(): void
    {
        $user = User::factory()->create();

        $v0Outfit = Outfit::create([
            'user_id' => $user->id,
            'catalog_version' => 'v0',
            'region_code' => '33.74.10.1001',
            'activity' => 'casual_outdoor',
            'selected_garment_ids' => [],
            'recommendation_reasons' => [],
            'missing_data' => [],
        ]);

        $this->actingAs($user)
            ->get("/outfits/{$v0Outfit->id}/customize")
            ->assertRedirect("/outfits/{$v0Outfit->id}");
    }
}
