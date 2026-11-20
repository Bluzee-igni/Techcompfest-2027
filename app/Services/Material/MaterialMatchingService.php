<?php

namespace App\Services\Material;

use App\Models\ComfortProfile;
use App\Models\Garment;
use App\Models\Material;

class MaterialMatchingService
{
    /**
     * Evaluate garment material compatibility against user comfort preferences.
     *
     * @return array{
     *     is_compatible: bool,
     *     reasons: array<int, string>,
     *     missing_data: array<int, array<string, mixed>>,
     *     alignment_weight: int
     * }
     */
    public function evaluate(Garment $garment, ?ComfortProfile $profile): array
    {
        $material = $garment->material;
        $reasons = [];
        $missingData = [];
        $weight = 10; // Base baseline score for internal ranking only (not percentage)
        $conflicts = 0;

        if (! $material) {
            $missingData[] = [
                'garment_id' => $garment->id,
                'garment_name' => $garment->name,
                'missing_attributes' => ['material'],
                'message' => "Data bahan belum tercatat untuk pakaian {$garment->name}.",
            ];

            return [
                'is_compatible' => true,
                'reasons' => ["Data spesifikasi bahan untuk {$garment->name} belum cukup."],
                'missing_data' => $missingData,
                'alignment_weight' => 5,
            ];
        }

        // 1. Anti-hallucination: detect missing material attributes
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
                'garment_id' => $garment->id,
                'garment_name' => $garment->name,
                'material_name' => $material->name,
                'missing_attributes' => $missingAttributes,
                'message' => "Data bahan belum cukup untuk atribut: " . implode(', ', $missingAttributes) . " pada bahan {$material->name}.",
            ];
        }

        // 2. Evaluate comfort triggers
        $triggers = $profile?->trigger_preferences ?? [];

        if (in_array('heat_sensitive', $triggers, true)) {
            if ($material->breathability_note === 'high' && $material->weight_class === 'light') {
                $reasons[] = "Bahan {$material->name} berbobot ringan dengan sirkulasi udara baik, mendukung kenyamanan saat beraktivitas di lingkungan hangat.";
                $weight += 4;
            } elseif ($material->breathability_note === 'low' || $material->weight_class === 'heavy') {
                $reasons[] = "Karakter bahan {$material->name} yang relatif tebal/tertutup perlu diperhatikan jika Anda mudah merasa gerah.";
                $conflicts++;
                $weight -= 3;
            }
        }

        if (in_array('rough_texture', $triggers, true)) {
            if (in_array($material->texture, ['smooth', 'soft'], true)) {
                $reasons[] = "Permukaan kain {$material->name} bertekstur halus dan ramah kontak kulit, selaras dengan preferensi tekstur lembut Anda.";
                $weight += 4;
            } elseif (in_array($material->texture, ['rough', 'stiff', 'textured'], true)) {
                $reasons[] = "Tekstur {$material->name} memiliki jalinan berserat yang berpotensi terasa kurang nyaman bagi yang menyukai permukaan ekstra halus.";
                $conflicts++;
                $weight -= 4;
            }
        }

        if (in_array('friction_sensitive', $triggers, true)) {
            if ($material->texture === 'smooth') {
                $reasons[] = "Kain {$material->name} minim gesekan langsung saat bergerak, menunjang kenyamanan mobilitas harian.";
                $weight += 3;
            }
        }

        if (in_array('stiff_fabric', $triggers, true)) {
            if ($material->texture === 'stiff') {
                $reasons[] = "Karakter {$material->name} cenderung kaku dan kurang leluasa mengikuti lekuk gerak tubuh.";
                $conflicts++;
                $weight -= 3;
            }
        }

        if (in_array('heavy_fabric', $triggers, true)) {
            if ($material->weight_class === 'heavy') {
                $reasons[] = "Bobot bahan {$material->name} tergolong berat, kurang dianjurkan bagi yang menyukai pakaian seringan mungkin.";
                $conflicts++;
                $weight -= 3;
            } elseif ($material->weight_class === 'light') {
                $reasons[] = "Bobot kain {$material->name} sangat ringan dan tidak membebani tubuh saat beraktivitas.";
                $weight += 3;
            }
        }

        // 3. Evaluate fit preferences
        $fitPrefs = $profile?->fit_preferences ?? [];
        if (in_array('loose', $fitPrefs, true) && $garment->fit_type === 'loose') {
            $reasons[] = "Potongan longgar (loose fit) pada {$garment->name} memberi ruang sirkulasi udara yang lapang.";
            $weight += 3;
        } elseif (in_array('breathable_cut', $fitPrefs, true) && in_array($garment->fit_type, ['loose', 'regular'], true)) {
            $reasons[] = "Pola potongan {$garment->name} mendukung aliran udara alami di sekitar tubuh.";
            $weight += 2;
        }

        // Fallback default reason if no specific preference triggered
        if (empty($reasons)) {
            $reasons[] = "Kombinasi bahan {$material->name} dengan potongan {$garment->fit_type} siap dipakai untuk kegiatan sehari-hari.";
        }

        return [
            'is_compatible' => $conflicts <= 1,
            'reasons' => $reasons,
            'missing_data' => $missingData,
            'alignment_weight' => max($weight, 1),
        ];
    }
}
