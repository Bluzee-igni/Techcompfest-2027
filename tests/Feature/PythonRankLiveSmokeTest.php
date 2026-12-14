<?php

namespace Tests\Feature;

use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Services\Recommendation\V2\V2RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * Live Laravel↔Python smoke test (T4).
 *
 * Skipped unless SKINFIT_LIVE_SMOKE=1 so the normal suite is unaffected.
 * Uses real HTTP to a locally running Python service; no Http::fake here.
 */
class PythonRankLiveSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('SKINFIT_LIVE_SMOKE') !== '1') {
            $this->markTestSkipped('Live smoke disabled. Set SKINFIT_LIVE_SMOKE=1 with Python running on 127.0.0.1:8001.');
        }

        $this->createRankedProduct('rank_a', 10.0, true);
        $this->createRankedProduct('rank_b', 90.0);
        $this->createRankedProduct('rank_c', 50.0);

        Config::set('skinfit_python.base_url', 'http://127.0.0.1:8001');
        Config::set('skinfit_python.service_token', (string) (getenv('SKINFIT_AI_SERVICE_TOKEN') ?: ''));
        Config::set('skinfit_python.python_taxonomy_version', '1.0.0');
        Config::set('skinfit_python.rank_timeout_seconds', 2);
    }

    protected function createRankedProduct(string $pid, float $cottonPercentage, bool $verified = false): V2Product
    {
        $product = V2Product::create([
            'product_id' => $pid,
            'source_dataset' => 'asos',
            'source_url' => "https://example.com/{$pid}",
            'product_name' => "Product {$pid}",
            'category' => 'one_piece',
            'subcategory' => 'dress',
            'brand' => 'TestBrand',
            'price_amount' => 30.0,
            'price_currency' => null,
            'color_families' => ['black'],
            'fit_type' => null,
            'pattern' => null,
            'style_tags' => [],
            'seasons' => [],
            'image_urls' => ['https://example.com/img.jpg'],
            'care_notes' => 'Machine wash',
            'material_eligibility' => $verified ? 'verified_eligible' : 'valid_unverified',
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => $verified ? 'ratified' : 'not_ratified',
            'verified_at' => $verified ? now() : null,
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
            'source_text' => 'Main: mixed fibers',
            'provenance' => [],
        ]);

        foreach ([
            ['canonical_material' => 'cotton', 'base_fiber' => 'cotton', 'percentage' => $cottonPercentage],
            ['canonical_material' => 'polyester', 'base_fiber' => 'polyester', 'percentage' => 100.0 - $cottonPercentage],
        ] as $component) {
            V2MaterialComponent::create(array_merge([
                'v2_material_section_id' => $section->id,
                'material_class' => 'fiber',
                'taxonomy_status' => 'canonical',
                'decomposition_status' => 'exact_base',
                'source_text' => $component['percentage'].'% '.$component['canonical_material'],
                'provenance' => [],
            ], $component));
        }

        return $product->fresh('sections.components');
    }

    protected function recommend(): array
    {
        return app(V2RecommendationService::class)->getRecommendations(null, null, 'casual_outdoor', [
            'preferred_materials' => ['cotton'],
        ]);
    }

    protected function recommendationIds(array $result): array
    {
        return array_map(
            fn (array $r): string => $r['products'][0]['product_id'],
            $result['recommendations'] ?? []
        );
    }

    public function test_live_python_success_same_set_and_order_reported(): void
    {
        Config::set('skinfit_python.rank_enabled', false);
        $baselineIds = $this->recommendationIds($this->recommend());

        Config::set('skinfit_python.rank_enabled', true);
        $live = $this->recommend();
        $liveIds = $this->recommendationIds($live);

        fwrite(STDERR, "\n[LIVE] baseline_v2=".implode(',', $baselineIds)." python=".implode(',', $liveIds)."\n");
        if (is_dir('/tmp/opencode')) {
            file_put_contents('/tmp/opencode/live-orders.json', json_encode(['baseline' => $baselineIds, 'python' => $liveIds, 'latency_ms' => $live['ranking_latency_ms'] ?? null]));
        }

        $this->assertSame('python', $live['ranking_source']);
        $this->assertArrayHasKey('ranking_latency_ms', $live);
        $this->assertEqualsCanonicalizing($baselineIds, $liveIds);
        $this->assertNotSame($baselineIds, $liveIds, 'Python order should differ from V2 on percentage-weighted input.');
    }

    public function test_live_dead_port_falls_back_to_v2(): void
    {
        Config::set('skinfit_python.rank_enabled', false);
        $baselineIds = $this->recommendationIds($this->recommend());

        Config::set('skinfit_python.rank_enabled', true);
        Config::set('skinfit_python.base_url', 'http://127.0.0.1:59999');
        $result = $this->recommend();

        $this->assertSame('v2_fallback', $result['ranking_source']);
        $this->assertSame($baselineIds, $this->recommendationIds($result));
    }

    public function test_live_wrong_token_falls_back_to_v2(): void
    {
        Config::set('skinfit_python.rank_enabled', false);
        $baselineIds = $this->recommendationIds($this->recommend());

        Config::set('skinfit_python.rank_enabled', true);
        Config::set('skinfit_python.service_token', 'wrong-token-wrong-token-wrong-token-0000');
        $result = $this->recommend();

        $this->assertSame('v2_fallback', $result['ranking_source']);
        $this->assertSame($baselineIds, $this->recommendationIds($result));
    }

    public function test_live_latency_over_20_sequential_calls(): void
    {
        Config::set('skinfit_python.rank_enabled', true);

        $latencies = [];
        for ($i = 0; $i < 20; $i++) {
            $result = $this->recommend();
            $this->assertSame('python', $result['ranking_source']);
            $latencies[] = (int) $result['ranking_latency_ms'];
        }

        sort($latencies);
        $count = count($latencies);
        $median = $count % 2 === 0
            ? ($latencies[($count / 2) - 1] + $latencies[$count / 2]) / 2
            : $latencies[intdiv($count, 2)];
        $p95 = $latencies[(int) ceil(0.95 * $count) - 1];
        $stats = [
            'min' => $latencies[0],
            'median' => $median,
            'p95' => $p95,
            'max' => $latencies[$count - 1],
            'n' => $count,
        ];

        fwrite(STDERR, "\n[LIVE-LATENCY] ".json_encode($stats)."\n");
        if (is_dir('/tmp/opencode')) {
            file_put_contents('/tmp/opencode/live-latency.json', json_encode($stats));
        }

        $this->assertSame(20, $count);
    }
}
