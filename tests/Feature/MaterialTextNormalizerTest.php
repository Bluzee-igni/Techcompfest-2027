<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Services\Normalization\MaterialTextNormalizer;
use App\Services\Recommendation\OutfitRecommendationService;
use App\Services\Recommendation\V2\V2RecommendationService;
use Database\Seeders\GarmentSeeder;
use Database\Seeders\MaterialSeeder;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MaterialTextNormalizerTest extends TestCase
{
    use RefreshDatabase;

    protected function createV2ProductWithMaterial(
        string $pid,
        string $canonicalMaterial,
        ?string $baseFiber = null,
        string $eligibility = 'valid_unverified',
        array $modifiers = []
    ): V2Product {
        $product = V2Product::create([
            'product_id' => $pid,
            'source_dataset' => 'asos',
            'source_url' => "https://example.com/{$pid}",
            'product_name' => "Product {$pid}",
            'category' => 'top',
            'brand' => 'NormBrand',
            'price_amount' => 30.0,
            'color_families' => ['black'],
            'material_eligibility' => $eligibility,
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
            'image_urls' => [],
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
            'base_fiber' => $baseFiber ?? $canonicalMaterial,
            'sourcing_modifier' => $modifiers['sourcing_modifier'] ?? null,
            'treatment_modifier' => $modifiers['treatment_modifier'] ?? null,
            'fiber_variant_modifier' => $modifiers['fiber_variant_modifier'] ?? null,
            'taxonomy_status' => 'canonical',
            'decomposition_status' => 'exact_base',
            'provenance' => [],
        ]);

        return $product;
    }

    public function test_canonical_and_valid_alias_normalization(): void
    {
        $norm = app(MaterialTextNormalizer::class);

        // 1. Canonical term
        $poly = $norm->normalize('polyester');
        $this->assertSame('polyester', $poly['canonical_material']);
        $this->assertSame('polyester', $poly['base_fiber']);
        $this->assertSame('canonical', $poly['taxonomy_status']);
        $this->assertSame('resolved', $poly['normalization_status']);

        // 2. Valid English aliases from mappings.py
        $spandex = $norm->normalize('spandex');
        $this->assertSame('elastane', $spandex['canonical_material']);
        $this->assertSame('elastane', $spandex['base_fiber']);
        $this->assertSame('mapped_alias', $spandex['taxonomy_status']);
        $this->assertSame('resolved', $spandex['normalization_status']);

        $pu = $norm->normalize('PU');
        $this->assertSame('polyurethane', $pu['canonical_material']);
        $this->assertNull($pu['base_fiber']); // Non-fiber material
        $this->assertSame('mapped_alias', $pu['taxonomy_status']);
        $this->assertSame('resolved', $pu['normalization_status']);
    }

    public function test_indonesian_terms_and_whitespace_case_normalization(): void
    {
        $norm = app(MaterialTextNormalizer::class);

        // 3. Indonesian equivalents
        $katun = $norm->normalize('Katun');
        $this->assertSame('cotton', $katun['canonical_material']);
        $this->assertSame('cotton', $katun['base_fiber']);
        $this->assertSame('mapped_alias', $katun['taxonomy_status']);
        $this->assertSame('resolved', $katun['normalization_status']);

        // 4. Case, whitespace, and trademark symbol normalization
        $spaced = $norm->normalize("  ReCyClEd   NyLoN™  \t");
        $this->assertSame('recycled nylon', $spaced['normalized_input']);
        $this->assertSame('recycled nylon', $spaced['canonical_material']);
        $this->assertSame('nylon', $spaced['base_fiber']);
        $this->assertSame('recycled', $spaced['modifiers']['sourcing_modifier']);
        $this->assertSame('canonical', $spaced['taxonomy_status']);
        $this->assertSame('resolved', $spaced['normalization_status']);
    }

    public function test_sourcing_treatment_and_fiber_variant_modifiers_are_preserved(): void
    {
        $norm = app(MaterialTextNormalizer::class);

        $org = $norm->normalize('organic cotton');
        $this->assertSame('organic cotton', $org['canonical_material']);
        $this->assertSame('cotton', $org['base_fiber']);
        $this->assertSame('organic', $org['modifiers']['sourcing_modifier']);
        $this->assertNull($org['modifiers']['treatment_modifier']);
        $this->assertNull($org['modifiers']['fiber_variant_modifier']);

        $wax = $norm->normalize('waxed cotton');
        $this->assertSame('waxed cotton', $wax['canonical_material']);
        $this->assertSame('cotton', $wax['base_fiber']);
        $this->assertSame('waxed', $wax['modifiers']['treatment_modifier']);

        $merino = $norm->normalize('merino wool');
        $this->assertSame('merino wool', $merino['canonical_material']);
        $this->assertSame('wool', $merino['base_fiber']);
        $this->assertSame('merino', $merino['modifiers']['fiber_variant_modifier']);
    }

    public function test_unknown_ambiguous_and_typo_terms_are_handled_conservatively(): void
    {
        $norm = app(MaterialTextNormalizer::class);

        // 6. Unknown / excluded term ('lycra' excluded by Stage 10 collision audit in mappings.py)
        $lycra = $norm->normalize('lycra');
        $this->assertNull($lycra['canonical_material']);
        $this->assertNull($lycra['base_fiber']);
        $this->assertSame('unrecognized', $lycra['taxonomy_status']);
        $this->assertSame('unknown', $lycra['normalization_status']);

        // 7. Ambiguous term ('tencel' covers both lyocell and modal)
        $tencel = $norm->normalize('Tencel');
        $this->assertNull($tencel['canonical_material']);
        $this->assertSame('uncertain_review', $tencel['taxonomy_status']);
        $this->assertSame('ambiguous', $tencel['normalization_status']);

        // Explicit 'Tencel lyocell' resolves cleanly
        $tencelLyocell = $norm->normalize('Tencel Lyocell');
        $this->assertSame('lyocell', $tencelLyocell['canonical_material']);
        $this->assertSame('resolved', $tencelLyocell['normalization_status']);

        // 8. Typos must NOT be aggressively fuzzy-corrected
        foreach (['coton', 'polyestr', 'spandx'] as $typo) {
            $res = $norm->normalize($typo);
            $this->assertNull($res['canonical_material']);
            $this->assertSame('unrecognized', $res['taxonomy_status']);
            $this->assertSame('unknown', $res['normalization_status']);
        }
    }

    public function test_comfort_profile_and_v2_recommendations_integrate_normalizer_safely(): void
    {
        // 9 & 10. Preferred & avoided matching via aliases/Indonesian terms + 11. No eligibility bypass
        $this->createV2ProductWithMaterial('p_cotton', 'cotton', 'cotton', 'valid_unverified');
        $this->createV2ProductWithMaterial('p_elastane', 'elastane', 'elastane', 'valid_unverified');
        $this->createV2ProductWithMaterial('p_linen', 'linen', 'linen', 'valid_unverified');
        $this->createV2ProductWithMaterial('p_blocked_cotton', 'cotton', 'cotton', 'source_error_blocked');

        $user = User::factory()->create();

        // Save profile using Indonesian + English alias + unresolved term
        $this->actingAs($user)->put('/profile/comfort', [
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'preferred_materials' => ['  Katun  '],
            'avoided_materials' => ['Spandex', 'Lycra'],
        ])->assertRedirect();

        $profile = $user->fresh()->comfortProfile;
        $this->assertSame(['cotton'], $profile->preferred_materials);
        // 'Spandex' -> 'elastane', while 'Lycra' is preserved as 'lycra' (never silently dropped)
        $this->assertSame(['elastane', 'lycra'], $profile->avoided_materials);

        $service = app(V2RecommendationService::class);
        $res = $service->getRecommendations($user->fresh(), null, 'casual_outdoor', ['category' => 'top']);

        $this->assertSame('success', $res['status']);
        $returnedIds = collect($res['recommendations'])->flatMap(fn ($r) => collect($r['products'])->pluck('product_id'))->all();

        // Preferred 'Katun' -> 'cotton' ranks p_cotton at top
        $this->assertSame('p_cotton', $returnedIds[0]);
        // Avoided 'Spandex' -> 'elastane' hard-excludes p_elastane
        $this->assertNotContains('p_elastane', $returnedIds);
        // Ineligible p_blocked_cotton is never bypassed even though it is cotton
        $this->assertNotContains('p_blocked_cotton', $returnedIds);

        // Unresolved 'Lycra' is surfaced explicitly in warnings & unresolved_material_terms
        $this->assertNotEmpty($res['unresolved_material_terms']);
        $this->assertSame('lycra', $res['unresolved_material_terms'][0]['normalized_input']);
        $this->assertNotEmpty($res['recommendations'][0]['warnings']);
    }

    public function test_v0_recommendation_flow_has_no_regression(): void
    {
        $this->seed([MaterialSeeder::class, GarmentSeeder::class, RegionSeeder::class]);
        Http::fake(['*' => Http::response([], 500)]);

        $user = User::factory()->create();
        $this->actingAs($user)->put('/profile/comfort', [
            'trigger_preferences' => ['heat_sensitive'],
            'fit_preferences' => ['loose'],
            'preferred_materials' => ['Katun'],
            'avoided_materials' => ['Spandex'],
        ])->assertRedirect();

        $v0Service = app(OutfitRecommendationService::class);
        $v0Res = $v0Service->getRecommendations($user->fresh(), '33.74.10.1001', 'casual_outdoor');

        $this->assertSame('success', $v0Res['status']);
        $this->assertNotEmpty($v0Res['recommendations']);
    }

    public function test_safety_audit_five_avoided_and_preferred_scenarios_with_invalid_inputs(): void
    {
        $this->createV2ProductWithMaterial('p_cotton', 'cotton', 'cotton', 'valid_unverified');
        $this->createV2ProductWithMaterial('p_elastane', 'elastane', 'elastane', 'valid_unverified');
        $this->createV2ProductWithMaterial('p_linen', 'linen', 'linen', 'valid_unverified');

        $norm = app(MaterialTextNormalizer::class);
        $service = app(V2RecommendationService::class);
        $user = User::factory()->create();

        // Invalid / empty input types in normalizeList must not be silently swallowed
        $badList = $norm->normalizeList(['', '   ', null, 123, 'Katun']);
        $this->assertSame(['cotton'], $badList['effective_terms']);
        $this->assertCount(5, $badList['items']);
        $this->assertNotEmpty($badList['unresolved_terms']);

        // Scenario 2: avoided 'lycra' (unknown) -> marked unsafe_unresolved_avoided_terms + explicit safety warning
        $resLycra = $service->getRecommendations($user, null, 'casual_outdoor', [
            'category' => 'top',
            'avoided_materials' => ['lycra'],
        ]);
        $this->assertSame('unsafe_unresolved_avoided_terms', $resLycra['avoided_preference_safety']);
        $this->assertSame('unsafe_unresolved_avoided_terms', $resLycra['recommendations'][0]['avoided_preference_safety']);
        $this->assertStringContainsString('PERINGATAN KESELAMATAN', implode(' ', $resLycra['recommendations'][0]['warnings']));

        // Scenario 3: avoided 'tencel' (ambiguous) -> marked unsafe_unresolved_avoided_terms + explicit safety warning
        $resTencel = $service->getRecommendations($user, null, 'casual_outdoor', [
            'category' => 'top',
            'avoided_materials' => ['tencel'],
        ]);
        $this->assertSame('unsafe_unresolved_avoided_terms', $resTencel['avoided_preference_safety']);
        $this->assertSame('ambiguous', $resTencel['unresolved_material_terms'][0]['normalization_status']);
        $this->assertStringContainsString('PERINGATAN KESELAMATAN', implode(' ', $resTencel['recommendations'][0]['warnings']));

        // Scenario 4: avoided canonical 'cotton' -> guaranteed & p_cotton hard-excluded
        $resCanon = $service->getRecommendations($user, null, 'casual_outdoor', [
            'category' => 'top',
            'avoided_materials' => ['cotton'],
        ]);
        $this->assertSame('guaranteed', $resCanon['avoided_preference_safety']);
        $idsCanon = collect($resCanon['recommendations'])->flatMap(fn ($r) => collect($r['products'])->pluck('product_id'))->all();
        $this->assertNotContains('p_cotton', $idsCanon);

        // Scenario 5: mixed avoided ['cotton', 'lycra'] -> cotton still hard-excluded AND safety marked unsafe for 'lycra'
        $resMixed = $service->getRecommendations($user, null, 'casual_outdoor', [
            'category' => 'top',
            'avoided_materials' => ['cotton', 'lycra'],
        ]);
        $this->assertSame('unsafe_unresolved_avoided_terms', $resMixed['avoided_preference_safety']);
        $idsMixed = collect($resMixed['recommendations'])->flatMap(fn ($r) => collect($r['products'])->pluck('product_id'))->all();
        $this->assertNotContains('p_cotton', $idsMixed);
        $this->assertStringContainsString('lycra', implode(' ', $resMixed['recommendations'][0]['warnings']));
    }
}
