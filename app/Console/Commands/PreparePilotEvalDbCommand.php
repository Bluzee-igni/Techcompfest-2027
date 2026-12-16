<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\WeatherSnapshot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PreparePilotEvalDbCommand extends Command
{
    protected $signature = 'pilot:prepare-db
        {--db= : Absolute path to isolated SQLite file (must be outside database/ and not the active DB)}
        {--confirm-path= : Explicit confirmation that MUST match --db verbatim}
        {--limit=500 : Maximum V2 products to import (0 = full catalog)}
        {--dataset= : Optional custom path to result_unified_data_v2.json}
        {--skip-catalog : Skip importing V2 catalog (for fast test setup)}
        {--email=pilot@eval.local : Facilitator email to seed}
        {--password= : Optional facilitator password (generated if omitted)}';

    protected $description = 'Prepare an isolated SQLite database for the Pilot Human User Evaluation harness without touching production/default databases.';

    public function handle(): int
    {
        $rawDb = (string) $this->option('db');
        $rawConfirm = (string) $this->option('confirm-path');

        if (trim($rawDb) === '' || trim($rawConfirm) === '') {
            $this->error('Both --db and --confirm-path are required to prevent accidental writes to production/default databases.');

            return self::FAILURE;
        }

        if ($rawDb !== $rawConfirm) {
            $this->error('Confirmation mismatch: --confirm-path must match --db verbatim.');

            return self::FAILURE;
        }

        if ($rawDb === ':memory:' || ! $this->isAbsolutePath($rawDb)) {
            $this->error('--db must be an absolute filesystem path (not :memory: or a relative path).');

            return self::FAILURE;
        }

        $targetPath = $this->normalizePath($rawDb);
        if ($targetPath === '') {
            $this->error('Invalid target SQLite path.');

            return self::FAILURE;
        }

        // Guard 1: Refuse anything inside Laravel's database/ directory
        $protectedDbDir = $this->normalizePath(database_path());
        if ($protectedDbDir === '' || $targetPath === $protectedDbDir || str_starts_with($targetPath, $protectedDbDir.'/')) {
            $this->error("Refusing to write inside protected database directory: {$protectedDbDir}");

            return self::FAILURE;
        }

        // Guard 2: Refuse targeting configured default sqlite DB or active default DB path
        $configuredSqlite = (string) config('database.connections.sqlite.database', '');
        $defaultConnection = (string) config('database.default', 'sqlite');
        $activeDb = (string) config("database.connections.{$defaultConnection}.database", '');
        foreach ([$configuredSqlite, $activeDb] as $protected) {
            if ($protected !== '' && $protected !== ':memory:' && $this->isAbsolutePath($protected)) {
                if ($this->normalizePath($protected) === $targetPath) {
                    $this->error("Refusing to target active/configured database path: {$targetPath}");

                    return self::FAILURE;
                }
            }
        }

        $parentDir = dirname($targetPath);
        if (! is_dir($parentDir) && ! @mkdir($parentDir, 0755, true)) {
            $this->error("Failed to create parent directory: {$parentDir}");

            return self::FAILURE;
        }

        if (! is_file($targetPath) && @touch($targetPath) === false) {
            $this->error("Failed to create SQLite file: {$targetPath}");

            return self::FAILURE;
        }

        $originalDefault = (string) config('database.default');
        $password = (string) ($this->option('password') ?: Str::random(16));
        $email = strtolower(trim((string) $this->option('email')));
        if ($email === '') {
            $email = 'pilot@eval.local';
        }

        config([
            'database.connections.pilot_eval_sqlite' => [
                'driver' => 'sqlite',
                'database' => $targetPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        try {
            DB::purge('pilot_eval_sqlite');
            config(['database.default' => 'pilot_eval_sqlite']);
            DB::setDefaultConnection('pilot_eval_sqlite');

            $this->info("Running migrations on isolated SQLite DB: {$targetPath}");
            $migrateExit = Artisan::call('migrate', [
                '--database' => 'pilot_eval_sqlite',
                '--force' => true,
            ]);
            if ($migrateExit !== self::SUCCESS) {
                $this->error('Migration failed: '.Artisan::output());

                return self::FAILURE;
            }

            $this->info('Seeding regions...');
            $seedExit = Artisan::call('db:seed', [
                '--database' => 'pilot_eval_sqlite',
                '--class' => 'Database\\Seeders\\RegionSeeder',
                '--force' => true,
            ]);
            if ($seedExit !== self::SUCCESS) {
                $this->error('RegionSeeder failed: '.Artisan::output());

                return self::FAILURE;
            }

            if (! $this->option('skip-catalog')) {
                $limit = max(0, (int) $this->option('limit'));
                $importParams = ['--limit' => $limit];
                $datasetOption = (string) ($this->option('dataset') ?? '');
                if ($datasetOption !== '') {
                    $importParams['--path'] = $datasetOption;
                }

                $this->info('Importing V2 catalog (limit='.$limit.')...');
                $importExit = Artisan::call('catalog:import-v2', $importParams);
                if ($importExit !== self::SUCCESS) {
                    $this->error('V2 catalog import failed: '.Artisan::output());

                    return self::FAILURE;
                }
                $this->line(trim(Artisan::output()));
            }

            // Seed deterministic fresh WeatherSnapshots for S1 (hot_humid), S2 (rainy), S3 (mild)
            $this->seedDeterministicWeatherSnapshots();

            // Seed facilitator account
            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => 'Pilot Evaluation Facilitator',
                    'password' => $password,
                ]
            );
            $user->forceFill(['email_verified_at' => now()])->save();

            $this->newLine();
            $this->info('Isolated Pilot Evaluation DB is ready.');
            $this->line("  SQLite path : {$targetPath}");
            $this->line("  Facilitator : {$email}");
            $this->line("  Password    : {$password}");
            $this->line('  Snapshots   : S1 (hot_humid), S2 (rainy), S3 (mild) — fresh deterministic cache (no live BMKG HTTP needed)');
            $this->newLine();
            $this->line('Launch isolated pilot server with:');
            $this->line("  DB_CONNECTION=sqlite DB_DATABASE={$targetPath} PILOT_EVAL_ENABLED=true PILOT_EVAL_STUDY_PHASE=pilot PILOT_EVAL_FACILITATOR_EMAILS={$email} php artisan serve --host=127.0.0.1 --port=8099");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error("Failed to prepare pilot DB: {$e->getMessage()}");

            return self::FAILURE;
        } finally {
            DB::purge('pilot_eval_sqlite');
            config(['database.default' => $originalDefault]);
            DB::setDefaultConnection($originalDefault);
        }
    }

    protected function seedDeterministicWeatherSnapshots(): void
    {
        $scenarios = config('recommendation.pilot_eval.scenarios', []);
        $now = now();

        $presets = [
            'S1' => [
                'region_code' => $scenarios['S1']['region_code'] ?? '33.74.10.1001',
                'temperature' => 33.5,
                'humidity' => 82,
                'weather_desc' => 'Cerah Berawan Panas',
                'wind_speed' => 8.0,
            ],
            'S2' => [
                'region_code' => $scenarios['S2']['region_code'] ?? '32.71.01.1001',
                'temperature' => 25.0,
                'humidity' => 88,
                'weather_desc' => 'Hujan Ringan',
                'wind_speed' => 15.0,
            ],
            'S3' => [
                'region_code' => $scenarios['S3']['region_code'] ?? '32.73.01.1001',
                'temperature' => 26.5,
                'humidity' => 65,
                'weather_desc' => 'Berawan',
                'wind_speed' => 10.0,
            ],
        ];

        foreach ($presets as $scenarioId => $data) {
            WeatherSnapshot::where('region_code', $data['region_code'])->delete();
            WeatherSnapshot::create([
                'region_code' => $data['region_code'],
                'temperature' => $data['temperature'],
                'humidity' => $data['humidity'],
                'weather_desc' => $data['weather_desc'],
                'wind_speed' => $data['wind_speed'],
                'analysis_date' => $now,
                'forecast_time' => $now,
                'fetched_at' => $now,
                'raw_payload' => [
                    'pilot_deterministic' => true,
                    'scenario_id' => $scenarioId,
                ],
            ]);
        }
    }

    protected function isAbsolutePath(string $path): bool
    {
        $normalized = str_replace('\\', '/', trim($path));

        return str_starts_with($normalized, '/')
            || preg_match('/^[A-Za-z]:\//', $normalized) === 1;
    }

    protected function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '' || ! $this->isAbsolutePath($path)) {
            return '';
        }

        $prefix = '';
        if (preg_match('/^([A-Za-z]:)(.*)$/', $path, $matches) === 1) {
            $prefix = strtolower($matches[1]);
            $path = $matches[2];
        }

        $parts = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $segment;
        }

        return $prefix.'/'.implode('/', $parts);
    }
}
