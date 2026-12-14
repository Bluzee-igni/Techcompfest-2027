<?php

namespace Tests\Feature;

use App\Models\AiInferredPreference;
use App\Models\AiUserProfile;
use App\Models\User;
use App\Services\Python\SnapshotReconciliationService;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Stage 5.6: parallel reconciliation against a real MySQL 8.4 test database.
 * No RefreshDatabase transaction (child processes must see committed rows);
 * each test migrates fresh instead. Skipped unless the default connection
 * is mysql (isolated testing database supplied by the caller).
 */
class SnapshotReconciliationMySqlConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Snapshot MySQL concurrency suite requires DB_CONNECTION=mysql (isolated test database).');
        }
        if (! function_exists('proc_open')) {
            $this->markTestSkipped('proc_open unavailable for concurrency harness.');
        }

        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    private function request(string $batchId, int $baseRevision): array
    {
        return [
            'contract_version' => 'inference-1',
            'request_id' => 'req-'.$batchId,
            'batch_id' => $batchId,
            'base_revision' => $baseRevision,
            'evidence_cutoff' => '2026-12-12T12:00:00+00:00',
            'user_ref' => 'u_pseudonym_echo_only',
            'expected_taxonomy_version' => '1.0.0',
            'evaluation_scope' => 'full_profile',
            'evidence' => [[
                'attribute_type' => 'material',
                'attribute_value' => 'cotton',
                'weather_bucket' => 'hot',
                'activity_bucket' => 'any',
                'positive_count' => 8,
                'negative_count' => 1,
                'consecutive_negative_count' => 0,
                'last_evidence_at' => '2026-12-11T12:00:00+00:00',
            ]],
        ];
    }

    private function response(string $batchId, int $baseRevision): array
    {
        return [
            'contract_version' => 'inference-1',
            'request_id' => 'req-'.$batchId,
            'batch_id' => $batchId,
            'base_revision' => $baseRevision,
            'evaluation_scope' => 'full_profile',
            'evidence_cutoff' => '2026-12-12T12:00:00+00:00',
            'user_ref' => 'u_pseudonym_echo_only',
            'algorithm_version' => 'preference-inference-1',
            'taxonomy_version' => '1.0.0',
            'inferred' => [[
                'attribute_type' => 'material',
                'attribute_value' => 'cotton',
                'weather_bucket' => 'hot',
                'activity_bucket' => 'any',
                'direction' => 'positive',
                'confidence_tier' => 'strong',
                'positive_count' => 8,
                'negative_count' => 1,
                'consecutive_negative_count' => 0,
                'positive_ratio' => 8 / 9,
                'negative_ratio' => 1 / 9,
                'total_evidence' => 9,
            ]],
            'evaluations' => [[
                'attribute_type' => 'material',
                'attribute_value' => 'cotton',
                'weather_bucket' => 'hot',
                'activity_bucket' => 'any',
                'outcome' => 'emitted',
            ]],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function runPair(User $user, array $pairA, array $pairB): array
    {
        $dir = sys_get_temp_dir().'/skinfit-snap-conc-'.bin2hex(random_bytes(4));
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
    $service = app(App\Services\Python\SnapshotReconciliationService::class);
    $result = $service->apply($user, $payload['request'], $payload['response']);
    echo json_encode([
        'ok' => true,
        'applied' => $result['applied'],
        'deduplicated' => $result['deduplicated'],
        'revision' => (int) $result['profile']->revision,
    ]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => get_class($e).': '.$e->getMessage()]);
}
PHP);

        $processes = [];
        foreach ([$pairA, $pairB] as $pair) {
            $process = proc_open(
                ['php', $runner, base_path(), (string) $user->id],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
            );
            $this->assertIsResource($process);
            fwrite($pipes[0], json_encode(['request' => $pair[0], 'response' => $pair[1]], JSON_THROW_ON_ERROR));
            fclose($pipes[0]);
            $processes[] = [$process, $pipes[1], $pipes[2]];
        }

        $results = [];
        foreach ($processes as [$process, $stdout, $stderr]) {
            $out = stream_get_contents($stdout);
            fclose($stdout);
            fclose($stderr);
            proc_close($process);
            $results[] = json_decode((string) $out, true);
        }

        foreach (glob($dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);

        return $results;
    }

    public function test_concurrent_same_base_revision_only_one_applies(): void
    {
        $user = User::factory()->create();
        app(SnapshotReconciliationService::class)->apply(
            $user,
            $this->request('batch-seed', 0),
            $this->response('batch-seed', 0),
        );

        $results = $this->runPair(
            $user,
            [$this->request('batch-a', 1), $this->response('batch-a', 1)],
            [$this->request('batch-b', 1), $this->response('batch-b', 1)],
        );

        $applied = collect($results)->where('ok', true)->where('applied', true);
        $stale = collect($results)->filter(fn ($r): bool => str_contains((string) ($r['error'] ?? ''), 'StaleProfileRevisionException'));
        $this->assertCount(1, $applied, json_encode($results));
        $this->assertCount(1, $stale, json_encode($results));
        $profile = AiUserProfile::where('user_id', $user->id)->first();
        $this->assertSame(2, (int) $profile->revision);
        $this->assertSame(2, $profile->revisions()->count());
        $this->assertSame(1, AiInferredPreference::count());
    }

    public function test_concurrent_first_create_only_one_profile_wins(): void
    {
        $user = User::factory()->create();

        $results = $this->runPair(
            $user,
            [$this->request('batch-a', 0), $this->response('batch-a', 0)],
            [$this->request('batch-b', 0), $this->response('batch-b', 0)],
        );

        $applied = collect($results)->where('ok', true)->where('applied', true);
        $rejected = collect($results)->filter(fn ($r): bool => ($r['ok'] ?? true) === false);
        $this->assertCount(1, $applied, json_encode($results));
        $this->assertCount(1, $rejected, json_encode($results));
        $this->assertSame(1, AiUserProfile::where('user_id', $user->id)->count());
        $this->assertSame(1, AiInferredPreference::count());
    }

    public function test_concurrent_same_batch_id_deduplicates(): void
    {
        $user = User::factory()->create();

        $results = $this->runPair(
            $user,
            [$this->request('batch-same', 0), $this->response('batch-same', 0)],
            [$this->request('batch-same', 0), $this->response('batch-same', 0)],
        );

        $this->assertTrue(collect($results)->every(fn ($r): bool => ($r['ok'] ?? false) === true), json_encode($results));
        $flags = collect($results)->pluck('deduplicated')->sort()->values()->all();
        $this->assertSame([false, true], $flags);
        $this->assertSame(1, AiInferredPreference::count());
        $this->assertSame(1, AiUserProfile::where('user_id', $user->id)->first()->revisions()->count());
    }
}
