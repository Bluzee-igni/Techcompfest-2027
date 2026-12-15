<?php

namespace App\Console\Commands;

use App\Services\Python\InteractionEvidenceExporter;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Privacy-safe evidence export preparation (Stage 5.8).
 *
 * Dry-run by default: prints aggregate counts only. A real export requires
 * BOTH --output and a configured HMAC secret; without a secret the command
 * fails closed and writes nothing. See skinfit-ai/docs/AI/stage-5-8/.
 */
class ExportEvidenceDatasetCommand extends Command
{
    protected $signature = 'skinfit:export-evidence {--output= : Write pseudonymized evidence JSON to this path} {--dry-run : Print aggregate summary only}';

    public function handle(): int
    {
        $exporter = InteractionEvidenceExporter::fromConfig();
        $output = $this->option('output');

        if ($this->option('dry-run') || $output === null || $output === '') {
            $this->line(json_encode($exporter->summarize(), JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        try {
            $document = $exporter->export();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        file_put_contents((string) $output, json_encode($document, JSON_PRETTY_PRINT)."\n");
        $this->info('Exported {count} pseudonymized evidence records.', ['count' => $document['metadata']['count']]);

        return self::SUCCESS;
    }
}
