<?php

namespace App\Services\Python;

use App\Models\RecommendationInteraction;
use App\Models\V2Product;
use RuntimeException;

/**
 * Privacy-safe evidence export builder (Stage 5.8 preparation).
 *
 * Exportable rows must pass ALL gates (fail-closed; anything unproven is out):
 * 1. catalog_version = v2 and item exists in v2_products;
 * 2. not pilot-context ( pilot_respondent_id / scenario_id markers ) and
 *    not an evaluation/facilitator/demo account (same predicates as the
 *    dataset extractor, from source evidence);
 * 3. user positively allowlisted via skinfit_python.export_allowlist_user_ids
 *    (there is no account-type column to prove production origin otherwise);
 * 4. a >=32-char HMAC secret is configured (same secret as dataset
 *    pseudonymization; never exported itself).
 *
 * Output timestamps are rounded DOWN to the hour after selection (source
 * timestamps are never rewritten). No rating, outfit, context payload,
 * provenance, email, or raw ids leave Laravel.
 */
class InteractionEvidenceExporter
{
    public const SCHEMA_VERSION = 'evidence-export-1';

    private const MIN_SECRET_LENGTH = 32;

    public function __construct(private readonly ?string $hmacSecret = null) {}

    public static function fromConfig(): self
    {
        $secret = config('skinfit_python.dataset_hmac_secret');

        return new self(is_string($secret) && $secret !== '' ? $secret : null);
    }

    /**
     * Aggregate counts only — safe anytime, contains no identifiers.
     *
     * @return array<string, mixed>
     */
    public function summarize(): array
    {
        $catalogIds = $this->catalogItemIds();
        $summary = [
            'total_v2_rows' => 0,
            'excluded_pilot_or_staff' => 0,
            'excluded_not_allowlisted' => 0,
            'excluded_unknown_item' => 0,
            'included' => 0,
            'export_ready' => false,
            'blocked_reason' => null,
        ];

        if ($this->allowlist() === []) {
            $summary['blocked_reason'] = 'no_allowlisted_users_configured';
        }

        RecommendationInteraction::query()
            ->with('user:id,email')
            ->where('catalog_version', 'v2')
            ->chunkById(500, function ($rows) use (&$summary, $catalogIds): void {
                foreach ($rows as $row) {
                    $summary['total_v2_rows']++;
                    if ($this->isNonProductAccount($row)) {
                        $summary['excluded_pilot_or_staff']++;

                        continue;
                    }
                    if (! in_array((int) $row->user_id, $this->allowlist(), true)) {
                        $summary['excluded_not_allowlisted']++;

                        continue;
                    }
                    if (! isset($catalogIds[(string) $row->item_identifier])) {
                        $summary['excluded_unknown_item']++;

                        continue;
                    }
                    $summary['included']++;
                }
            });

        $summary['export_ready'] = $summary['blocked_reason'] === null
            && $this->hmacSecret !== null
            && mb_strlen($this->hmacSecret) >= self::MIN_SECRET_LENGTH;

        return $summary;
    }

    /**
     * Pseudonymized evidence records ready for Python consumption.
     *
     * @return array{metadata: array<string, mixed>, records: list<array<string, mixed>>}
     */
    public function export(): array
    {
        $secret = $this->requireSecret();
        $catalogIds = $this->catalogItemIds();
        $allowlist = $this->allowlist();
        $records = [];

        if ($allowlist !== []) {
            RecommendationInteraction::query()
                ->with('user:id,email')
                ->where('catalog_version', 'v2')
                ->whereIn('user_id', $allowlist)
                ->orderBy('id')
                ->chunkById(500, function ($rows) use (&$records, $catalogIds, $secret): void {
                    foreach ($rows as $row) {
                        if ($this->isNonProductAccount($row)) {
                            continue;
                        }
                        if (! isset($catalogIds[(string) $row->item_identifier])) {
                            continue;
                        }
                        $records[] = $this->toRecord($row, $secret);
                    }
                });
        }

        return [
            'metadata' => [
                'schema_version' => self::SCHEMA_VERSION,
                'synthetic' => false,
                'provenance' => 'production-verified',
                'generated_at' => now()->toIso8601String(),
                'count' => count($records),
                'pseudonymization' => 'hmac-sha256-truncated-32',
                'timestamp_precision' => 'hour-floored-after-selection',
            ],
            'records' => $records,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function toRecord(RecommendationInteraction $row, string $secret): array
    {
        $context = is_array($row->context_snapshot) ? $row->context_snapshot : [];

        $userPseudonym = 'u_'.substr(hash_hmac('sha256', 'user:'.$row->user_id, $secret), 0, 32);

        return [
            'user_id' => $userPseudonym,
            'item_id' => (string) $row->item_identifier,
            'interaction_type' => (string) $row->interaction_type,
            'timestamp' => $row->created_at->copy()->startOfHour()->toIso8601String(),
            'event_id' => $row->event_id !== null && $row->event_id !== ''
                ? 'e_'.substr(hash_hmac('sha256', 'event:'.$userPseudonym.':'.$row->event_id, $secret), 0, 32)
                : null,
            'context' => [
                'weather_bucket' => $this->weatherBucket($context),
                'activity_bucket' => $this->clean($context['activity_type'] ?? null) ?? 'any',
            ],
        ];
    }

    private function isNonProductAccount(RecommendationInteraction $row): bool
    {
        $context = is_array($row->context_snapshot) ? $row->context_snapshot : [];
        if (array_key_exists('pilot_respondent_id', $context) || array_key_exists('scenario_id', $context)) {
            return true;
        }

        $email = strtolower(trim((string) ($row->user?->email ?? '')));
        if ($email === '') {
            return true; // unresolved provenance: fail closed
        }
        if (str_ends_with($email, '@evaluation.invalid') || str_ends_with($email, '.test')) {
            return true;
        }

        return in_array($email, $this->facilitatorEmails(), true);
    }

    /**
     * @return list<string>
     */
    private function facilitatorEmails(): array
    {
        $configured = config('recommendation.pilot_eval.facilitator_emails', ['pilot@eval.local']);
        if (! is_array($configured)) {
            return ['pilot@eval.local'];
        }
        $emails = [];
        foreach ($configured as $email) {
            $normalized = strtolower(trim((string) $email));
            if ($normalized !== '') {
                $emails[] = $normalized;
            }
        }

        return $emails === [] ? ['pilot@eval.local'] : $emails;
    }

    /**
     * @return list<int>
     */
    private function allowlist(): array
    {
        $configured = config('skinfit_python.export_allowlist_user_ids', []);
        if (! is_array($configured)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $configured)));
    }

    /**
     * @return array<string, true>
     */
    private function catalogItemIds(): array
    {
        $ids = [];
        foreach (V2Product::query()->pluck('product_id') as $productId) {
            $ids[(string) $productId] = true;
        }

        return $ids;
    }

    private function weatherBucket(array $context): string
    {
        foreach (['feels_like_c', 'temperature_c'] as $key) {
            $value = $context[$key] ?? null;
            if (is_numeric($value)) {
                $temp = (float) $value;

                return $temp >= 28.0 ? 'hot' : ($temp <= 12.0 ? 'cold' : 'mild');
            }
        }

        return match ((string) ($context['weather_tag'] ?? '')) {
            'hot_humid' => 'hot',
            'rainy', 'cool_windy' => 'cold',
            'mild' => 'mild',
            default => 'unknown',
        };
    }

    private function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $normalized = strtolower(trim($value));

        return $normalized === '' ? null : $normalized;
    }

    private function requireSecret(): string
    {
        if ($this->hmacSecret === null || mb_strlen($this->hmacSecret) < self::MIN_SECRET_LENGTH) {
            throw new RuntimeException(
                'SKINFIT_DATASET_HMAC_SECRET (>= 32 chars) is required for evidence export; refusing to export.'
            );
        }

        return $this->hmacSecret;
    }
}
