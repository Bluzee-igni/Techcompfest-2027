<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Services\Recommendation\V2\V2RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PythonRankIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['rank_a', 'rank_b', 'rank_c'] as $pid) {
            $this->createV2Product(['product_id' => $pid, 'category' => 'one_piece']);
        }

        Config::set('skinfit_python.base_url', 'http://python.test');
        Config::set('skinfit_python.service_token', 'test-rank-token-do-not-log-0123456789');
        Config::set('skinfit_python.python_taxonomy_version', '1.0.0');
        Config::set('skinfit_python.rank_timeout_seconds', 2);
    }

    protected function createV2Product(array $overrides = []): V2Product
    {
        $pid = $overrides['product_id'] ?? ('test_' . uniqid());
        $product = V2Product::create(array_merge([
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
            'material_eligibility' => 'valid_unverified',
            'catalog_eligibility' => 'eligible',
            'formal_verification_status' => 'not_ratified',
            'verified_at' => null,
            'eligibility_reasons' => [],
            'provenance_summary' => [],
        ], $overrides));

        $section = V2MaterialSection::create([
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
        ]);

        V2MaterialComponent::create([
            'v2_material_section_id' => $section->id,
            'canonical_material' => 'cotton',
            'material_class' => 'fiber',
            'percentage' => 100.0,
            'base_fiber' => 'cotton',
            'taxonomy_status' => 'canonical',
            'decomposition_status' => 'exact_base',
            'source_text' => '100% Cotton',
            'provenance' => [],
        ]);

        return $product->fresh('sections.components');
    }

    protected function recommend(): array
    {
        return app(V2RecommendationService::class)->getRecommendations(null, null, 'casual_outdoor');
    }

    protected function recommendationIds(array $result): array
    {
        return array_map(
            fn (array $r): string => $r['products'][0]['product_id'],
            $result['recommendations'] ?? []
        );
    }

    protected function rankResponse(array $ids): array
    {
        return [
            'request_id' => 'req-rank-test',
            'algorithm' => 'rule-based-v2',
            'algorithm_version' => '1.0.0',
            'taxonomy_version' => '1.0.0',
            'ranked' => array_map(
                fn (string $id, int $i): array => [
                    'product_id' => $id,
                    'score' => 10.0 - $i,
                    'rank' => $i + 1,
                    'reason_codes' => ['preferred_material_match'],
                ],
                $ids,
                array_keys($ids)
            ),
        ];
    }

    public function test_flag_off_keeps_baseline_order_and_does_not_call_python(): void
    {
        Config::set('skinfit_python.rank_enabled', false);
        Http::fake();

        $result = $this->recommend();

        $this->assertSame(['rank_a', 'rank_b', 'rank_c'], $this->recommendationIds($result));
        $this->assertSame('v2', $result['ranking_source']);
        Http::assertSentCount(0);
    }

    public function test_python_success_reorders_without_changing_item_set(): void
    {
        Config::set('skinfit_python.rank_enabled', true);
        Http::fake([
            'python.test/api/v1/rank' => Http::response($this->rankResponse(['rank_c', 'rank_b', 'rank_a']), 200),
        ]);

        $result = $this->recommend();

        $this->assertSame(['rank_c', 'rank_b', 'rank_a'], $this->recommendationIds($result));
        $this->assertEqualsCanonicalizing(['rank_a', 'rank_b', 'rank_c'], $this->recommendationIds($result));
        $this->assertSame('python', $result['ranking_source']);
        $this->assertArrayHasKey('ranking_latency_ms', $result);

        Http::assertSent(function ($request) {
            return $request->url() === 'http://python.test/api/v1/rank'
                && ($request->header('X-Service-Token')[0] ?? '') === 'test-rank-token-do-not-log-0123456789';
        });
    }

    public function test_timeout_falls_back_to_v2_order(): void
    {
        Config::set('skinfit_python.rank_enabled', true);
        Http::fake(function (): never {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $result = $this->recommend();

        $this->assertSame(['rank_a', 'rank_b', 'rank_c'], $this->recommendationIds($result));
        $this->assertSame('v2_fallback', $result['ranking_source']);
        $this->assertArrayHasKey('ranking_latency_ms', $result);
    }

    public function test_http_500_falls_back_to_v2_order(): void
    {
        Config::set('skinfit_python.rank_enabled', true);
        Http::fake([
            'python.test/api/v1/rank' => Http::response(['code' => 'ranking_unavailable', 'message' => 'down'], 500),
        ]);

        $result = $this->recommend();

        $this->assertSame(['rank_a', 'rank_b', 'rank_c'], $this->recommendationIds($result));
        $this->assertSame('v2_fallback', $result['ranking_source']);
    }

    public function test_invalid_response_falls_back_to_v2_order(): void
    {
        Config::set('skinfit_python.rank_enabled', true);
        Http::fake([
            'python.test/api/v1/rank' => Http::response([
                'request_id' => 'req-rank-test',
                'algorithm' => 'rule-based-v2',
                'algorithm_version' => '1.0.0',
                'taxonomy_version' => '1.0.0',
                'ranked' => [['product_id' => 'rank_c']],
            ], 200),
        ]);

        $result = $this->recommend();

        $this->assertSame(['rank_a', 'rank_b', 'rank_c'], $this->recommendationIds($result));
        $this->assertSame('v2_fallback', $result['ranking_source']);
    }

    public function test_missing_ranked_item_stays_in_survivor_set_after_ranked_items(): void
    {
        Config::set('skinfit_python.rank_enabled', true);
        Http::fake([
            'python.test/api/v1/rank' => Http::response($this->rankResponse(['rank_c']), 200),
        ]);

        $result = $this->recommend();

        $this->assertSame(['rank_c', 'rank_a', 'rank_b'], $this->recommendationIds($result));
        $this->assertEqualsCanonicalizing(['rank_a', 'rank_b', 'rank_c'], $this->recommendationIds($result));
        $this->assertSame('python', $result['ranking_source']);
    }

    public function test_extra_ranked_item_falls_back_without_changing_survivor_set(): void
    {
        Config::set('skinfit_python.rank_enabled', true);
        Http::fake([
            'python.test/api/v1/rank' => Http::response($this->rankResponse(['rank_x', 'rank_a']), 200),
        ]);

        $result = $this->recommend();

        $this->assertSame(['rank_a', 'rank_b', 'rank_c'], $this->recommendationIds($result));
        $this->assertEqualsCanonicalizing(['rank_a', 'rank_b', 'rank_c'], $this->recommendationIds($result));
        $this->assertSame('v2_fallback', $result['ranking_source']);
    }

    public function test_service_token_is_not_written_to_logs_on_fallback(): void
    {
        Config::set('skinfit_python.rank_enabled', true);
        Log::spy();
        Http::fake([
            'python.test/api/v1/rank' => Http::response(['code' => 'ranking_unavailable', 'message' => 'down'], 500),
        ]);

        $result = $this->recommend();

        $this->assertSame('v2_fallback', $result['ranking_source']);
        Log::shouldHaveReceived('warning')->withArgs(
            fn (string $message, array $context = []): bool => ! str_contains($message, 'test-rank-token-do-not-log-0123456789')
                && ! str_contains((string) json_encode($context), 'test-rank-token-do-not-log-0123456789')
        );
    }
}
