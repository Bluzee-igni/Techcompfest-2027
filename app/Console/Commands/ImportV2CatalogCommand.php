<?php

namespace App\Console\Commands;

use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Services\Catalog\JsonArrayStreamReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ImportV2CatalogCommand extends Command
{
    protected $signature = 'catalog:import-v2
        {--path= : Path to result_unified_data_v2.json}
        {--limit=0 : Optional limit of records to import (0 = all)}';

    protected $description = 'Import Material Schema V2 dataset into indexed v2_products, v2_material_sections, and v2_material_components tables.';

    private const CHUNK_SIZE = 250;

    public function handle(JsonArrayStreamReader $streamReader): int
    {
        $path = $this->option('path')
            ?: storage_path('app/datasets/unified/processed/result_unified_data_v2.json');

        if (! is_file($path)) {
            $this->error("V2 dataset not found at: {$path}");

            return self::FAILURE;
        }

        $limit = max(0, (int) $this->option('limit'));
        $lockPath = storage_path('app/v2_catalog_import.lock');
        $lockDir = dirname($lockPath);
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }

        $lockHandle = @fopen($lockPath, 'c+');
        if ($lockHandle === false || ! flock($lockHandle, LOCK_EX | LOCK_NB)) {
            if (is_resource($lockHandle)) {
                fclose($lockHandle);
            }
            $this->error('Another V2 catalog import is currently running.');

            return self::FAILURE;
        }

        $imported = 0;
        $eligibilityCounts = [];
        $seenProductIds = [];

        try {
            DB::transaction(function () use (
                $streamReader,
                $path,
                $limit,
                &$imported,
                &$eligibilityCounts,
                &$seenProductIds
            ): void {
                $hasExistingProducts = V2Product::query()->exists();
                if ($hasExistingProducts && $limit === 0) {
                    // Full re-import inside atomic transaction: clear child tables once to avoid per-chunk FK scans
                    V2MaterialComponent::query()->delete();
                    V2MaterialSection::query()->delete();
                    $hasExistingProducts = false;
                }
                $chunk = [];
                $chunkIds = [];

                foreach ($streamReader->stream($path, $limit) as $record) {
                    $productId = $record['product_id'] ?? null;
                    if (! is_string($productId) || trim($productId) === '') {
                        throw new RuntimeException('Invalid V2 record: missing or empty product_id.');
                    }

                    if (isset($seenProductIds[$productId])) {
                        $this->warn("Duplicate product_id '{$productId}' in input; updating existing record.");
                        if (isset($chunkIds[$productId])) {
                            $this->persistChunk($chunk, $hasExistingProducts, $imported, $eligibilityCounts);
                            $chunk = [];
                            $chunkIds = [];
                        }
                        $hasExistingProducts = true;
                    }
                    $seenProductIds[$productId] = true;

                    $chunk[] = $record;
                    $chunkIds[$productId] = true;
                    if (count($chunk) >= self::CHUNK_SIZE) {
                        $this->persistChunk($chunk, $hasExistingProducts, $imported, $eligibilityCounts);
                        $chunk = [];
                        $chunkIds = [];
                    }
                }

                if (! empty($chunk)) {
                    $this->persistChunk($chunk, $hasExistingProducts, $imported, $eligibilityCounts);
                }
            });
        } catch (Throwable $e) {
            $this->error("V2 catalog import failed (rolled back): {$e->getMessage()}");

            return self::FAILURE;
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }

        $this->info("Imported {$imported} V2 products.");
        foreach ($eligibilityCounts as $status => $count) {
            $this->line("  {$status}: {$count}");
        }

        return self::SUCCESS;
    }

    /**
     * Persist a chunk of V2 records using bulk upsert and bulk inserts.
     *
     * @param  array<int, array<string, mixed>>  $chunk
     * @param  array<string, int>  $eligibilityCounts
     */
    protected function persistChunk(array $chunk, bool $hasExistingProducts, int &$imported, array &$eligibilityCounts): void
    {
        $now = now()->toDateTimeString();
        $productRows = [];
        $chunkProductIds = [];
        $sectionsByProductId = [];

        foreach ($chunk as $rec) {
            $productId = (string) $rec['product_id'];
            $elig = $rec['eligibility']['material_eligibility'] ?? 'unknown';
            $eligibilityCounts[$elig] = ($eligibilityCounts[$elig] ?? 0) + 1;

            $formal = $rec['material_provenance']['formal_verification'] ?? [];
            $targetGender = $this->resolveTargetGender(
                $rec['target_gender'] ?? null,
                $rec['product_name'] ?? null,
            );

            $productRows[] = [
                'product_id' => $productId,
                'source_dataset' => $rec['source_dataset'] ?? 'unknown',
                'source_url' => $rec['source_url'] ?? '',
                'product_name' => $rec['product_name'] ?? '',
                'category' => $rec['category'] ?? null,
                'target_gender' => $targetGender,
                'subcategory' => $rec['subcategory'] ?? null,
                'brand' => $rec['brand'] ?? null,
                'price_amount' => $rec['price_amount'] ?? null,
                'price_currency' => $rec['price_currency'] ?? null,
                'color_families' => json_encode($rec['color_families'] ?? [], JSON_UNESCAPED_UNICODE),
                'fit_type' => $this->resolveFitType($rec['fit_type'] ?? null, $rec['product_name'] ?? null),
                'pattern' => $rec['pattern'] ?? null,
                'style_tags' => json_encode($rec['style_tags'] ?? [], JSON_UNESCAPED_UNICODE),
                'seasons' => json_encode($rec['seasons'] ?? [], JSON_UNESCAPED_UNICODE),
                'image_urls' => json_encode($rec['image_urls'] ?? [], JSON_UNESCAPED_UNICODE),
                'care_notes' => $rec['care_notes'] ?? null,
                'material_eligibility' => $elig,
                'catalog_eligibility' => $rec['eligibility']['catalog_eligibility'] ?? 'eligible',
                'formal_verification_status' => $formal['status'] ?? 'not_ratified',
                'verified_at' => $rec['material_provenance']['verified_at'] ?? null,
                'eligibility_reasons' => json_encode($rec['eligibility']['eligibility_reasons'] ?? [], JSON_UNESCAPED_UNICODE),
                'provenance_summary' => json_encode($rec['material_provenance'] ?? [], JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $chunkProductIds[] = $productId;
            $sectionsByProductId[$productId] = $rec['material_sections'] ?? [];
            $imported++;
        }

        V2Product::upsert(
            $productRows,
            ['product_id'],
            [
                'source_dataset',
                'source_url',
                'product_name',
                'category',
                'target_gender',
                'subcategory',
                'brand',
                'price_amount',
                'price_currency',
                'color_families',
                'fit_type',
                'pattern',
                'style_tags',
                'seasons',
                'image_urls',
                'care_notes',
                'material_eligibility',
                'catalog_eligibility',
                'formal_verification_status',
                'verified_at',
                'eligibility_reasons',
                'provenance_summary',
                'updated_at',
            ]
        );

        /** @var array<string, int> $productIdMap */
        $productIdMap = V2Product::whereIn('product_id', $chunkProductIds)
            ->pluck('id', 'product_id')
            ->all();

        $v2ProductIds = array_values($productIdMap);

        // Cleanly replace existing sections/components on re-import (0 queries on fresh import)
        if ($hasExistingProducts) {
            $existingSectionIds = V2MaterialSection::whereIn('v2_product_id', $v2ProductIds)
                ->pluck('id')
                ->all();

            if (! empty($existingSectionIds)) {
                foreach (array_chunk($existingSectionIds, 500) as $idChunk) {
                    V2MaterialComponent::whereIn('v2_material_section_id', $idChunk)->delete();
                }
                foreach (array_chunk($existingSectionIds, 500) as $idChunk) {
                    V2MaterialSection::whereIn('id', $idChunk)->delete();
                }
            }
        }

        $sectionRows = [];
        $sectionMaterialsQueue = [];

        foreach ($chunkProductIds as $productId) {
            $v2ProductId = $productIdMap[$productId];
            foreach ($sectionsByProductId[$productId] as $secData) {
                $sectionRows[] = [
                    'v2_product_id' => $v2ProductId,
                    'section_id' => $secData['section_id'] ?? 'sec_01',
                    'section_name' => $secData['section_name'] ?? 'unspecified',
                    'section_role' => $secData['section_role'] ?? 'unknown',
                    'contact_likelihood' => $secData['contact_likelihood'] ?? 'unknown',
                    'composition_total' => $secData['composition_total'] ?? null,
                    'composition_completeness' => $secData['composition_completeness'] ?? 'missing_or_unparseable',
                    'verification_status' => $secData['verification_status'] ?? 'unverifiable',
                    'source_text' => $secData['provenance']['source_text'] ?? null,
                    'provenance' => json_encode($secData['provenance'] ?? [], JSON_UNESCAPED_UNICODE),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $sectionMaterialsQueue[$v2ProductId][] = $secData['materials'] ?? [];
            }
        }

        if (empty($sectionRows)) {
            return;
        }

        $prevMaxSectionId = (int) (V2MaterialSection::query()->max('id') ?? 0);

        foreach (array_chunk($sectionRows, self::CHUNK_SIZE) as $secBatch) {
            V2MaterialSection::insert($secBatch);
        }

        // Fetch newly inserted section IDs via primary key index (avoids FK full-table scan on SQLite)
        $insertedSections = V2MaterialSection::where('id', '>', $prevMaxSectionId)
            ->orderBy('id')
            ->get(['id', 'v2_product_id']);

        $sectionCursor = [];
        $componentRows = [];

        foreach ($insertedSections as $secRow) {
            $pid = (int) $secRow->v2_product_id;
            $idx = $sectionCursor[$pid] ?? 0;
            $sectionCursor[$pid] = $idx + 1;

            $materials = $sectionMaterialsQueue[$pid][$idx] ?? [];
            foreach ($materials as $matData) {
                $componentRows[] = [
                    'v2_material_section_id' => $secRow->id,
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
        }

        if (! empty($componentRows)) {
            foreach (array_chunk($componentRows, self::CHUNK_SIZE) as $compBatch) {
                V2MaterialComponent::insert($compBatch);
            }
        }
    }

    /**
     * Preserve explicit catalog fit_type or deterministically extract only unambiguous fit keywords from product title.
     */
    protected function resolveFitType(mixed $sourceFitType, mixed $productName): ?string
    {
        if (is_string($sourceFitType) && trim($sourceFitType) !== '') {
            return trim($sourceFitType);
        }

        if (! is_string($productName) || trim($productName) === '') {
            return null;
        }

        $title = strtolower($productName);

        if (preg_match('/\b(oversized|oversize|relaxed|loose|baggy|boyfriend|slouchy|wide[\s-]leg|floaty)\b/', $title) === 1) {
            return 'loose';
        }

        if (preg_match('/\b(slim[\s-]fit|slim|skinny|bodycon|fitted|muscle[\s-]fit|tight|compression)\b/', $title) === 1) {
            return 'fitted';
        }

        if (preg_match('/\b(regular[\s-]fit|regular|classic[\s-]fit|straight[\s-]fit|straight[\s-]leg)\b/', $title) === 1) {
            return 'regular';
        }

        return null;
    }

    /**
     * Preserve explicit target_gender or deterministically infer unisex items from product title.
     */
    protected function resolveTargetGender(mixed $sourceTargetGender, mixed $productName): string
    {
        if (is_string($sourceTargetGender)) {
            $normalized = strtolower(trim($sourceTargetGender));
            if (in_array($normalized, ['women', 'unisex', 'men'], true)) {
                return $normalized;
            }
        }

        if (is_string($productName) && preg_match('/\bunisex\b/i', $productName) === 1) {
            return 'unisex';
        }

        return 'women';
    }
}
