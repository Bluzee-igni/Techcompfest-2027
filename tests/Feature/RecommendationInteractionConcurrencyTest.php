<?php

namespace Tests\Feature;

use App\Models\RecommendationInteraction;
use App\Models\User;
use App\Models\UserAdaptiveWeight;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Concurrency harness for event_id idempotency on a shared SQLite file.
 * Deliberately does NOT use RefreshDatabase (which would bind assertions to
 * an in-memory connection children cannot see); this class owns its temp DB
 * lifecycle and cleans it up in tearDown.
 */
class RecommendationInteractionConcurrencyTest extends TestCase
{
    private ?string $concurrencyDir = null;

    protected function tearDown(): void
    {
        if ($this->concurrencyDir !== null) {
            config(['database.connections.sqlite.database' => ':memory:']);
            DB::purge('sqlite');
            DB::reconnect('sqlite');
            foreach (glob($this->concurrencyDir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->concurrencyDir);
            $this->concurrencyDir = null;
        }

        parent::tearDown();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'catalog_version' => 'v2',
            'interaction_type' => 'liked',
            'item_identifier' => 'synthetic-prod-a',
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

    public function test_concurrent_duplicate_event_applies_once(): void
    {
        $this->concurrencyDir = sys_get_temp_dir().'/skinfit-conc-'.bin2hex(random_bytes(4));
        if (! function_exists('proc_open')) {
            $this->markTestSkipped('proc_open unavailable for concurrency harness.');
        }

        $dir = sys_get_temp_dir().'/skinfit-conc-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $dbFile = $dir.'/test.sqlite';
        touch($dbFile);

        // Point this connection at the shared file DB and migrate it fresh.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $dbFile]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Artisan::call('migrate:fresh', ['--force' => true]);

        $user = User::factory()->create();
        $eventId = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';

        $runner = $dir.'/runner.php';
        file_put_contents($runner, <<<'PHP'
<?php
$repo = $argv[1];
require $repo.'/vendor/autoload.php';
$app = require $repo.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.connections.sqlite.database' => getenv('DB_DATABASE')]);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');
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

        $payloadJson = json_encode($this->payload(['event_id' => $eventId]), JSON_THROW_ON_ERROR);

        $processes = [];
        $childEnv = array_merge(getenv(), [
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $dbFile,
        ]);
        for ($i = 0; $i < 2; $i++) {
            $process = proc_open(
                ['php', $runner, base_path(), (string) $user->id],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
                $childEnv,
            );
            $this->assertIsResource($process);
            fwrite($pipes[0], $payloadJson);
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

        $this->assertCount(2, $results);
        $this->assertTrue(collect($results)->every(fn ($r): bool => ($r['ok'] ?? false) === true), json_encode($results));
        $flags = collect($results)->pluck('deduplicated')->sort()->values()->all();
        $this->assertSame([false, true], $flags);
        $this->assertSame(1, RecommendationInteraction::where('user_id', $user->id)->count());
        $this->assertSame(0.75, $this->cottonWeight($user));
    }

}
