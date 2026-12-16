<?php

namespace App\Services\Recommendation\V2;

use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;

class V2MaterialMatcher
{
    private const VALID_CONTACT_LIKELIHOODS = [
        'likely_direct',
        'possible_direct',
        'unlikely_direct',
        'unknown',
    ];

    /**
     * Build a traceable evidence entry preserving material modifiers without fabrication.
     *
     * @return array<string, mixed>
     */
    public static function buildEvidenceItem(
        V2Product $product,
        V2MaterialSection $section,
        V2MaterialComponent $comp,
        ?string $normalizedContact = null
    ): array {
        return [
            'product_id' => $product->product_id,
            'section_id' => $section->section_id,
            'section_role' => $section->section_role,
            'contact_likelihood' => $normalizedContact ?? self::normalizeContactLikelihood($section->contact_likelihood),
            'canonical_material' => $comp->canonical_material,
            'base_fiber' => $comp->base_fiber,
            'sourcing_modifier' => $comp->sourcing_modifier,
            'treatment_modifier' => $comp->treatment_modifier,
            'fiber_variant_modifier' => $comp->fiber_variant_modifier,
            'percentage' => $comp->percentage,
            'source_text' => $comp->source_text,
        ];
    }

    /**
     * Fail-closed normalization: null, empty, or invalid values resolve conservatively to 'unknown'.
     */
    public static function normalizeContactLikelihood(?string $rawContact): string
    {
        if (! is_string($rawContact)) {
            return 'unknown';
        }

        $normalized = strtolower(trim($rawContact));

        return in_array($normalized, self::VALID_CONTACT_LIKELIHOODS, true)
            ? $normalized
            : 'unknown';
    }

    /**
     * Evaluate V2 product material_sections[] against avoided/preferred materials and contact_likelihood.
     *
     * @param  array<int, string>  $preferredMaterials
     * @param  array<int, string>  $avoidedMaterials
     * @return array{
     *     hard_excluded: bool,
     *     exclude_reasons: array<int, string>,
     *     material_score: float,
     *     unknown_contact_penalty: float,
     *     unlikely_avoided_penalty: float,
     *     reasons: array<int, string>,
     *     warnings: array<int, string>,
     *     evidence: array<int, array<string, mixed>>
     * }
     */
    public function evaluate(
        V2Product $product,
        array $preferredMaterials = [],
        array $avoidedMaterials = [],
        bool $strictExcludeAllLayers = false
    ): array {
        $preferred = array_values(array_unique(array_map('strtolower', $preferredMaterials)));
        $avoided = array_values(array_unique(array_map('strtolower', $avoidedMaterials)));

        $contactWeights = config('recommendation.experimental_weights.contact_weights', [
            'likely_direct' => 1.0,
            'possible_direct' => 0.75,
            'unknown' => 0.50,
            'unlikely_direct' => 0.25,
        ]);
        $scale = (float) config('recommendation.experimental_weights.material_match_scale', 20.0);
        $unlikelyPenaltyVal = (float) config('recommendation.experimental_weights.unlikely_direct_avoided_penalty', -10.0);
        $unknownContactPenaltyVal = (float) config('recommendation.experimental_weights.unknown_contact_penalty', -2.0);

        $sections = $product->sections;
        $hardExcluded = false;
        $excludeReasons = [];
        $reasons = [];
        $warnings = [];
        $evidence = [];
        $sectionScores = [];
        $hasUnknownContact = false;
        $hasUnlikelyAvoided = false;

        foreach ($sections as $section) {
            $contact = self::normalizeContactLikelihood($section->contact_likelihood);
            $contactWeight = (float) ($contactWeights[$contact] ?? 0.50);

            if ($contact === 'unknown') {
                $hasUnknownContact = true;
                $warnings[] = "Status kontak kulit pada bagian {$section->section_name} ({$section->section_role}) tidak diketahui (unknown).";
            }

            $secPreferredScore = 0.0;

            foreach ($section->components as $comp) {
                if ($this->isUncertainComponent($comp)) {
                    $hardExcluded = true;
                    $excludeReasons[] = "Komponen material {$comp->canonical_material} berstatus uncertain pada {$section->section_id}.";

                    continue;
                }

                $matchKeys = $this->componentMatchKeys($comp);
                $pct = (float) ($comp->percentage ?? 0.0);
                $pctRatio = max(0.0, min(1.0, $pct / 100.0));

                $evidenceItem = self::buildEvidenceItem($product, $section, $comp, $contact);

                // Check explicit avoided materials (fail-closed: only validated 'unlikely_direct' may soft-warn)
                if (! empty($avoided) && ! empty(array_intersect($avoided, $matchKeys))) {
                    $evidence[] = $evidenceItem;
                    if (! $strictExcludeAllLayers && $contact === 'unlikely_direct') {
                        $hasUnlikelyAvoided = true;
                        $roleLabel = $this->humanizeSectionRole($section->section_role);
                        $pctLabel = $this->formatPercentage($pct);
                        $warnings[] = "Mengandung {$comp->canonical_material} ({$pctLabel}%) pada {$roleLabel} (lapisan luar yang tidak menyentuh kulit langsung).";
                    } else {
                        $hardExcluded = true;
                        $excludeReasons[] = "Mengandung {$comp->canonical_material} ({$pct}%) pada bagian {$section->section_role} (kontak: {$contact}) yang masuk daftar hindari.";
                    }
                }

                // Check explicit preferred materials
                if (! empty($preferred) && ! empty(array_intersect($preferred, $matchKeys))) {
                    $secPreferredScore += $pctRatio * $contactWeight * $scale;
                    $evidence[] = $evidenceItem;
                    $roleLabel = $this->humanizeSectionRole($section->section_role);
                    $contactLabel = $this->humanizeContactLikelihood($contact);
                    $pctLabel = $this->formatPercentage($pct);
                    $reasons[] = "Bagian {$section->section_name} ({$roleLabel}, {$contactLabel}) menggunakan {$pctLabel}% {$comp->canonical_material}.";
                }
            }

            $sectionScores[] = $secPreferredScore;
        }

        // Normalize across sections so multi-section garments do not get unfair additive inflation
        $materialScore = ! empty($sectionScores)
            ? round(array_sum($sectionScores) / count($sectionScores), 4)
            : 0.0;

        // Deduplicate evidence by section_id + canonical_material
        $uniqueEvidence = [];
        $seenEv = [];
        foreach ($evidence as $ev) {
            $k = $ev['section_id'].'|'.$ev['canonical_material'];
            if (! isset($seenEv[$k])) {
                $seenEv[$k] = true;
                $uniqueEvidence[] = $ev;
            }
        }

        return [
            'hard_excluded' => $hardExcluded,
            'exclude_reasons' => array_values(array_unique($excludeReasons)),
            'material_score' => $materialScore,
            'unknown_contact_penalty' => $hasUnknownContact ? $unknownContactPenaltyVal : 0.0,
            'unlikely_avoided_penalty' => $hasUnlikelyAvoided ? $unlikelyPenaltyVal : 0.0,
            'reasons' => array_values(array_unique($reasons)),
            'warnings' => array_values(array_unique($warnings)),
            'evidence' => $uniqueEvidence,
        ];
    }

    protected function isUncertainComponent(V2MaterialComponent $comp): bool
    {
        return $comp->taxonomy_status === 'uncertain_review'
            || in_array($comp->decomposition_status, ['uncertain', 'unsupported'], true)
            || $comp->material_class === 'uncertain';
    }

    /**
     * @return array<int, string>
     */
    protected function componentMatchKeys(V2MaterialComponent $comp): array
    {
        $keys = [];
        if (! empty($comp->base_fiber)) {
            $keys[] = strtolower((string) $comp->base_fiber);
        }
        if (! empty($comp->canonical_material)) {
            $keys[] = strtolower((string) $comp->canonical_material);
        }
        if (! empty($comp->material_class)) {
            $keys[] = strtolower((string) $comp->material_class);
        }

        return array_values(array_unique($keys));
    }

    protected function humanizeSectionRole(?string $role): string
    {
        return match (strtolower((string) $role)) {
            'primary_shell' => 'lapisan utama',
            'lining' => 'lapisan dalam',
            'trim_or_detail' => 'detail aksen',
            'insulation' => 'lapisan penghangat',
            'secondary_panel' => 'panel tambahan',
            default => 'bagian pakaian',
        };
    }

    protected function humanizeContactLikelihood(string $contact): string
    {
        return match (strtolower($contact)) {
            'likely_direct' => 'menyentuh kulit langsung',
            'possible_direct' => 'berpotensi menyentuh kulit',
            'unlikely_direct' => 'lapisan luar / tidak langsung',
            default => 'kontak kulit belum dipastikan',
        };
    }

    protected function formatPercentage(float $pct): string
    {
        return floor($pct) === $pct ? (string) (int) $pct : (string) round($pct, 1);
    }
}
