<?php

namespace Tests\Feature;

use App\Models\RecommendationInteraction;
use App\Models\User;
use App\Models\V2Product;
use App\Services\Python\InteractionEvidenceExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use RuntimeException;
use Tests\TestCase;

/**
 * Stage 5.8 export preparation tests. Synthetic users/items only; no real
 * user data is created or exported by this suite.
 */
class InteractionEvidenceExporterTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-only-hmac-secret-for-evidence-export-0123';

    private User $productUser;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['synthetic-prod-a', 'synthetic-prod-b'] as $productId) {
            V2Product::create([
                'product_id' => $productId,
                'source_dataset' => 'asos',
                'source_url' => 'https://example.invalid/'.$productId,
                'product_name' => 'Synthetic '.$productId,
                'category' => 'top',
                'material_eligibility' => 'valid_unverified',
            ]);
        }

        $this->productUser = User::factory()->create(['email' => 'synthetic-user@example.org']);
        Config::set('skinfit_python.export_allowlist_user_ids', [$this->productUser->id]);
    }

    private function interact(User $user, string $type, string $item, array $context = [], string $catalog = 'v2'): void
    {
        RecommendationInteraction::create([
            'user_id' => $user->id,
            'catalog_version' => $catalog,
            'interaction_type' => $type,
            'item_identifier' => $item,
            'event_id' => '11111111-2222-4333-8444-'.str_pad((string) (crc32($item.$type.$user->id) % 100000000000), 12, '0', STR_PAD_LEFT),
            'context_snapshot' => $context === [] ? null : $context,
            'attribute_snapshot' => ['canonical_materials' => ['cotton']],
        ]);
    }

    public function test_summary_counts_exclusions_without_identifiers(): void
    {
        $this->interact($this->productUser, 'liked', 'synthetic-prod-a', ['temperature_c' => 35]);
        $this->interact($this->productUser, 'replaced', 'synthetic-prod-a');
        $pilot = User::factory()->create(['email' => 'pilot-eval-x@evaluation.invalid']);
        $this->interact($pilot, 'liked', 'synthetic-prod-a');
        $outsider = User::factory()->create();
        $this->interact($outsider, 'liked', 'synthetic-prod-a');
        $this->interact($this->productUser, 'liked', 'ghost-prod-x');

        $summary = (new InteractionEvidenceExporter(self::SECRET))->summarize();

        $this->assertSame(5, $summary['total_v2_rows']);
        $this->assertSame(1, $summary['excluded_pilot_or_staff']);
        $this->assertSame(1, $summary['excluded_not_allowlisted']);
        $this->assertSame(1, $summary['excluded_unknown_item']);
        $this->assertSame(2, $summary['included']);
        $this->assertTrue($summary['export_ready']);
        $this->assertStringNotContainsString('@', json_encode($summary, JSON_THROW_ON_ERROR));
    }

    public function test_export_is_pseudonymized_minimized_and_hour_rounded(): void
    {
        $this->interact($this->productUser, 'liked', 'synthetic-prod-a', ['temperature_c' => '35', 'free_text_note' => 'should-not-leak']);
        $this->interact($this->productUser, 'replaced', 'synthetic-prod-a');

        $document = (new InteractionEvidenceExporter(self::SECRET))->export();
        $encoded = json_encode($document, JSON_THROW_ON_ERROR);

        // No PII, no secret, no free text, no raw ids.
        $this->assertStringNotContainsString('@example.org', $encoded);
        $this->assertStringNotContainsString('should-not-leak', $encoded);
        $this->assertStringNotContainsString(self::SECRET, $encoded);
        $this->assertStringNotContainsString('"user_id":'.$this->productUser->id.',', $encoded);
        $this->assertStringNotContainsString('outfit_id', $encoded);

        $this->assertCount(2, $document['records']);
        [$first, $second] = $document['records'];
        $this->assertStringStartsWith('u_', $first['user_id']);
        $this->assertSame($first['user_id'], $second['user_id']); // consistent pseudonym
        $this->assertSame('replaced', $second['interaction_type']); // preserved, never negative-ified
        $this->assertSame('hot', $first['context']['weather_bucket']); // numeric-string temp accepted
        $this->assertArrayNotHasKey('rating', $first);
        // Hour-floored timestamps: minutes/seconds are zero.
        $this->assertMatchesRegularExpression('/T\d{2}:00:00([+-]\d{2}:\d{2}|Z)$/', $first['timestamp']);
        $this->assertSame('production-verified', $document['metadata']['provenance']);
    }

    public function test_export_without_allowlist_exports_nothing(): void
    {
        Config::set('skinfit_python.export_allowlist_user_ids', []);
        $this->interact($this->productUser, 'liked', 'synthetic-prod-a');

        $document = (new InteractionEvidenceExporter(self::SECRET))->export();

        $this->assertSame([], $document['records']);
        $this->assertSame(0, $document['metadata']['count']);
    }

    public function test_export_without_secret_fails_closed(): void
    {
        $this->interact($this->productUser, 'liked', 'synthetic-prod-a');

        $this->expectException(RuntimeException::class);
        (new InteractionEvidenceExporter)->export();
    }

    public function test_command_dry_run_and_refusal_without_secret(): void
    {
        $this->interact($this->productUser, 'liked', 'synthetic-prod-a');

        $this->artisan('skinfit:export-evidence')->assertExitCode(0);

        $output = sys_get_temp_dir().'/skinfit-evidence-refused-'.bin2hex(random_bytes(3)).'.json';
        $this->artisan('skinfit:export-evidence', ['--output' => $output])->assertExitCode(1);
        $this->assertFileDoesNotExist($output);
    }

    public function test_same_raw_event_id_pseudonymizes_differently_per_user(): void
    {
        $other = User::factory()->create(['email' => 'synthetic-other@example.org']);
        \Illuminate\Support\Facades\Config::set('skinfit_python.export_allowlist_user_ids', [$this->productUser->id, $other->id]);

        $eventId = '11111111-2222-4333-8444-555555555555';
        foreach ([$this->productUser, $other] as $user) {
            RecommendationInteraction::create([
                'user_id' => $user->id,
                'catalog_version' => 'v2',
                'interaction_type' => 'liked',
                'item_identifier' => 'synthetic-prod-a',
                'event_id' => $eventId,
                'attribute_snapshot' => ['canonical_materials' => ['cotton']],
            ]);
        }

        $records = (new InteractionEvidenceExporter(self::SECRET))->export()['records'];
        $eventPseudonyms = array_column($records, 'event_id');
        $this->assertCount(2, $eventPseudonyms);
        $this->assertNotSame($eventPseudonyms[0], $eventPseudonyms[1]);
        $this->assertStringNotContainsString($eventId, json_encode($records, JSON_THROW_ON_ERROR));
    }
}
