<?php

namespace Tests\Feature;

use App\Models\RecommendationInteraction;
use App\Models\User;
use App\Models\V2Product;
use App\Services\Python\InteractionDatasetExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Stage 4 extraction preparation: synthetic data only. No real user rows are
 * created or exported; the extractor must fail closed without a secret.
 */
class InteractionDatasetExtractorTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-only-hmac-secret-for-extractor-0123456789';

    private User $realUser;

    private User $pilotUser;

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

        $this->realUser = User::factory()->create();
        $this->pilotUser = User::factory()->create([
            'email' => 'pilot-eval-11111111-2222-4333-8444-555555555555@evaluation.invalid',
        ]);

        $this->interaction($this->realUser, 'liked', 'synthetic-prod-a');
        $this->interaction($this->realUser, 'replaced', 'synthetic-prod-a');
        $this->interaction($this->realUser, 'liked', 'synthetic-prod-b', context: [
            'pilot_respondent_id' => 'resp-1',
            'scenario_id' => 'S3',
        ]);
        $this->interaction($this->pilotUser, 'liked', 'synthetic-prod-a');
        $this->interaction($this->realUser, 'liked', 'ghost-prod-x');
        $this->interaction($this->realUser, 'liked', 'synthetic-prod-a', catalog: 'v0');
    }

    private function interaction(User $user, string $type, string $item, array $context = [], string $catalog = 'v2'): void
    {
        RecommendationInteraction::create([
            'user_id' => $user->id,
            'catalog_version' => $catalog,
            'interaction_type' => $type,
            'item_identifier' => $item,
            'event_id' => sprintf('00000000-0000-4000-8000-%012d', $user->id * 100 + crc32($item.$type.$catalog) % 100000),
            'context_snapshot' => $context === [] ? null : $context,
        ]);
    }

    public function test_summary_excludes_pilot_and_unknown_items(): void
    {
        $summary = (new InteractionDatasetExtractor)->summarize();

        $this->assertSame(5, $summary['total_v2_rows']); // v0 row not counted
        $this->assertSame(2, $summary['excluded_pilot']); // context marker + evaluation email
        $this->assertSame(1, $summary['excluded_unknown_item']);
        $this->assertSame(2, $summary['included']);
        $this->assertSame(['liked' => 1, 'replaced' => 1], $summary['by_interaction_type']);
    }

    public function test_extract_refuses_without_secret(): void
    {
        $this->expectException(RuntimeException::class);

        (new InteractionDatasetExtractor)->extract();
    }

    public function test_extract_pseudonymizes_consistently_without_pii(): void
    {
        $extractor = new InteractionDatasetExtractor(self::SECRET);
        $records = $extractor->extract();

        $this->assertCount(2, $records);
        $this->assertSame($records[0]['user_id'], $records[1]['user_id']); // same user, same pseudonym
        $this->assertStringStartsWith('u_', $records[0]['user_id']);
        $this->assertStringStartsWith('e_', (string) $records[0]['event_id']);
        $this->assertSame('replaced', $records[1]['interaction_type']); // preserved verbatim
        $this->assertNull($records[0]['rating']);
        $this->assertMatchesRegularExpression(
            '/T\d{2}:\d{2}:\d{2}([+-]\d{2}:\d{2}|Z)$/',
            $records[0]['timestamp'],
        );

        $encoded = json_encode($records, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('@evaluation.invalid', $encoded);
        $this->assertStringNotContainsString('pilot_respondent_id', $encoded);
        $this->assertStringNotContainsString('outfit_id', $encoded);
        $this->assertStringNotContainsString('"user_id":'.$this->realUser->id.',', $encoded);
        $this->assertStringNotContainsString('event-synthetic-prod-a', $encoded);
    }

    public function test_command_dry_run_needs_no_secret_and_writes_nothing(): void
    {
        $output = sys_get_temp_dir().'/skinfit-extract-should-not-exist.json';
        @unlink($output);

        $this->artisan('skinfit:export-interactions')->assertExitCode(0);
        $this->assertFileDoesNotExist($output);
    }

    public function test_command_export_without_secret_fails_closed(): void
    {
        $output = sys_get_temp_dir().'/skinfit-extract-refused-'.bin2hex(random_bytes(3)).'.json';

        $this->artisan('skinfit:export-interactions', ['--output' => $output])
            ->assertExitCode(1);
        $this->assertFileDoesNotExist($output);
    }
    public function test_facilitator_account_is_excluded_as_staff(): void
    {
        $facilitator = User::factory()->create(['email' => 'pilot@eval.local']);
        $this->interaction($facilitator, 'liked', 'synthetic-prod-b');

        $summary = (new InteractionDatasetExtractor(self::SECRET))->summarize();
        $this->assertSame(1, $summary['excluded_staff']);
        $this->assertSame(2, $summary['included']);

        $encoded = json_encode((new InteractionDatasetExtractor(self::SECRET))->extract(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('pilot@eval.local', $encoded);
        $this->assertStringNotContainsString($facilitator->email, $encoded);
    }

    public function test_scenario_only_context_is_excluded_as_pilot(): void
    {
        $this->interaction($this->realUser, 'selected', 'synthetic-prod-b', context: [
            'scenario_id' => 'S1',
        ]);

        $summary = (new InteractionDatasetExtractor(self::SECRET))->summarize();
        $this->assertSame(3, $summary['excluded_pilot']); // base pilot rows (2) + this one
        $this->assertSame(2, $summary['included']);
    }

    public function test_demo_test_domain_account_is_excluded_as_staff(): void
    {
        $demo = User::factory()->create(['email' => 'demo@skinaware.test']);
        $this->interaction($demo, 'liked', 'synthetic-prod-b');

        $summary = (new InteractionDatasetExtractor(self::SECRET))->summarize();
        $this->assertSame(1, $summary['excluded_staff']);
        $this->assertSame(2, $summary['included']);
    }

    public function test_blank_email_account_is_excluded_unresolved(): void
    {
        $ghost = User::factory()->create();
        DB::table('users')->where('id', $ghost->id)->update(['email' => '']);
        $this->interaction($ghost, 'liked', 'synthetic-prod-b');

        $summary = (new InteractionDatasetExtractor(self::SECRET))->summarize();
        $this->assertSame(1, $summary['excluded_unresolved']);
        $this->assertSame(2, $summary['included']);

        $records = (new InteractionDatasetExtractor(self::SECRET))->extract();
        $this->assertCount(2, $records);
    }
}
