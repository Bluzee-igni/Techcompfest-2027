<?php

namespace Tests\Unit;

use App\Services\Python\PythonRankRequestSerializer;
use Tests\TestCase;

/**
 * B-2 (approved A + null-A): additive per-material broadcast of the
 * SERVER-SIDE section contact_likelihood into the Python rank contract.
 *
 * Scope guard (owner decision 4): this serializer is harness/experimental
 * only — no production caller exists (verified by grep over app/); the
 * Laravel production ranking path (V2RecommendationService) never calls it.
 * Contact is a heuristic internal estimate, never a verification fact.
 */
class PythonRankSerializerContactTest extends TestCase
{
    private function makeComponent(array $overrides = []): array
    {
        return array_merge([
            'canonical_material' => 'cotton',
            'material_class' => 'fiber',
            'base_fiber' => 'cotton',
            'taxonomy_status' => 'canonical',
            'percentage' => 100.0,
            'provenance' => ['raw_label' => 'Cotton'],
        ], $overrides);
    }

    private function product(array $sections): array
    {
        return ['product_id' => 'p1', 'category' => 'top', 'sections' => $sections];
    }

    private function materials(array $product): array
    {
        return (new PythonRankRequestSerializer)->serializeProduct($product)['materials'];
    }

    public function test_broadcasts_section_contact_to_every_component(): void
    {
        $materials = $this->materials($this->product([
            ['contact_likelihood' => 'likely_direct', 'components' => [$this->makeComponent()]],
        ]));

        $this->assertSame('likely_direct', $materials[0]['contact_likelihood']);
        // Composition untouched by the broadcast.
        $this->assertSame(100.0, $materials[0]['percentage']);
    }

    public function test_unknown_is_preserved_not_turned_into_null(): void
    {
        $materials = $this->materials($this->product([
            ['contact_likelihood' => 'unknown', 'components' => [$this->makeComponent()]],
        ]));

        $this->assertArrayHasKey('contact_likelihood', $materials[0]);
        $this->assertSame('unknown', $materials[0]['contact_likelihood']);
    }

    public function test_absent_null_and_invalid_section_contact_emit_no_field(): void
    {
        $absent = $this->materials($this->product([
            ['components' => [$this->makeComponent()]],
        ]));
        $null = $this->materials($this->product([
            ['contact_likelihood' => null, 'components' => [$this->makeComponent()]],
        ]));
        $invalid = $this->materials($this->product([
            ['contact_likelihood' => 'direct-ish', 'components' => [$this->makeComponent()]],
        ]));

        // Null semantics A (legacy): no field -> Python legacy neutral 1.0.
        // Invalid server-side values are omitted rather than breaking the payload.
        $this->assertArrayNotHasKey('contact_likelihood', $absent[0]);
        $this->assertArrayNotHasKey('contact_likelihood', $null[0]);
        $this->assertArrayNotHasKey('contact_likelihood', $invalid[0]);
    }

    public function test_same_material_in_multiple_sections_uses_maximum_contact(): void
    {
        $materials = $this->materials($this->product([
            ['contact_likelihood' => 'unlikely_direct', 'components' => [$this->makeComponent(['percentage' => 50.0])]],
            ['contact_likelihood' => 'likely_direct', 'components' => [$this->makeComponent(['percentage' => 50.0])]],
        ]));

        $this->assertCount(2, $materials);
        $this->assertSame(['likely_direct', 'likely_direct'], array_column($materials, 'contact_likelihood'));
        $this->assertSame([50.0, 50.0], array_column($materials, 'percentage'));
    }

    public function test_different_materials_keep_their_section_contact(): void
    {
        $wool = $this->makeComponent([
            'canonical_material' => 'wool', 'base_fiber' => 'wool', 'percentage' => 100.0,
            'provenance' => ['raw_label' => 'Wool'],
        ]);
        $materials = $this->materials($this->product([
            ['contact_likelihood' => 'likely_direct', 'components' => [$this->makeComponent()]],
            ['contact_likelihood' => 'possible_direct', 'components' => [$wool]],
        ]));

        $this->assertSame(
            ['likely_direct', 'possible_direct'],
            array_column($materials, 'contact_likelihood')
        );
    }

    public function test_contact_never_carries_verification_or_eligibility(): void
    {
        $materials = $this->materials($this->product([
            [
                'contact_likelihood' => 'likely_direct',
                'verification_status' => 'verified_eligible',
                'components' => [$this->makeComponent()],
            ],
        ]));

        $flat = json_encode($materials, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('verification', $flat);
        $this->assertStringNotContainsString('eligibility', $flat);
        $this->assertStringNotContainsString('provenance', $flat);
    }

    public function test_legacy_payload_without_section_contact_is_unchanged(): void
    {
        // Golden-case shapes (no contact anywhere) must serialize exactly as before.
        $materials = $this->materials($this->product([
            ['section_role' => 'main', 'components' => [$this->makeComponent()]],
        ]));

        $this->assertArrayNotHasKey('contact_likelihood', $materials[0]);
        $this->assertSame('Cotton', $materials[0]['raw_label']);
        $this->assertSame('cotton', $materials[0]['canonical_material']);
    }
}
