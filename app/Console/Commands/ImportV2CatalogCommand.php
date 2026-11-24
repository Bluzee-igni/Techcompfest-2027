<?php

namespace App\Console\Commands;

use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportV2CatalogCommand extends Command
{
    protected $signature = 'catalog:import-v2
        {--path= : Path to result_unified_data_v2.json}
        {--limit=0 : Optional limit of records to import (0 = all)}';

    protected $description = 'Import Material Schema V2 dataset into indexed v2_products, v2_material_sections, and v2_material_components tables.';

    public function handle(): int
    {
        $path = $this->option('path')
            ?: storage_path('app/datasets/unified/processed/result_unified_data_v2.json');

        if (! is_file($path)) {
            $this->error("V2 dataset not found at: {$path}");

            return self::FAILURE;
        }

        $raw = file_get_contents($path);
        $records = json_decode((string) $raw, true);
        if (! is_array($records)) {
            $this->error("Invalid JSON array in: {$path}");

            return self::FAILURE;
        }

        $limit = (int) $this->option('limit');
        if ($limit > 0) {
            $records = array_slice($records, 0, $limit);
        }

        $imported = 0;
        $eligibilityCounts = [];

        foreach (array_chunk($records, 250) as $chunk) {
            DB::transaction(function () use ($chunk, &$imported, &$eligibilityCounts): void {
                foreach ($chunk as $rec) {
                    $elig = $rec['eligibility']['material_eligibility'] ?? 'unknown';
                    $eligibilityCounts[$elig] = ($eligibilityCounts[$elig] ?? 0) + 1;

                    $formal = $rec['material_provenance']['formal_verification'] ?? [];
                    $product = V2Product::updateOrCreate(
                        ['product_id' => $rec['product_id']],
                        [
                            'source_dataset' => $rec['source_dataset'] ?? 'unknown',
                            'source_url' => $rec['source_url'] ?? '',
                            'product_name' => $rec['product_name'] ?? '',
                            'category' => $rec['category'] ?? null,
                            'subcategory' => $rec['subcategory'] ?? null,
                            'brand' => $rec['brand'] ?? null,
                            'price_amount' => $rec['price_amount'] ?? null,
                            'price_currency' => $rec['price_currency'] ?? null,
                            'color_families' => $rec['color_families'] ?? [],
                            'fit_type' => $rec['fit_type'] ?? null,
                            'pattern' => $rec['pattern'] ?? null,
                            'style_tags' => $rec['style_tags'] ?? [],
                            'seasons' => $rec['seasons'] ?? [],
                            'image_urls' => $rec['image_urls'] ?? [],
                            'care_notes' => $rec['care_notes'] ?? null,
                            'material_eligibility' => $elig,
                            'catalog_eligibility' => $rec['eligibility']['catalog_eligibility'] ?? 'eligible',
                            'formal_verification_status' => $formal['status'] ?? 'not_ratified',
                            'verified_at' => $rec['material_provenance']['verified_at'] ?? null,
                            'eligibility_reasons' => $rec['eligibility']['eligibility_reasons'] ?? [],
                            'provenance_summary' => $rec['material_provenance'] ?? [],
                        ]
                    );

                    // Replace sections/components cleanly on re-import
                    $product->sections()->delete();

                    foreach ($rec['material_sections'] ?? [] as $secData) {
                        $section = V2MaterialSection::create([
                            'v2_product_id' => $product->id,
                            'section_id' => $secData['section_id'] ?? 'sec_01',
                            'section_name' => $secData['section_name'] ?? 'unspecified',
                            'section_role' => $secData['section_role'] ?? 'unknown',
                            'contact_likelihood' => $secData['contact_likelihood'] ?? 'unknown',
                            'composition_total' => $secData['composition_total'] ?? null,
                            'composition_completeness' => $secData['composition_completeness'] ?? 'missing_or_unparseable',
                            'verification_status' => $secData['verification_status'] ?? 'unverifiable',
                            'source_text' => $secData['provenance']['source_text'] ?? null,
                            'provenance' => $secData['provenance'] ?? [],
                        ]);

                        $compRows = [];
                        $now = now();
                        foreach ($secData['materials'] ?? [] as $matData) {
                            $compRows[] = [
                                'v2_material_section_id' => $section->id,
                                'canonical_material' => $matData['canonical_material'] ?? 'unknown',
                                'material_class' => $matData['material_class'] ?? 'uncertain',
                                'percentage' => $matData['percentage'] ?? null,
                                'base_fiber' => $matData['base_fiber'] ?? null,
                                'sourcing_modifier' => $matData['sourcing_modifier'] ?? null,
                                'treatment_modifier' => $matData['treatment_modifier'] ?? null,
                                'fiber_variant_modifier' => $matData['fiber_variant_modifier'] ?? null,
                                'taxonomy_status' => $matData['taxonomy_status'] ?? 'unrecognized',
                                'decomposition_status' => $matData['decomposition_status'] ?? 'unsupported',
                                'source_text' => $matData['source_text'] ?? null,
                                'provenance' => json_encode($matData['provenance'] ?? [], JSON_UNESCAPED_UNICODE),
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                        if (! empty($compRows)) {
                            V2MaterialComponent::insert($compRows);
                        }
                    }

                    $imported++;
                }
            });
        }

        $this->info("Imported {$imported} V2 products.");
        foreach ($eligibilityCounts as $status => $count) {
            $this->line("  {$status}: {$count}");
        }

        return self::SUCCESS;
    }
}
