<?php

namespace App\Console\Commands;

use App\Services\Python\InteractionDatasetExtractor;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Interaction dataset extraction preparation (dry-run by default).
 *
 * Without --output (or with --dry-run) only aggregate counts are printed —
 * no identifiers leave Laravel. Actual export requires
 * SKINFIT_DATASET_HMAC_SECRET (>= 32 chars) configured; without it the
 * command fails closed and writes nothing. See
 * skinfit-ai/docs/AI/REAL_INTERACTION_EXTRACTION_PREPARATION.md.
 */
class ExportInteractionDatasetCommand extends Command
{
    protected $signature = 'skinfit:export-interactions {--output= : Write pseudonymized JSON export to this path} {--dry-run : Print aggregate summary only}';

    public function handle(): int
    {
        $extractor = InteractionDatasetExtractor::fromConfig();
        $output = $this->option('output');

        if ($this->option('dry-run') || $output === null || $output === '') {
            $this->line(json_encode($extractor->summarize(), JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        try {
            $records = $extractor->extract();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $document = [
            'metadata' => [
                'generated_at' => now()->toIso8601String(),
                'count' => count($records),
                'pseudonymization' => 'hmac-sha256-truncated-32',
                'contains_real_users' => true,
            ],
            'records' => $records,
        ];

        file_put_contents((string) $output, json_encode($document, JSON_PRETTY_PRINT)."\n");
        $this->info("Exported {count} pseudonymized records to {$output}.", ['count' => count($records)]);

        return self::SUCCESS;
    }
}
