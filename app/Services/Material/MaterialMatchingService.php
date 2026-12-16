<?php

namespace App\Services\Material;

use App\Enums\MaterialMatchStatus;
use App\Models\ComfortProfile;
use App\Models\Garment;
use App\Models\Material;

class MaterialMatchingService
{
    /**
     * Evaluate a garment's material against user comfort preferences.
     *
     * @return array{
     *     status: 'compatible'|'partial'|'insufficient_data'|'avoid_recommended',
     *     is_compatible: bool,
     *     avoid_recommended: bool,
     *     avoid_reason: ?string,
     *     has_source_conflict: bool,
     *     source_conflict_note: ?string,
     *     source_meta: array{
     *         source_url: ?string,
     *         source_checked_at: ?string,
     *         has_source_conflict: bool,
     *         source_conflict_note: ?string
     *     },
     *     reasons: array<int, string>,
     *     missing_data: array<int, array<string, mixed>>,
     *     alignment_weight: int
     * }
     */
    public function evaluate(Garment $garment, ?ComfortProfile $profile): array
    {
        $material = $garment->material;

        if (! $material) {
            $missingData = [
                [
                    'garment_id' => $garment->id,
                    'garment_name' => $garment->name,
                    'missing_attributes' => ['material'],
                    'message' => "Data bahan belum tercatat untuk pakaian {$garment->name}.",
                ],
            ];

            return [
                'status' => MaterialMatchStatus::InsufficientData->value,
                'is_compatible' => true,
                'avoid_recommended' => false,
                'avoid_reason' => null,
                'has_source_conflict' => false,
                'source_conflict_note' => null,
                'source_meta' => [
                    'source_url' => null,
                    'source_checked_at' => null,
                    'has_source_conflict' => false,
                    'source_conflict_note' => null,
                ],
                'reasons' => ["Data spesifikasi bahan untuk {$garment->name} belum cukup."],
                'missing_data' => $missingData,
                'alignment_weight' => 5,
            ];
        }

        $matEval = $this->evaluateMaterial($material, $profile, $garment);

        // Adjust reasons and missing data with garment context
        $missingData = array_map(function ($item) use ($garment) {
            $item['garment_id'] = $garment->id;
            $item['garment_name'] = $garment->name;

            return $item;
        }, $matEval['missing_data']);

        // Check fit preferences on garment
        $fitPrefs = $profile?->fit_preferences ?? [];
        $reasons = $matEval['reasons'];
        $weight = $matEval['alignment_weight'];

        if (in_array('loose', $fitPrefs, true)) {
            if ($garment->fit_type === 'loose') {
                $reasons[] = "Potongan longgar (loose fit) pada {$garment->name} memberi ruang sirkulasi udara yang lapang.";
                $weight += 3;
            } elseif ($garment->fit_type === 'fitted') {
                $weight -= 2;
            }
        }

        if (in_array('breathable_cut', $fitPrefs, true) && in_array($garment->fit_type, ['loose', 'regular'], true)) {
            $reasons[] = "Pola potongan {$garment->name} mendukung aliran udara alami di sekitar tubuh.";
            $weight += 2;
        }

        if (in_array('friction_sensitive', $profile?->trigger_preferences ?? [], true)) {
            if ($garment->fit_type === 'fitted' && in_array($material->texture, ['stiff', 'rough', 'textured'], true)) {
                $matEval['avoid_recommended'] = true;
                $matEval['avoid_reason'] = $matEval['avoid_reason'] ?? "Potongan pas badan (fitted) dengan bahan {$material->name} berpotensi meningkatkan gesekan pada kulit.";
                $weight -= 4;
            }
        }

        $finalStatus = $matEval['avoid_recommended'] ? MaterialMatchStatus::AvoidRecommended->value : $matEval['status'];

        return [
            'status' => $finalStatus,
            'is_compatible' => ! $matEval['avoid_recommended'],
            'avoid_recommended' => $matEval['avoid_recommended'],
            'avoid_reason' => $matEval['avoid_reason'],
            'has_source_conflict' => $matEval['has_source_conflict'],
            'source_conflict_note' => $matEval['source_conflict_note'],
            'source_meta' => $matEval['source_meta'],
            'reasons' => $reasons,
            'missing_data' => $missingData,
            'alignment_weight' => max($weight, 1),
        ];
    }

    /**
     * Evaluate a material model directly against comfort preferences.
     *
     * @return array{
     *     status: 'compatible'|'partial'|'insufficient_data'|'avoid_recommended',
     *     is_compatible: bool,
     *     avoid_recommended: bool,
     *     avoid_reason: ?string,
     *     has_source_conflict: bool,
     *     source_conflict_note: ?string,
     *     source_meta: array{
     *         source_url: ?string,
     *         source_checked_at: ?string,
     *         has_source_conflict: bool,
     *         source_conflict_note: ?string
     *     },
     *     reasons: array<int, string>,
     *     missing_data: array<int, array<string, mixed>>,
     *     alignment_weight: int
     * }
     */
    public function evaluateMaterial(Material $material, ?ComfortProfile $profile, ?Garment $garment = null): array
    {
        $reasons = [];
        $missingData = [];
        $weight = 10;
        $conflicts = 0;
        $avoidRecommended = false;
        $avoidReason = null;

        $hasSourceConflict = ! empty($material->source_conflict_note);
        $sourceConflictNote = $material->source_conflict_note ?? null;

        $sourceMeta = [
            'source_url' => $material->source_url,
            'source_checked_at' => $material->source_checked_at?->format('Y-m-d'),
            'has_source_conflict' => $hasSourceConflict,
            'source_conflict_note' => $sourceConflictNote,
        ];

        if ($hasSourceConflict) {
            $reasons[] = "Catatan konflik sumber: {$sourceConflictNote}";
        }

        // Anti-hallucination: detect missing attributes
        $missingAttributes = [];
        if ($material->composition === null) {
            $missingAttributes[] = 'komposisi serat';
        }
        if ($material->texture === null) {
            $missingAttributes[] = 'tekstur permukaan';
        }
        if ($material->weight_class === null) {
            $missingAttributes[] = 'kelas bobot kain';
        }
        if ($material->breathability_note === null) {
            $missingAttributes[] = 'sirkulasi udara (breathability)';
        }

        if (! empty($missingAttributes)) {
            $missingData[] = [
                'material_id' => $material->id,
                'material_name' => $material->name,
                'missing_attributes' => $missingAttributes,
                'message' => 'Data bahan belum cukup untuk atribut: '.implode(', ', $missingAttributes)." pada bahan {$material->name}.",
            ];
        }

        // Determine baseline data completeness scenario
        $missingCount = count($missingAttributes);
        $status = MaterialMatchStatus::Compatible->value;
        if ($missingCount >= 3 || ($material->composition === null && $missingCount >= 2)) {
            $status = MaterialMatchStatus::InsufficientData->value;
        } elseif ($missingCount > 0) {
            $status = MaterialMatchStatus::Partial->value;
        }

        $triggers = $profile?->trigger_preferences ?? [];

        $textureLabel = match ($material->texture) {
            'smooth' => 'halus',
            'soft' => 'lembut',
            'textured' => 'sedikit bertekstur',
            'rough' => 'kasar',
            'stiff' => 'kaku',
            default => $material->texture ?? 'standar',
        };

        // Rough texture comfort check
        if (in_array('rough_texture', $triggers, true)) {
            if (in_array($material->texture, ['rough', 'stiff'], true)) {
                $avoidRecommended = true;
                $avoidReason = "Bahan {$material->name} memiliki tekstur {$textureLabel} yang berpotensi kurang nyaman bagi preferensi tekstur ekstra lembut Anda.";
                $conflicts += 2;
                $weight -= 6;
            } elseif ($material->texture === 'textured') {
                $reasons[] = "Permukaan bahan {$material->name} {$textureLabel}, mungkin terasa berbeda bagi yang menyukai bahan sangat licin.";
                $conflicts++;
                $weight -= 2;
            } elseif (in_array($material->texture, ['smooth', 'soft'], true)) {
                $reasons[] = "Permukaan kain {$material->name} bertekstur {$textureLabel} dan ramah kontak kulit, selaras dengan preferensi kenyamanan Anda.";
                $weight += 4;
            }
        }

        // Stiff fabric comfort check
        if (in_array('stiff_fabric', $triggers, true)) {
            if ($material->texture === 'stiff') {
                $avoidRecommended = true;
                $avoidReason = $avoidReason ?? "Bahan {$material->name} memiliki karakter kaku yang kurang fleksibel mengikuti gerak tubuh.";
                $conflicts += 2;
                $weight -= 5;
            }
        }

        // Heavy fabric comfort check
        if (in_array('heavy_fabric', $triggers, true)) {
            if ($material->weight_class === 'heavy') {
                $avoidRecommended = true;
                $avoidReason = $avoidReason ?? "Bobot bahan {$material->name} tergolong berat, kurang dianjurkan bagi yang menyukai pakaian seringan mungkin.";
                $conflicts += 2;
                $weight -= 5;
            } elseif ($material->weight_class === 'light') {
                $reasons[] = "Bobot kain {$material->name} sangat ringan dan tidak membebani tubuh saat beraktivitas.";
                $weight += 3;
            }
        }

        // Heat sensitive comfort check
        if (in_array('heat_sensitive', $triggers, true)) {
            if ($material->breathability_note === 'high' && $material->weight_class === 'light') {
                $reasons[] = "Bahan {$material->name} berbobot ringan dengan sirkulasi udara baik, mendukung kenyamanan saat beraktivitas di lingkungan hangat.";
                $weight += 4;
            } elseif ($material->breathability_note === 'low' && $material->weight_class === 'heavy') {
                $avoidRecommended = true;
                $avoidReason = $avoidReason ?? "Bahan {$material->name} memiliki bobot berat dengan sirkulasi udara rendah yang berisiko memerangkap hawa panas.";
                $conflicts += 2;
                $weight -= 6;
            } elseif ($material->breathability_note === 'low' || $material->weight_class === 'heavy') {
                $reasons[] = "Karakter bahan {$material->name} yang relatif tebal/tertutup perlu dipertimbangkan jika Anda mudah merasa gerah.";
                $conflicts++;
                $weight -= 3;
            }
        }

        // Friction sensitive comfort check
        if (in_array('friction_sensitive', $triggers, true)) {
            if (in_array($material->texture, ['rough', 'stiff'], true)) {
                $avoidRecommended = true;
                $avoidReason = $avoidReason ?? "Permukaan {$material->name} yang {$textureLabel} berpotensi menimbulkan gesekan pada kulit.";
                $conflicts += 2;
                $weight -= 5;
            } elseif ($material->texture === 'textured') {
                $reasons[] = "Tekstur permukaan {$material->name} perlu diperhatikan bila kulit mudah terganggu oleh gesekan.";
                $conflicts++;
                $weight -= 2;
            } elseif (in_array($material->texture, ['smooth', 'soft'], true)) {
                $reasons[] = "Kain {$material->name} minim gesekan langsung saat bergerak, menunjang kenyamanan mobilitas harian.";
                $weight += 3;
            }
        }

        // Explicit avoided_materials check from ComfortProfile
        $avoidedMaterials = array_values(array_filter(array_map(
            static fn ($v) => strtolower(trim((string) $v)),
            is_array($profile?->avoided_materials) ? $profile->avoided_materials : []
        )));
        $haystack = strtolower($material->name.' '.($material->composition ?? ''));
        $fiberAliases = [
            'polyester' => ['polyester', 'poliester', 'poly', 'tc', 'scuba', 'wolfis', 'moscrepe', 'ceruty', 'sifon', 'chiffon'],
            'wool' => ['wool', 'wol', 'cashmere', 'kasmir', 'mohair'],
            'nylon' => ['nylon', 'nilon', 'polyamide'],
            'acrylic' => ['acrylic', 'akrilik'],
            'spandex' => ['spandex', 'spandeks', 'elastane', 'lycra'],
            'denim' => ['denim', 'jeans'],
            'linen' => ['linen', 'rami', 'flax'],
            'cotton' => ['cotton', 'katun', 'kapas'],
            'rayon' => ['rayon', 'viscose', 'viskosa'],
            'tencel' => ['tencel', 'lyocell', 'modal'],
            'bamboo' => ['bamboo', 'bambu'],
            'silk' => ['silk', 'sutra', 'satin'],
        ];

        foreach ($avoidedMaterials as $avoided) {
            $terms = $fiberAliases[$avoided] ?? [$avoided];
            foreach ($terms as $term) {
                if ($term !== '' && str_contains($haystack, $term)) {
                    $avoidRecommended = true;
                    $avoidReason = $avoidReason ?? "Bahan {$material->name} mengandung serat {$avoided} yang kamu tandai untuk dihindari di Profil Kenyamanan.";
                    $conflicts += 3;
                    $weight -= 8;
                    break 2;
                }
            }
        }

        // Explicit preferred_materials check from ComfortProfile
        $preferredMaterials = array_values(array_filter(array_map(
            static fn ($v) => strtolower(trim((string) $v)),
            is_array($profile?->preferred_materials) ? $profile->preferred_materials : []
        )));
        foreach ($preferredMaterials as $preferred) {
            $terms = $fiberAliases[$preferred] ?? [$preferred];
            foreach ($terms as $term) {
                if ($term !== '' && str_contains($haystack, $term)) {
                    $reasons[] = "Selaras dengan bahan favorit yang kamu pilih ({$preferred}) di Profil Kenyamanan.";
                    $weight += 4;
                    break 2;
                }
            }
        }

        if (empty($reasons)) {
            $reasons[] = "Karakter bahan {$material->name} siap digunakan untuk preferensi berpakaian sehari-hari.";
        }

        if ($avoidRecommended) {
            $status = MaterialMatchStatus::AvoidRecommended->value;
        } elseif ($conflicts > 0 && $status === MaterialMatchStatus::Compatible->value) {
            $status = MaterialMatchStatus::Partial->value;
        }

        return [
            'status' => $status,
            'is_compatible' => ! $avoidRecommended,
            'avoid_recommended' => $avoidRecommended,
            'avoid_reason' => $avoidReason,
            'has_source_conflict' => $hasSourceConflict,
            'source_conflict_note' => $sourceConflictNote,
            'source_meta' => $sourceMeta,
            'reasons' => $reasons,
            'missing_data' => $missingData,
            'alignment_weight' => max($weight, 1),
        ];
    }
}
