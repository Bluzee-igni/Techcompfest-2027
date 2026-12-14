<?php

namespace App\Services\Python;

use App\Models\RecommendationInteraction;
use App\Models\V2Product;
use RuntimeException;

/**
 * Real-interaction extraction preparation (Stage 4, dry-run by default).
 *
 * Boundary rules:
 * - Only catalog_version=v2 rows whose item exists in v2_products.
 * - Non-product accounts are excluded before pseudonymization by multiple
 *   independently provable predicates (pilot context markers, evaluation
 *   emails, facilitator config, .test demo domain); rows whose account status
 *   cannot be determined are excluded fail-closed as unresolved.
 * - Identity is pseudonymized with HMAC-SHA256 under a dedicated secret
 *   (config skinfit_python.dataset_hmac_secret); unsalted hashes are never
 *   used. Without a >=32-char secret, export refuses to run (fail-closed).
 * - Output contains no email/name/outfit_id/context/provenance: only
 *   pseudonymous user, item id, raw interaction_type, timezone-aware
 *   timestamp, and pseudonymous event id. `replaced` stays `replaced`
 *   (label unknown downstream); rating is never exported.
 */
class InteractionDatasetExtractor
{
    private const MIN_SECRET_LENGTH = 32;

    public function __construct(private readonly ?string $hmacSecret = null) {}

    public static function fromConfig(): self
    {
        $secret = config('skinfit_python.dataset_hmac_secret');

        return new self(is_string($secret) && $secret !== '' ? $secret : null);
    }

    /**
     * Aggregate counts only (no identifiers) — safe to run anytime.
     *
     * @return array<string, mixed>
     */
    public function summarize(): array
    {
        $catalogIds = $this->catalogItemIds();

        $total = 0;
        $excludedPilot = 0;
        $excludedStaff = 0;
        $excludedUnresolved = 0;
        $excludedUnknownItem = 0;
        $included = 0;
        $byType = [];

        RecommendationInteraction::query()
            ->with('user:id,email')
            ->where('catalog_version', 'v2')
            ->chunkById(500, function ($rows) use (&$total, &$excludedPilot, &$excludedStaff, &$excludedUnresolved, &$excludedUnknownItem, &$included, &$byType, $catalogIds): void {
                foreach ($rows as $row) {
                    $total++;
                    $reason = $this->exclusionReason($row);
                    if ($reason === 'pilot') {
                        $excludedPilot++;

                        continue;
                    }
                    if ($reason === 'staff') {
                        $excludedStaff++;

                        continue;
                    }
                    if ($reason === 'unresolved') {
                        $excludedUnresolved++;

                        continue;
                    }
                    if (! isset($catalogIds[(string) $row->item_identifier])) {
                        $excludedUnknownItem++;

                        continue;
                    }
                    $included++;
                    $byType[$row->interaction_type] = ($byType[$row->interaction_type] ?? 0) + 1;
                }
            });

        return [
            'total_v2_rows' => $total,
            'excluded_pilot' => $excludedPilot,
            'excluded_staff' => $excludedStaff,
            'excluded_unresolved' => $excludedUnresolved,
            'excluded_unknown_item' => $excludedUnknownItem,
            'included' => $included,
            'by_interaction_type' => $byType,
            'catalog_items' => count($catalogIds),
        ];
    }

    /**
     * Pseudonymized records in the Python experiments interaction schema.
     *
     * @return list<array{user_id: string, item_id: string, interaction_type: string, timestamp: string, event_id: ?string, rating: null}>
     */
    public function extract(): array
    {
        $secret = $this->requireSecret();
        $catalogIds = $this->catalogItemIds();
        $records = [];

        RecommendationInteraction::query()
            ->with('user:id,email')
            ->where('catalog_version', 'v2')
            ->orderBy('id')
            ->chunkById(500, function ($rows) use (&$records, $catalogIds, $secret): void {
                foreach ($rows as $row) {
                    if ($this->exclusionReason($row) !== null) {
                        continue;
                    }
                    if (! isset($catalogIds[(string) $row->item_identifier])) {
                        continue;
                    }
                    $records[] = [
                        'user_id' => $this->pseudonymize('user', (string) $row->user_id, $secret),
                        'item_id' => (string) $row->item_identifier,
                        'interaction_type' => (string) $row->interaction_type,
                        'timestamp' => $row->created_at?->toIso8601String(),
                        'event_id' => $row->event_id !== null
                            ? $this->pseudonymize('event', $this->pseudonymize('user', (string) $row->user_id, $secret).':'.(string) $row->event_id, $secret)
                            : null,
                        'rating' => null,
                    ];
                }
            });

        return $records;
    }

    private function requireSecret(): string
    {
        if ($this->hmacSecret === null || mb_strlen($this->hmacSecret) < self::MIN_SECRET_LENGTH) {
            throw new RuntimeException(
                'SKINFIT_DATASET_HMAC_SECRET is required (>= 32 chars) for extraction; refusing to export.'
            );
        }

        return $this->hmacSecret;
    }

    private function pseudonymize(string $scope, string $identifier, string $secret): string
    {
        $hex = hash_hmac('sha256', $scope.':'.$identifier, $secret);

        return ($scope === 'user' ? 'u_' : 'e_').substr($hex, 0, 32);
    }

    /**
     * Multi-predicate exclusion; every predicate is backed by source evidence:
     * - pilot context markers: only PilotEvaluationController writes them.
     * - evaluation accounts: pilot-eval-*@evaluation.invalid (controller).
     * - facilitator accounts: recommendation.pilot_eval.facilitator_emails
     *   config (default pilot@eval.local).
     * - demo/test accounts: reserved .test domain (seeded demo@skinaware.test).
     * - unresolved: user missing or email blank — cannot prove a product
     *   user, so the row is excluded fail-closed.
     *
     * @return 'pilot'|'staff'|'unresolved'|null
     */
    private function exclusionReason(RecommendationInteraction $row): ?string
    {
        $context = is_array($row->context_snapshot) ? $row->context_snapshot : [];
        if (array_key_exists('pilot_respondent_id', $context) || array_key_exists('scenario_id', $context)) {
            return 'pilot';
        }

        $email = strtolower(trim((string) ($row->user?->email ?? '')));
        if ($email === '') {
            return 'unresolved';
        }
        if (str_ends_with($email, '@evaluation.invalid')) {
            return 'pilot';
        }
        if (in_array($email, $this->facilitatorEmails(), true)) {
            return 'staff';
        }
        if (str_ends_with($email, '.test')) {
            return 'staff';
        }

        return null;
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
}
