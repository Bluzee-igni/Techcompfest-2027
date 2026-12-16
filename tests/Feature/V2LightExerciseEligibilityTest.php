<?php

namespace Tests\Feature;

use App\Models\ComfortProfile;
use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Services\Recommendation\V2\LightExerciseEligibility;
use App\Services\Recommendation\V2\V2RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for LightExerciseEligibility rules and V2 recommendation integration.
 *
 * Covers every row in the required test matrix:
 *   - Sportswear items: eligible, high priority
 *   - Casual items: eligible, secondary priority
 *   - Excluded items: hard-excluded, cannot appear in recommendations
 *   - Edge cases: tank top, sleeveless, shorts, one_piece by category
 *   - Fallback: excluded items cannot re-enter through fallback / outfit assembly
 *   - Avoided materials still excluded
 *   - Other activities unaffected
 */
class V2LightExerciseEligibilityTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------------
    // Unit tests: LightExerciseEligibility::evaluate()
    // -----------------------------------------------------------------------

    /** @test */
    public function test_sports_tshirt_is_sportswear_tier(): void
    {
        $tier = LightExerciseEligibility::evaluate('sports top', [], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_SPORTSWEAR, $tier);
    }

    /** @test */
    public function test_sports_leggings_is_sportswear_tier(): void
    {
        $tier = LightExerciseEligibility::evaluate('sports leggings', [], 'bottom');
        $this->assertSame(LightExerciseEligibility::TIER_SPORTSWEAR, $tier);
    }

    /** @test */
    public function test_athletic_joggers_is_sportswear_tier(): void
    {
        $tier = LightExerciseEligibility::evaluate('joggers', ['activewear'], 'bottom');
        $this->assertSame(LightExerciseEligibility::TIER_SPORTSWEAR, $tier);
    }

    /** @test */
    public function test_running_top_is_sportswear_tier(): void
    {
        $tier = LightExerciseEligibility::evaluate('running top', [], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_SPORTSWEAR, $tier);
    }

    /** @test */
    public function test_sweatshirt_subcategory_is_sportswear_tier(): void
    {
        $tier = LightExerciseEligibility::evaluate('sweatshirt', [], 'outer');
        $this->assertSame(LightExerciseEligibility::TIER_SPORTSWEAR, $tier);
    }

    /** @test */
    public function test_track_pants_is_sportswear_tier(): void
    {
        $tier = LightExerciseEligibility::evaluate('track pants', [], 'bottom');
        $this->assertSame(LightExerciseEligibility::TIER_SPORTSWEAR, $tier);
    }

    /** @test */
    public function test_sportswear_via_style_tag(): void
    {
        $tier = LightExerciseEligibility::evaluate('t-shirt', ['activewear'], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_SPORTSWEAR, $tier);
    }

    /** @test */
    public function test_regular_tshirt_is_casual_tier(): void
    {
        $tier = LightExerciseEligibility::evaluate('t shirt', [], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_CASUAL, $tier);
    }

    /** @test */
    public function test_comfortable_long_sleeve_shirt_is_casual(): void
    {
        $tier = LightExerciseEligibility::evaluate('shirt', [], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_CASUAL, $tier);
    }

    /** @test */
    public function test_casual_trousers_is_casual_tier(): void
    {
        $tier = LightExerciseEligibility::evaluate('trousers', [], 'bottom');
        $this->assertSame(LightExerciseEligibility::TIER_CASUAL, $tier);
    }

    /** @test */
    public function test_bra_is_unsuitable(): void
    {
        $tier = LightExerciseEligibility::evaluate('bra', [], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_bralette_is_unsuitable(): void
    {
        $tier = LightExerciseEligibility::evaluate('bralette', [], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_bralet_is_unsuitable(): void
    {
        $tier = LightExerciseEligibility::evaluate('bralet', [], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_bikini_subcategory_is_unsuitable(): void
    {
        $tier = LightExerciseEligibility::evaluate('bikini', [], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_swimwear_subcategory_is_unsuitable(): void
    {
        $tier = LightExerciseEligibility::evaluate('swimwear', [], 'one_piece');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_lingerie_subcategory_is_unsuitable(): void
    {
        $tier = LightExerciseEligibility::evaluate('lingerie', [], 'one_piece');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_mini_dress_subcategory_is_unsuitable(): void
    {
        $tier = LightExerciseEligibility::evaluate('mini dress', [], 'one_piece');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_mini_skirt_subcategory_is_unsuitable(): void
    {
        $tier = LightExerciseEligibility::evaluate('mini skirt', [], 'bottom');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_revealing_crop_top_is_unsuitable(): void
    {
        // Extreme crop style_tag on a top → unsuitable
        $tier = LightExerciseEligibility::evaluate('crop top', ['extreme crop'], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_backless_top_is_unsuitable(): void
    {
        $tier = LightExerciseEligibility::evaluate('top', ['backless'], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_strapless_one_piece_is_unsuitable(): void
    {
        $tier = LightExerciseEligibility::evaluate('dress', ['strapless'], 'one_piece');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    // -----------------------------------------------------------------------
    // Not-automatically-excluded cases (must be CASUAL or SPORTSWEAR, not UNSUITABLE)
    // -----------------------------------------------------------------------

    /** @test */
    public function test_tank_top_not_automatically_excluded(): void
    {
        $tier = LightExerciseEligibility::evaluate('tank top', [], 'top');
        $this->assertNotSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_sleeveless_shirt_not_automatically_excluded(): void
    {
        $tier = LightExerciseEligibility::evaluate('vest', [], 'top');
        $this->assertNotSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_shorts_not_automatically_excluded(): void
    {
        $tier = LightExerciseEligibility::evaluate('shorts', [], 'bottom');
        $this->assertNotSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_one_piece_category_alone_not_unsuitable(): void
    {
        // A midi dress (one_piece category) without min/swim subcategory should be casual
        $tier = LightExerciseEligibility::evaluate('midi dress', [], 'one_piece');
        $this->assertSame(LightExerciseEligibility::TIER_CASUAL, $tier);
    }

    /** @test */
    public function test_halter_top_not_automatically_excluded(): void
    {
        $tier = LightExerciseEligibility::evaluate('top', ['halter'], 'top');
        $this->assertNotSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    // -----------------------------------------------------------------------
    // Tokenization safety: partial matches must not cause false positives
    // -----------------------------------------------------------------------

    /** @test */
    public function test_braid_subcategory_not_matched_as_bra(): void
    {
        // "braid" contains "bra" as a substring — must not trigger exclusion
        $tier = LightExerciseEligibility::evaluate('macrame braid trim top', [], 'top');
        $this->assertNotSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_zebra_print_not_excluded(): void
    {
        $tier = LightExerciseEligibility::evaluate('leggings', ['zebra print'], 'bottom');
        $this->assertNotSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_library_subcategory_not_excluded(): void
    {
        $tier = LightExerciseEligibility::evaluate('library edition shorts', [], 'bottom');
        $this->assertNotSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_sports_bra_string_in_longer_subcategory_excluded(): void
    {
        // "sports bra" as a full compound in subcategory must still be excluded
        $tier = LightExerciseEligibility::evaluate('sports bra lace', [], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    // -----------------------------------------------------------------------
    // Integration tests: V2RecommendationService with light_exercise activity
    // -----------------------------------------------------------------------

    protected function createV2Product(array $overrides = [], array $sections = []): V2Product
    {
        $pid = $overrides['product_id'] ?? ('test_' . uniqid());
        $product = V2Product::create(array_merge([
            'product_id' => $pid,
            'source_dataset' => 'asos',
            'source_url' => "https://example.com/{$pid}",
            'product_name' => "Product {$pid}",
            'category' => 'top',
            'subcategory' => 't-shirt',
            'brand' => 'TestBrand',
            'price_amount' => 30.0,
            'price_currency' => null,
            'color_families' => ['black'],
            'fit_type' => null,
            'pattern' => null,
            'style_tags' => [],
            'seasons' => [],
            'image_urls' => ['https://example.com/img.jpg'],
            'care_notes' => null,
            'material_eligibility' => 'valid_unverified',
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
            'verified_at' => null,
            'eligibility_reasons' => [],
            'provenance_summary' => [],
        ], $overrides));

        if (empty($sections)) {
            $sections = [[
                'section_id' => 'sec_01_main',
                'section_name' => 'main',
                'section_role' => 'primary_shell',
                'contact_likelihood' => 'likely_direct',
                'components' => [[
                    'canonical_material' => 'cotton',
                    'material_class' => 'fiber',
                    'percentage' => 100.0,
                    'base_fiber' => 'cotton',
                    'taxonomy_status' => 'canonical',
                    'decomposition_status' => 'exact_base',
                    'source_text' => '100% Cotton',
                ]],
            ]];
        }

        foreach ($sections as $sec) {
            $components = $sec['components'] ?? [];
            unset($sec['components']);
            $secModel = V2MaterialSection::create(array_merge([
                'v2_product_id' => $product->id,
                'section_id' => 'sec_01_main',
                'section_name' => 'main',
                'section_role' => 'primary_shell',
                'contact_likelihood' => 'likely_direct',
                'composition_total' => 100.0,
                'composition_completeness' => 'complete_100',
                'verification_status' => 'unverified_extracted',
                'source_text' => 'Main: 100% Cotton',
                'provenance' => [],
            ], $sec));

            foreach ($components as $comp) {
                V2MaterialComponent::create(array_merge([
                    'v2_material_section_id' => $secModel->id,
                    'canonical_material' => 'cotton',
                    'material_class' => 'fiber',
                    'percentage' => 100.0,
                    'base_fiber' => 'cotton',
                    'taxonomy_status' => 'canonical',
                    'decomposition_status' => 'exact_base',
                    'source_text' => '100% Cotton',
                    'provenance' => [],
                ], $comp));
            }
        }

        return $product->fresh('sections.components');
    }

    /** @test */
    public function test_unsuitable_items_excluded_from_light_exercise_recommendations(): void
    {
        // Eligible but unsuitable for light_exercise
        $this->createV2Product([
            'product_id' => 'bra_product',
            'category' => 'top',
            'subcategory' => 'bra',
        ]);
        $this->createV2Product([
            'product_id' => 'bikini_product',
            'category' => 'top',
            'subcategory' => 'bikini',
        ]);
        $this->createV2Product([
            'product_id' => 'swimwear_product',
            'category' => 'one_piece',
            'subcategory' => 'swimwear',
        ]);
        $this->createV2Product([
            'product_id' => 'mini_dress_product',
            'category' => 'one_piece',
            'subcategory' => 'mini dress',
        ]);
        $this->createV2Product([
            'product_id' => 'lingerie_product',
            'category' => 'top',
            'subcategory' => 'lingerie',
        ]);

        // Suitable products to ensure we get a result
        $this->createV2Product([
            'product_id' => 'sports_top',
            'category' => 'top',
            'subcategory' => 'sports top',
        ]);
        $this->createV2Product([
            'product_id' => 'joggers',
            'category' => 'bottom',
            'subcategory' => 'joggers',
        ]);

        $service = app(V2RecommendationService::class);
        $res = $service->getRecommendations(null, null, 'light_exercise');

        $this->assertSame('success', $res['status']);

        $allProductIds = [];
        foreach ($res['recommendations'] as $rec) {
            foreach ($rec['products'] as $p) {
                $allProductIds[] = $p['product_id'];
            }
        }

        $this->assertNotContains('bra_product', $allProductIds, 'Bra must be excluded');
        $this->assertNotContains('bikini_product', $allProductIds, 'Bikini must be excluded');
        $this->assertNotContains('swimwear_product', $allProductIds, 'Swimwear must be excluded');
        $this->assertNotContains('mini_dress_product', $allProductIds, 'Mini dress must be excluded');
        $this->assertNotContains('lingerie_product', $allProductIds, 'Lingerie must be excluded');
    }

    /** @test */
    public function test_sportswear_ranks_above_casual_in_light_exercise(): void
    {
        // Casual top (no sportswear indicators)
        $this->createV2Product([
            'product_id' => 'casual_top',
            'category' => 'top',
            'subcategory' => 't-shirt',
            'style_tags' => [],
        ]);

        // Sports top (subcategory = 'sports top' → sportswear tier bonus)
        $this->createV2Product([
            'product_id' => 'sports_top',
            'category' => 'top',
            'subcategory' => 'sports top',
            'style_tags' => [],
        ]);

        $this->createV2Product(['product_id' => 'joggers', 'category' => 'bottom', 'subcategory' => 'joggers']);

        $service = app(V2RecommendationService::class);
        $res = $service->getRecommendations(null, null, 'light_exercise', ['category' => 'top']);

        $this->assertSame('success', $res['status']);
        $this->assertNotEmpty($res['recommendations']);

        // First recommendation's first product should be the sportswear item
        $firstProductId = $res['recommendations'][0]['products'][0]['product_id'];
        $this->assertSame('sports_top', $firstProductId, 'Sportswear must rank above casual for light_exercise');
    }

    /** @test */
    public function test_casual_clothing_still_eligible_for_light_exercise(): void
    {
        // No sportswear — only casual items
        $this->createV2Product(['product_id' => 'casual_tshirt', 'category' => 'top', 'subcategory' => 't-shirt']);
        $this->createV2Product(['product_id' => 'casual_trousers', 'category' => 'bottom', 'subcategory' => 'trousers']);

        $service = app(V2RecommendationService::class);
        $res = $service->getRecommendations(null, null, 'light_exercise');

        $this->assertSame('success', $res['status']);
        $this->assertNotEmpty($res['recommendations'], 'Casual items must still be eligible for light_exercise');
    }

    /** @test */
    public function test_excluded_items_cannot_appear_after_outfit_assembly(): void
    {
        // Unsuitable items + suitable items
        $this->createV2Product([
            'product_id' => 'bralette_product',
            'category' => 'top',
            'subcategory' => 'bralette',
        ]);
        $this->createV2Product([
            'product_id' => 'suitable_top',
            'category' => 'top',
            'subcategory' => 't-shirt',
        ]);
        $this->createV2Product([
            'product_id' => 'suitable_bottom',
            'category' => 'bottom',
            'subcategory' => 'joggers',
        ]);

        $service = app(V2RecommendationService::class);
        $res = $service->getRecommendations(null, null, 'light_exercise');

        $this->assertSame('success', $res['status']);

        foreach ($res['recommendations'] as $rec) {
            foreach ($rec['products'] as $p) {
                $this->assertNotSame('bralette_product', $p['product_id'],
                    'Bralette must not appear after outfit assembly');
            }
        }
    }

    /** @test */
    public function test_avoided_materials_still_excluded_in_light_exercise(): void
    {
        // Sportswear with avoided material — must still be hard-excluded
        $this->createV2Product([
            'product_id' => 'wool_sports_top',
            'category' => 'top',
            'subcategory' => 'sports top',
        ], [[
            'section_id' => 'sec_main',
            'section_name' => 'main',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'likely_direct',
            'components' => [[
                'canonical_material' => 'wool',
                'base_fiber' => 'wool',
                'material_class' => 'fiber',
                'percentage' => 100.0,
                'taxonomy_status' => 'canonical',
                'decomposition_status' => 'exact_base',
                'source_text' => '100% Wool',
            ]],
        ]]);

        // Safe cotton sports top
        $this->createV2Product([
            'product_id' => 'cotton_sports_top',
            'category' => 'top',
            'subcategory' => 'sports top',
        ]);

        $this->createV2Product(['product_id' => 'joggers', 'category' => 'bottom', 'subcategory' => 'joggers']);

        $service = app(V2RecommendationService::class);
        $res = $service->getRecommendations(null, null, 'light_exercise', [
            'avoided_materials' => ['wool'],
        ]);

        $this->assertSame('success', $res['status']);

        foreach ($res['recommendations'] as $rec) {
            foreach ($rec['products'] as $p) {
                $this->assertNotSame('wool_sports_top', $p['product_id'],
                    'Wool sportswear must still be excluded when wool is avoided');
            }
        }
    }

    /** @test */
    public function test_light_exercise_does_not_affect_other_activities(): void
    {
        // A bra product — unsuitable for light_exercise but should not affect other activities
        // (other activities don't filter by light_exercise eligibility)
        $this->createV2Product([
            'product_id' => 'bra_product',
            'category' => 'top',
            'subcategory' => 'bra',
        ]);
        $this->createV2Product(['product_id' => 'regular_top', 'category' => 'top', 'subcategory' => 't-shirt']);
        $this->createV2Product(['product_id' => 'regular_bottom', 'category' => 'bottom', 'subcategory' => 'jeans']);

        $service = app(V2RecommendationService::class);

        // For light_exercise: bra must be excluded
        $lightRes = $service->getRecommendations(null, null, 'light_exercise');
        $lightIds = [];
        foreach ($lightRes['recommendations'] as $rec) {
            foreach ($rec['products'] as $p) {
                $lightIds[] = $p['product_id'];
            }
        }
        $this->assertNotContains('bra_product', $lightIds);

        // For casual_outdoor: no light_exercise filter applies
        $casualRes = $service->getRecommendations(null, null, 'casual_outdoor');
        $casualIds = [];
        foreach ($casualRes['recommendations'] as $rec) {
            foreach ($rec['products'] as $p) {
                $casualIds[] = $p['product_id'];
            }
        }
        $this->assertContains('bra_product', $casualIds,
            'Bra product must NOT be filtered for non-light_exercise activities');
    }

    /** @test */
    public function test_excluded_items_do_not_return_through_category_fallback(): void
    {
        // Only unsuitable items in top category — should result in empty recommendations
        // (not fall back to including them anyway)
        $this->createV2Product([
            'product_id' => 'bikini_top',
            'category' => 'top',
            'subcategory' => 'bikini',
        ]);
        $this->createV2Product([
            'product_id' => 'bra_top',
            'category' => 'top',
            'subcategory' => 'bra',
        ]);
        // A suitable bottom exists but no suitable top
        $this->createV2Product(['product_id' => 'joggers', 'category' => 'bottom', 'subcategory' => 'joggers']);

        $service = app(V2RecommendationService::class);
        $res = $service->getRecommendations(null, null, 'light_exercise');

        // With no suitable tops, there should be no top+bottom outfits
        // (empty or only one_piece/bottom-only single-category)
        $allProductIds = [];
        foreach ($res['recommendations'] as $rec) {
            foreach ($rec['products'] as $p) {
                $allProductIds[] = $p['product_id'];
            }
        }

        $this->assertNotContains('bikini_top', $allProductIds,
            'Bikini must never appear even as fallback');
        $this->assertNotContains('bra_top', $allProductIds,
            'Bra must never appear even as fallback');

        // Also assert that any top+bottom outfit only contains the suitable bottom
        foreach ($res['recommendations'] as $rec) {
            if (in_array($rec['outfit_type'], ['top_bottom', 'top_bottom_outer'], true)) {
                $this->fail('top+bottom outfit should not exist when there are no eligible tops for light_exercise');
            }
        }
    }

    /** @test */
    public function test_mini_skirt_excluded_from_light_exercise(): void
    {
        $tier = LightExerciseEligibility::evaluate('mini skirt', [], 'bottom');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_swimsuit_excluded_from_light_exercise(): void
    {
        $tier = LightExerciseEligibility::evaluate('swimsuit', [], 'one_piece');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_bandeau_excluded_from_light_exercise(): void
    {
        $tier = LightExerciseEligibility::evaluate('bandeau', [], 'top');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE, $tier);
    }

    /** @test */
    public function test_light_exercise_eligible_items_have_correct_tier(): void
    {
        // Explicitly test all table rows from requirements
        $this->assertSame(LightExerciseEligibility::TIER_SPORTSWEAR,
            LightExerciseEligibility::evaluate('sports top', [], 'top'), 'Sports T-shirt: sportswear');
        $this->assertSame(LightExerciseEligibility::TIER_SPORTSWEAR,
            LightExerciseEligibility::evaluate('sports leggings', [], 'bottom'), 'Sports leggings: sportswear');
        $this->assertSame(LightExerciseEligibility::TIER_SPORTSWEAR,
            LightExerciseEligibility::evaluate('joggers', ['activewear'], 'bottom'), 'Athletic joggers: sportswear');
        $this->assertSame(LightExerciseEligibility::TIER_CASUAL,
            LightExerciseEligibility::evaluate('t shirt', [], 'top'), 'Regular T-shirt: casual');
        $this->assertSame(LightExerciseEligibility::TIER_CASUAL,
            LightExerciseEligibility::evaluate('shirt', [], 'top'), 'Long-sleeve shirt: casual');
        $this->assertSame(LightExerciseEligibility::TIER_CASUAL,
            LightExerciseEligibility::evaluate('trousers', [], 'bottom'), 'Casual trousers: casual');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE,
            LightExerciseEligibility::evaluate('bra', [], 'top'), 'Bra: unsuitable');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE,
            LightExerciseEligibility::evaluate('bralette', [], 'top'), 'Bralette: unsuitable');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE,
            LightExerciseEligibility::evaluate('bikini', [], 'top'), 'Bikini: unsuitable');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE,
            LightExerciseEligibility::evaluate('swimwear', [], 'one_piece'), 'Swimwear: unsuitable');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE,
            LightExerciseEligibility::evaluate('lingerie', [], 'top'), 'Lingerie: unsuitable');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE,
            LightExerciseEligibility::evaluate('mini dress', [], 'one_piece'), 'Mini dress: unsuitable');
        $this->assertSame(LightExerciseEligibility::TIER_UNSUITABLE,
            LightExerciseEligibility::evaluate('mini skirt', [], 'bottom'), 'Mini skirt: unsuitable');
        $this->assertNotSame(LightExerciseEligibility::TIER_UNSUITABLE,
            LightExerciseEligibility::evaluate('tank top', [], 'top'), 'Tank top: not unsuitable');
        $this->assertNotSame(LightExerciseEligibility::TIER_UNSUITABLE,
            LightExerciseEligibility::evaluate('vest', [], 'top'), 'Sleeveless shirt: not unsuitable');
        $this->assertNotSame(LightExerciseEligibility::TIER_UNSUITABLE,
            LightExerciseEligibility::evaluate('shorts', [], 'bottom'), 'Suitable shorts: not unsuitable');
    }

    /** @test */
    public function test_existing_comfort_profile_filtering_still_works_in_light_exercise(): void
    {
        $this->createV2Product([
            'product_id' => 'wool_casual_top',
            'category' => 'top',
            'subcategory' => 't-shirt',
        ], [[
            'section_id' => 'sec_main',
            'section_name' => 'main',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'likely_direct',
            'components' => [[
                'canonical_material' => 'wool',
                'base_fiber' => 'wool',
                'material_class' => 'fiber',
                'percentage' => 100.0,
                'taxonomy_status' => 'canonical',
                'decomposition_status' => 'exact_base',
                'source_text' => '100% Wool',
            ]],
        ]]);
        $this->createV2Product(['product_id' => 'cotton_sports_top', 'category' => 'top', 'subcategory' => 'sports top']);
        $this->createV2Product(['product_id' => 'joggers', 'category' => 'bottom', 'subcategory' => 'joggers']);

        $user = User::factory()->create();
        ComfortProfile::create([
            'user_id' => $user->id,
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'avoided_materials' => ['wool'],
        ]);

        $service = app(V2RecommendationService::class);
        $res = $service->getRecommendations($user, null, 'light_exercise');

        $this->assertSame('success', $res['status']);
        foreach ($res['recommendations'] as $rec) {
            foreach ($rec['products'] as $p) {
                $this->assertNotSame('wool_casual_top', $p['product_id'],
                    'Wool product must be excluded by comfort profile even in light_exercise');
            }
        }
    }
}
