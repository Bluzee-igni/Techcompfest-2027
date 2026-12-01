<?php

namespace Tests\Feature;

use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class V2CatalogImporterTest extends TestCase
{
    use RefreshDatabase;

    private function makeRecord(string $productId, string $material = 'cotton', array $modifiers = []): array
    {
        return [
            'product_id' => $productId,
            'source_dataset' => 'asos',
            'source_url' => "https://example.com/{$productId}",
            'product_name' => "Product {$productId}",
            'category' => 'top',
            'subcategory' => 't-shirt',
            'brand' => 'TestBrand',
            'price_amount' => 29.99,
            'price_currency' => null,
            'color_families' => ['black'],
            'fit_type' => null,
            'pattern' => null,
            'style_tags' => ['casual'],
            'seasons' => [],
            'image_urls' => ['https://example.com/img.jpg'],
            'care_notes' => null,
            'material_sections' => [
                [
                    'section_id' => 'sec_01_main',
                    'section_name' => 'main',
                    'section_role' => 'primary_shell',
                    'contact_likelihood' => 'likely_direct',
                    'composition_total' => 100.0,
                    'composition_completeness' => 'complete_100',
                    'verification_status' => 'unverified_extracted',
                    'provenance' => ['source_text' => 'Main: 100% Cotton'],
                    'materials' => [
                        [
                            'canonical_material' => $material,
                            'material_class' => 'fiber',
                            'percentage' => 100.0,
                            'base_fiber' => $material,
                            'sourcing_modifier' => $modifiers['sourcing_modifier'] ?? null,
                            'treatment_modifier' => $modifiers['treatment_modifier'] ?? null,
                            'fiber_variant_modifier' => $modifiers['fiber_variant_modifier'] ?? null,
                            'taxonomy_status' => 'canonical',
                            'decomposition_status' => 'exact_base',
                            'source_text' => '100% Cotton',
                            'provenance' => ['raw_label' => 'Cotton'],
                        ],
                    ],
                ],
            ],
            'material_provenance' => [
                'formal_verification' => ['status' => 'not_ratified'],
                'verified_at' => null,
            ],
            'eligibility' => [
                'material_eligibility' => 'valid_unverified',
                'catalog_eligibility' => 'eligible',
                'eligibility_reasons' => ['complete_composition'],
            ],
        ];
    }

    public function test_streaming_importer_preserves_modifiers_provenance_and_is_idempotent(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'v2_ok_') . '.json';
        $records = [
            $this->makeRecord('p_001', 'organic_cotton', [
                'sourcing_modifier' => 'organic',
                'treatment_modifier' => 'brushed',
                'fiber_variant_modifier' => 'combed',
            ]),
            $this->makeRecord('p_002', 'linen'),
        ];
        file_put_contents($tmpPath, json_encode($records, JSON_UNESCAPED_UNICODE));

        try {
            $this->artisan('catalog:import-v2', ['--path' => $tmpPath])
                ->assertExitCode(0);

            $this->assertSame(2, V2Product::count());
            $this->assertSame(2, V2MaterialSection::count());
            $this->assertSame(2, V2MaterialComponent::count());

            $comp = V2MaterialComponent::where('canonical_material', 'organic_cotton')->firstOrFail();
            $this->assertSame('organic', $comp->sourcing_modifier);
            $this->assertSame('brushed', $comp->treatment_modifier);
            $this->assertSame('combed', $comp->fiber_variant_modifier);
            $this->assertSame(['raw_label' => 'Cotton'], $comp->provenance);

            // Re-run idempotently
            $this->artisan('catalog:import-v2', ['--path' => $tmpPath])
                ->assertExitCode(0);

            $this->assertSame(2, V2Product::count());
            $this->assertSame(2, V2MaterialSection::count());
            $this->assertSame(2, V2MaterialComponent::count());
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_malformed_json_at_end_of_file_rolls_back_atomically(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'v2_bad_') . '.json';
        $validFirst = json_encode($this->makeRecord('p_valid_1'));
        // Valid first object followed by malformed/truncated second object at end of file
        file_put_contents($tmpPath, "[{$validFirst}, {\"product_id\": \"p_broken\", \"category\": ");

        try {
            $this->artisan('catalog:import-v2', ['--path' => $tmpPath])
                ->assertExitCode(1);

            $this->assertSame(0, V2Product::count());
            $this->assertSame(0, V2MaterialSection::count());
            $this->assertSame(0, V2MaterialComponent::count());
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_duplicate_product_id_in_dataset_upserts_cleanly_with_warning(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'v2_dup_') . '.json';
        $first = $this->makeRecord('p_dup_1', 'cotton');
        $second = $this->makeRecord('p_dup_1', 'linen');
        $second['product_name'] = 'Updated Duplicate Product';
        file_put_contents($tmpPath, json_encode([$first, $second]));

        try {
            $this->artisan('catalog:import-v2', ['--path' => $tmpPath])
                ->expectsOutputToContain("Duplicate product_id 'p_dup_1'")
                ->assertExitCode(0);

            $this->assertSame(1, V2Product::count());
            $this->assertSame(1, V2MaterialSection::count());
            $this->assertSame(1, V2MaterialComponent::count());
            $this->assertSame('Updated Duplicate Product', V2Product::firstOrFail()->product_name);
            $this->assertSame('linen', V2MaterialComponent::firstOrFail()->canonical_material);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_mid_import_database_failure_across_chunks_rolls_back_all_chunks(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'v2_midfail_') . '.json';
        $records = [];
        // 260 records (> 250 chunk size) so chunk 1 commits to the transaction before failure in chunk 2
        for ($i = 1; $i <= 260; $i++) {
            $records[] = $this->makeRecord(sprintf('p_chunk_%03d', $i));
        }
        file_put_contents($tmpPath, json_encode($records));

        // Simulate DB failure when inserting into v2_material_components during chunk 2
        $insertCount = 0;
        DB::listen(function ($query) use (&$insertCount) {
            if (preg_match('/\binsert\s+into\s+[`"]?v2_material_components[`"]?\b/i', $query->sql) === 1) {
                $insertCount++;
                if ($insertCount >= 2) {
                    throw new RuntimeException('Simulated mid-import database failure');
                }
            }
        });

        try {
            $this->artisan('catalog:import-v2', ['--path' => $tmpPath])
                ->assertExitCode(1);

            $this->assertSame(0, V2Product::count());
            $this->assertSame(0, V2MaterialSection::count());
            $this->assertSame(0, V2MaterialComponent::count());
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_reimport_failure_on_populated_database_rolls_back_and_preserves_existing_data(): void
    {
        $initialPath = tempnam(sys_get_temp_dir(), 'v2_init_') . '.json';
        $badReimportPath = tempnam(sys_get_temp_dir(), 'v2_reimp_bad_') . '.json';

        file_put_contents($initialPath, json_encode([
            $this->makeRecord('p_old_1', 'cotton'),
            $this->makeRecord('p_old_2', 'linen'),
        ]));

        $validNew = json_encode($this->makeRecord('p_new_1', 'silk'));
        file_put_contents($badReimportPath, "[{$validNew}, {\"product_id\": \"p_new_broken\", ");

        try {
            // 1. Populate initial catalog
            $this->artisan('catalog:import-v2', ['--path' => $initialPath])
                ->assertExitCode(0);

            $this->assertSame(2, V2Product::count());
            $this->assertSame(2, V2MaterialSection::count());
            $this->assertSame(2, V2MaterialComponent::count());

            // 2. Full re-import fails at end of file after deleting old sections/components inside transaction
            $this->artisan('catalog:import-v2', ['--path' => $badReimportPath])
                ->assertExitCode(1);

            // 3. Old data (products, sections, components) must remain 100% intact
            $this->assertSame(2, V2Product::count());
            $this->assertSame(2, V2MaterialSection::count());
            $this->assertSame(2, V2MaterialComponent::count());
            $this->assertNotNull(V2Product::where('product_id', 'p_old_1')->first());
            $this->assertNotNull(V2Product::where('product_id', 'p_old_2')->first());
            $this->assertNull(V2Product::where('product_id', 'p_new_1')->first());
        } finally {
            @unlink($initialPath);
            @unlink($badReimportPath);
        }
    }

    public function test_concurrent_import_is_blocked_fail_safe_by_exclusive_lock(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'v2_lock_') . '.json';
        file_put_contents($tmpPath, json_encode([$this->makeRecord('p_lock_1')]));

        $lockPath = storage_path('app/v2_catalog_import.lock');
        if (! is_dir(dirname($lockPath))) {
            @mkdir(dirname($lockPath), 0755, true);
        }
        $handle = fopen($lockPath, 'c+');
        $this->assertNotFalse($handle);
        $this->assertTrue(flock($handle, LOCK_EX | LOCK_NB));

        try {
            $this->artisan('catalog:import-v2', ['--path' => $tmpPath])
                ->expectsOutputToContain('Another V2 catalog import is currently running.')
                ->assertExitCode(1);

            $this->assertSame(0, V2Product::count());
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
            @unlink($tmpPath);
        }
    }
}
