<?php

namespace Tests\Feature;

use App\Models\Outfit;
use App\Models\RecommendationInteraction;
use App\Models\User;
use App\Models\UserAdaptiveWeight;
use App\Services\Recommendation\PreferenceAdaptationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Stage 4.2 MySQL concurrency verification for event_id idempotency.
 * Requires the default connection to be an isolated MySQL 8.4 test database
 * (see docs/AI/stage-4.2 report in skinfit-ai). Skipped on any other driver.
 */
class RecommendationInteractionMySqlConcurrencyTest extends TestCase
{
    // No RefreshDatabase: child processes must see committed rows, so each
    // test migrates the isolated MySQL test database fresh (DDL commits).

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('MySQL concurrency suite requires DB_CONNECTION=mysql (isolated test database).');
        }
        if (! function_exists('proc_open')) {
            $this->markTestSkipped('proc_open unavailable for concurrency harness.');
        }

        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    private function payload(string $eventId, array $overrides = []): array
    {
        return array_merge([
            'catalog_version' => 'v2',
            'interaction_type' => 'liked',
            'item_identifier' => 'synthetic-prod-a',
            'event_id' => $eventId,
            'attribute_snapshot' => ['canonical_materials' => ['cotton']],
        ], $overrides);
    }

    private function cottonWeight(User $user): float
    {
        return (float) (UserAdaptiveWeight::where('user_id', $user->id)
            ->where('attribute_type', 'material')
            ->where('attribute_value', 'cotton')
            ->value('weight') ?? 0.0);
    }

    /**
     * Run the same recordInteraction payload in two OS processes at once.
     *
     * @return list<array<string, mixed>>
     */
    private function runConcurrently(User $user, array $payloadA, array $payloadB): array
    {
        $dir = sys_get_temp_dir().'/skinfit-mysql-conc-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $runner = $dir.'/runner.php';
        file_put_contents($runner, <<<'PHP'
<?php
$repo = $argv[1];
require $repo.'/vendor/autoload.php';
$app = require $repo.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$user = App\Models\User::findOrFail((int) $argv[2]);
$payload = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
try {
    $service = app(App\Services\Recommendation\PreferenceAdaptationService::class);
    $result = $service->recordInteraction($user, $payload);
    echo json_encode(['ok' => true, 'deduplicated' => $result['deduplicated']]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => get_class($e).': '.$e->getMessage()]);
}
PHP);

        $processes = [];
        foreach ([$payloadA, $payloadB] as $payload) {
            $process = proc_open(
                ['php', $runner, base_path(), (string) $user->id],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
            );
            $this->assertIsResource($process);
            fwrite($pipes[0], json_encode($payload, JSON_THROW_ON_ERROR));
            fclose($pipes[0]);
            $processes[] = [$process, $pipes[1], $pipes[2]];
        }

        $results = [];
        foreach ($processes as [$process, $stdout, $stderr]) {
            $out = stream_get_contents($stdout);
            $err = stream_get_contents($stderr);
            fclose($stdout);
            fclose($stderr);
            proc_close($process);
            $decoded = json_decode((string) $out, true);
            $results[] = is_array($decoded) ? $decoded : ['ok' => false, 'error' => 'STDOUT:'.(string) $out.' STDERR:'.(string) $err];
        }

        foreach (glob($dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);

        return $results;
    }

    public function test_concurrent_same_event_applies_once_on_mysql(): void
    {
        $user = User::factory()->create();
        $payload = $this->payload('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee');

        $results = $this->runConcurrently($user, $payload, $payload);

        $this->assertTrue(collect($results)->every(fn ($r): bool => ($r['ok'] ?? false) === true), json_encode($results));
        $flags = collect($results)->pluck('deduplicated')->sort()->values()->all();
        $this->assertSame([false, true], $flags);
        $this->assertSame(1, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(0.75, $this->cottonWeight($user));
    }

    public function test_concurrent_distinct_events_same_material_no_lost_update(): void
    {
        $user = User::factory()->create();

        $results = $this->runConcurrently(
            $user,
            $this->payload('11111111-2222-4333-8444-555555555555'),
            $this->payload('66666666-7777-4888-8999-000000000000'),
        );

        $this->assertTrue(collect($results)->every(fn ($r): bool => ($r['ok'] ?? false) === true), json_encode($results));
        $this->assertSame([false, false], collect($results)->pluck('deduplicated')->all());
        $this->assertSame(2, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(1, UserAdaptiveWeight::where('user_id', $user->id)
            ->where('attribute_type', 'material')
            ->where('attribute_value', 'cotton')
            ->count());
        $this->assertSame(1.5, $this->cottonWeight($user));
    }
    public function test_concurrent_same_event_different_catalog_conflicts(): void
    {
        $user = User::factory()->create();
        $eventId = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';

        $results = $this->runConcurrently(
            $user,
            $this->payload($eventId, ['catalog_version' => 'v2']),
            $this->payload($eventId, ['catalog_version' => 'v0']),
        );

        $oks = collect($results)->where('ok', true);
        $conflicts = collect($results)->filter(
            fn ($r): bool => str_contains((string) ($r['error'] ?? ''), 'InteractionEventConflictException'),
        );
        $this->assertCount(1, $oks, json_encode($results));
        $this->assertCount(1, $conflicts, json_encode($results));
        $this->assertSame(1, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(0.75, $this->cottonWeight($user));
    }

    public function test_concurrent_same_event_different_outfit_conflicts(): void
    {
        $user = User::factory()->create();
        $outfitA = Outfit::create(['user_id' => $user->id, 'catalog_version' => 'v2', 'activity' => 'casual_outdoor', 'selected_garment_ids' => [], 'selected_v2_product_ids' => [], 'recommendation_reasons' => [], 'missing_data' => []]);
        $outfitB = Outfit::create(['user_id' => $user->id, 'catalog_version' => 'v2', 'activity' => 'casual_outdoor', 'selected_garment_ids' => [], 'selected_v2_product_ids' => [], 'recommendation_reasons' => [], 'missing_data' => []]);
        $eventId = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';

        $results = $this->runConcurrently(
            $user,
            $this->payload($eventId, ['outfit_id' => $outfitA->id]),
            $this->payload($eventId, ['outfit_id' => $outfitB->id]),
        );

        $oks = collect($results)->where('ok', true);
        $conflicts = collect($results)->filter(
            fn ($r): bool => str_contains((string) ($r['error'] ?? ''), 'InteractionEventConflictException'),
        );
        $this->assertCount(1, $oks, json_encode($results));
        $this->assertCount(1, $conflicts, json_encode($results));
        $this->assertSame(1, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(0.75, $this->cottonWeight($user));
    }

    public function test_failed_weight_insert_rolls_back_interaction(): void
    {
        $user = User::factory()->create();

        try {
            app(PreferenceAdaptationService::class)->recordInteraction($user, [
                'catalog_version' => 'v2',
                'interaction_type' => 'liked',
                'item_identifier' => 'synthetic-prod-a',
                'event_id' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                // 200 chars exceeds attribute_value varchar(128) on MySQL strict mode.
                'attribute_snapshot' => ['canonical_materials' => [str_repeat('x', 200)]],
            ]);
            $this->fail('Expected QueryException from oversized attribute_value.');
        } catch (QueryException) {
            // Expected: bounded retries exhausted, transaction rolled back.
        }

        $this->assertSame(0, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(0, UserAdaptiveWeight::where('user_id', $user->id)->count());
    }
    public function test_lock_wait_transient_retries_until_released(): void
    {
        $user = User::factory()->create();
        $this->payload('11111111-2222-4333-8444-555555555555');
        app(PreferenceAdaptationService::class)->recordInteraction($user, $this->payload('11111111-2222-4333-8444-555555555555'));
        $this->assertSame(0.75, $this->cottonWeight($user));

        $dir = sys_get_temp_dir().'/skinfit-mysql-lock-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $flagFile = $dir.'/locked.flag';
        $locker = $dir.'/locker.php';
        file_put_contents($locker, <<<'PHP'
<?php
$pdo = new PDO(
    'mysql:host='.getenv('DB_HOST').';port='.getenv('DB_PORT').';dbname='.getenv('DB_DATABASE'),
    getenv('DB_USERNAME'),
    getenv('DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);
$pdo->beginTransaction();
$stmt = $pdo->prepare('SELECT id FROM user_adaptive_weights WHERE user_id = ? AND attribute_type = ? AND attribute_value = ? FOR UPDATE');
$stmt->execute([$argv[2], 'material', 'cotton']);
$stmt->fetch();
file_put_contents($argv[3], json_encode(['locked_at' => microtime(true)]));
usleep(3_000_000);
$pdo->commit();
file_put_contents($argv[3].'.release', json_encode(['released_at' => microtime(true)]));
echo 'released';
PHP);

        $lockerProcess = proc_open(
            ['php', $locker, base_path(), (string) $user->id, $flagFile],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $lockerPipes,
            base_path(),
        );
        $this->assertIsResource($lockerProcess);
        fclose($lockerPipes[0]);
        $waited = 0;
        while (! file_exists($flagFile) && $waited < 50) {
            usleep(100_000);
            $waited++;
        }
        $this->assertFileExists($flagFile);

        $runner = $dir.'/runner.php';
        file_put_contents($runner, <<<'PHP'
<?php
$repo = $argv[1];
require $repo.'/vendor/autoload.php';
$app = require $repo.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
$user = App\Models\User::findOrFail((int) $argv[2]);
$payload = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
try {
    $service = app(App\Services\Recommendation\PreferenceAdaptationService::class);
    $result = $service->recordInteraction($user, $payload);
    echo json_encode(['ok' => true, 'deduplicated' => $result['deduplicated']]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => get_class($e).': '.$e->getMessage()]);
}
PHP);

        $logFile = storage_path('logs/laravel.log');
        $logOffset = file_exists($logFile) ? (int) filesize($logFile) : 0;
        $runnerStartedAt = microtime(true);
        $process = proc_open(
            ['php', $runner, base_path(), (string) $user->id],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            base_path(),
        );
        $this->assertIsResource($process);
        fwrite($pipes[0], json_encode($this->payload('66666666-7777-4888-8999-000000000000'), JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $lockerOut = stream_get_contents($lockerPipes[1]);
        fclose($lockerPipes[1]);
        fclose($lockerPipes[2]);
        proc_close($lockerProcess);

        $lockedAt = json_decode((string) file_get_contents($flagFile), true)['locked_at'] ?? null;
        $releasedAt = json_decode((string) file_get_contents($flagFile.'.release'), true)['released_at'] ?? null;
        $newLog = file_exists($logFile) ? (string) substr((string) file_get_contents($logFile), $logOffset) : '';

        foreach (glob($dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);

        $runnerFinishedAt = microtime(true);
        preg_match_all('/skinfit\.transient_retry.*?"vendor_code":(\d+)/s', $newLog, $codeMatches);
        preg_match_all('/skinfit\.transient_retry.*?"attempt":(\d+)/s', $newLog, $attemptMatches);
        $retryVendorCodes = array_map('intval', $codeMatches[1]);
        $retryAttempts = array_map('intval', $attemptMatches[1]);

        $result = json_decode((string) $out, true);
        $this->assertTrue(($result['ok'] ?? false) === true, (string) $out.' locker: '.(string) $lockerOut);
        // Evidence: lock-wait failures really happened and were retried.
        $this->assertNotEmpty($retryVendorCodes, 'expected at least one logged transient retry: '.$newLog);
        $this->assertTrue(collect($retryVendorCodes)->every(fn ($c): bool => in_array($c, [1205, 1213], true)), json_encode($retryVendorCodes));
        $this->assertTrue(max($retryAttempts) < 3, 'retry attempts logged: '.json_encode($retryAttempts));
        $this->assertIsFloat($lockedAt);
        $this->assertIsFloat($releasedAt);
        $this->assertGreaterThan($lockedAt + 1.0, $runnerFinishedAt, 'runner duration must exceed the 1s lock-wait timeout, proving retry after transient failure');
        $this->assertGreaterThanOrEqual($releasedAt - 0.05, $runnerFinishedAt, 'runner cannot succeed before the lock is released');
        $this->assertFalse($result['deduplicated']);
        $this->assertSame(2, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(1.5, $this->cottonWeight($user));
    }

    public function test_foreign_key_violation_fails_without_partial_write(): void
    {
        $user = User::factory()->create();

        try {
            app(PreferenceAdaptationService::class)->recordInteraction($user, $this->payload(
                'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                ['outfit_id' => 999999],
            ));
            $this->fail('Expected QueryException for outfit FK violation.');
        } catch (QueryException) {
            // Expected: non-transient integrity error, thrown without retry success.
        }

        $this->assertSame(0, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(0, UserAdaptiveWeight::where('user_id', $user->id)->count());
    }
}
