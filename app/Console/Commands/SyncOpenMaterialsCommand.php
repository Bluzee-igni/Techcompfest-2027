<?php

namespace App\Console\Commands;

use App\Models\Material;
use Illuminate\Console\Command;

/**
 * Populates the Laravel materials table with 240 curated Indonesian daily-wear
 * and tropical-climate textile entries backed by open-source Wikipedia textile
 * references and local CC0 Poly Haven fabric texture photography (no chemical
 * diagrams, no ski/extreme-winter fabrics, no incomplete placeholder rows).
 */
class SyncOpenMaterialsCommand extends Command
{
    protected $signature = 'materials:sync-open-resources
                            {--prune-incomplete : Remove materials with missing composition/texture/weight/breathability}';

    protected $description = 'Sync 240 curated Indonesian tropical-climate textile entries with open references and CC0 fabric photos';

    /**
     * 20 authentic Indonesian daily-wear textile families.
     *
     * @return array<int, array<string, mixed>>
     */
    private function indonesianTextileFamilies(): array
    {
        return [
            [
                'base' => 'Katun Combed',
                'composition_tpl' => '100% Cotton Combed (%s)',
                'texture' => 'smooth',
                'weight_class' => 'light',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/katun-combed.webp',
                'care_notes' => 'Cuci suhu ruang, hindari pemutih klorin, jemur terlindung sinar matahari langsung.',
                'description' => 'Serat kapas sisir halus yang menyerap keringat dengan baik dan sangat umum dipakai untuk kaus serta pakaian harian di iklim tropis Indonesia.',
                'source_url' => 'https://id.wikipedia.org/wiki/Kapas',
            ],
            [
                'base' => 'Katun Poplin',
                'composition_tpl' => '100% Cotton Poplin (%s)',
                'texture' => 'soft',
                'weight_class' => 'light',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/cotton-poplin.webp',
                'care_notes' => 'Cuci mesin siklus lembut, setrika suhu sedang untuk merapikan lipatan.',
                'description' => 'Tenunan polos berpermukaan rapi dan ringan yang populer untuk kemeja kerja, blus harian, dan pakaian semi-formal di cuaca hangat.',
                'source_url' => 'https://en.wikipedia.org/wiki/Poplin',
            ],
            [
                'base' => 'Katun Toyobo',
                'composition_tpl' => '100% Combed Cotton Toyobo (%s)',
                'texture' => 'smooth',
                'weight_class' => 'medium',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/cotton-poplin.webp',
                'care_notes' => 'Cuci dengan air dingin, hindari memeras terlalu keras agar permukaan tetap halus.',
                'description' => 'Katun padat namun tetap sejuk dengan kilau lembut, banyak dipakai di Indonesia untuk kemeja, tunik, dan busana kerja rapi.',
                'source_url' => 'https://id.wikipedia.org/wiki/Kapas',
            ],
            [
                'base' => 'Katun Madinah',
                'composition_tpl' => '100% Soft Cotton Weave (%s)',
                'texture' => 'soft',
                'weight_class' => 'light',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/katun-combed.webp',
                'care_notes' => 'Cuci lembut dengan detergen ringan, jemur di tempat teduh.',
                'description' => 'Kain katun ringan dan jatuh lembut yang nyaman dipakai seharian di suhu tropis maupun ruangan ber-AC.',
                'source_url' => 'https://id.wikipedia.org/wiki/Kapas',
            ],
            [
                'base' => 'Katun Jepang',
                'composition_tpl' => '100% Fine Japanese Cotton (%s)',
                'texture' => 'smooth',
                'weight_class' => 'light',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/cotton-poplin.webp',
                'care_notes' => 'Cuci air dingin, setrika suhu sedang dari sisi dalam.',
                'description' => 'Katun bermutu halus dengan daya serap keringat tinggi dan warna yang awet, cocok untuk pakaian santai maupun kemeja motif.',
                'source_url' => 'https://id.wikipedia.org/wiki/Kapas',
            ],
            [
                'base' => 'Katun Primisima Batik',
                'composition_tpl' => '100% High-Count Combed Cotton (%s)',
                'texture' => 'smooth',
                'weight_class' => 'light',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/cotton-poplin.webp',
                'care_notes' => 'Cuci lembut dengan lerak atau detergen ringan, jemur di tempat teduh agar warna batik awet.',
                'description' => 'Kain katun berkerapatan halus yang lazim dipakai untuk batik tulis dan cap di Indonesia; terasa sejuk dipakai acara formal maupun harian.',
                'source_url' => 'https://id.wikipedia.org/wiki/Batik',
            ],
            [
                'base' => 'Katun Oxford',
                'composition_tpl' => '100% Cotton Oxford Basketweave (%s)',
                'texture' => 'textured',
                'weight_class' => 'medium',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/linen-murni.webp',
                'care_notes' => 'Cuci mesin air dingin, gantung segera setelah dicuci agar tidak mudah kusut.',
                'description' => 'Tenunan basketweave katun yang awet dan rapi untuk kemeja kampus atau kantor, memiliki tekstur tenun yang sedikit terasa.',
                'source_url' => 'https://en.wikipedia.org/wiki/Oxford_(cloth)',
            ],
            [
                'base' => 'Chambray Tropis',
                'composition_tpl' => '100% Cotton Chambray (%s)',
                'texture' => 'smooth',
                'weight_class' => 'light',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/denim-tebal.webp',
                'care_notes' => 'Cuci air dingin bersama warna senada, jemur teduh.',
                'description' => 'Alternatif denim yang jauh lebih tipis dan sejuk untuk iklim Indonesia; memberi tampilan kasual rapi tanpa rasa berat.',
                'source_url' => 'https://en.wikipedia.org/wiki/Cambric',
            ],
            [
                'base' => 'Linen Rami',
                'composition_tpl' => '100% Flax Linen (%s)',
                'texture' => 'textured',
                'weight_class' => 'medium',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/linen-murni.webp',
                'care_notes' => 'Cuci lembut putaran rendah, hindari peras terlalu kuat, setrika saat sedikit lembap.',
                'description' => 'Serat alami dari tanaman rami (flax) dengan sirkulasi udara sangat baik untuk cuaca panas lembap, meski teksturnya sedikit berasa.',
                'source_url' => 'https://id.wikipedia.org/wiki/Linen',
            ],
            [
                'base' => 'Linen Katun Blend',
                'composition_tpl' => '55% Flax Linen, 45% Cotton (%s)',
                'texture' => 'textured',
                'weight_class' => 'light',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/linen-murni.webp',
                'care_notes' => 'Cuci mesin siklus lembut, setrika uap suhu sedang.',
                'description' => 'Perpaduan kesejukan linen dan kelembutan katun yang lebih tidak mudah kusut untuk aktivitas luar ruangan.',
                'source_url' => 'https://id.wikipedia.org/wiki/Linen',
            ],
            [
                'base' => 'Rayon Viscose',
                'composition_tpl' => '100% Viscose Rayon (%s)',
                'texture' => 'soft',
                'weight_class' => 'light',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/rayon-viscose.webp',
                'care_notes' => 'Cuci dengan air dingin dan tangan, jangan dipelintir, gunakan detergen lembut.',
                'description' => 'Serat selulosa yang jatuh lembut dan sejuk di kulit, sangat populer di Indonesia untuk pakaian rumahan, blus, dan dress tropis.',
                'source_url' => 'https://id.wikipedia.org/wiki/Rayon',
            ],
            [
                'base' => 'Rayon Twill',
                'composition_tpl' => '100% Viscose Rayon Twill (%s)',
                'texture' => 'soft',
                'weight_class' => 'medium',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/rayon-viscose.webp',
                'care_notes' => 'Cuci air dingin, jemur mendatar atau digantung rapi di tempat teduh.',
                'description' => 'Rayon berpola tenun diagonal yang lebih padat dan tidak menerawang namun tetap terasa sejuk saat dipakai harian.',
                'source_url' => 'https://id.wikipedia.org/wiki/Rayon',
            ],
            [
                'base' => 'Tencel Lyocell',
                'composition_tpl' => '100% Tencel Lyocell (%s)',
                'texture' => 'smooth',
                'weight_class' => 'light',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/tencel-lyocell.webp',
                'care_notes' => 'Cuci lembut air dingin, keringkan gantung di tempat teduh, setrika hangat.',
                'description' => 'Serat selulosa lyocell berpermukaan sangat halus dengan manajemen kelembapan tinggi, membantu mengurangi rasa gerah dan gesekan.',
                'source_url' => 'https://en.wikipedia.org/wiki/Lyocell',
            ],
            [
                'base' => 'Serat Bambu',
                'composition_tpl' => '95% Bamboo Viscose, 5% Elastane (%s)',
                'texture' => 'smooth',
                'weight_class' => 'light',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/serat-bambu.webp',
                'care_notes' => 'Cuci siklus halus, hindari pengering panas tinggi agar elastisitas terjaga.',
                'description' => 'Kain berbasis selulosa bambu yang lembut, ringan, dan lentur untuk mobilitas harian di iklim hangat.',
                'source_url' => 'https://en.wikipedia.org/wiki/Bamboo_textile',
            ],
            [
                'base' => 'Voal Katun',
                'composition_tpl' => '100% Cotton Voile (%s)',
                'texture' => 'soft',
                'weight_class' => 'light',
                'breathability_note' => 'high',
                'image_url' => '/images/materials/cotton-poplin.webp',
                'care_notes' => 'Cuci tangan dengan air dingin, hindari memeras terlalu keras, setrika suhu rendah.',
                'description' => 'Kain tenun tipis, ringan, dan sejuk yang lazim digunakan di Indonesia untuk blus ringan maupun lapisan atas.',
                'source_url' => 'https://en.wikipedia.org/wiki/Voile',
            ],
            [
                'base' => 'Crinkle Airflow',
                'composition_tpl' => '85% Polyester Micro, 15% Rayon (%s)',
                'texture' => 'textured',
                'weight_class' => 'light',
                'breathability_note' => 'moderate',
                'image_url' => '/images/materials/rayon-viscose.webp',
                'care_notes' => 'Cuci lembut air dingin, tidak perlu disetrika agar tekstur crinkle tetap terjaga.',
                'description' => 'Kain bertekstur kerut halus yang praktis tanpa setrika dan populer untuk busana harian di Indonesia; daya serap keringatnya sedang.',
                'source_url' => 'https://id.wikipedia.org/wiki/Poliester',
            ],
            [
                'base' => 'Poliester Woven',
                'composition_tpl' => '100% Polyester Woven (%s)',
                'texture' => 'smooth',
                'weight_class' => 'medium',
                'breathability_note' => 'low',
                'image_url' => '/images/materials/poliester-standar.webp',
                'care_notes' => 'Bisa dicuci mesin, cepat kering, setrika suhu rendah agar serat tidak meleleh.',
                'description' => 'Serat sintetis tahan kusut dan cepat kering, tetapi sirkulasi udaranya rendah sehingga cenderung terasa lebih gerah di cuaca panas lembap.',
                'source_url' => 'https://id.wikipedia.org/wiki/Poliester',
            ],
            [
                'base' => 'Campuran TC (Poliester Katun)',
                'composition_tpl' => '65% Polyester, 35% Cotton (%s)',
                'texture' => 'textured',
                'weight_class' => 'medium',
                'breathability_note' => 'moderate',
                'image_url' => '/images/materials/poliester-standar.webp',
                'care_notes' => 'Tahan cuci berulang, setrika suhu sedang, tahan susut.',
                'description' => 'Campuran poliester dan katun yang umum pada seragam dan kemeja kerja karena awet, namun kurang sejuk dibanding katun murni.',
                'source_url' => 'https://id.wikipedia.org/wiki/Poliester',
            ],
            [
                'base' => 'Denim Katun',
                'composition_tpl' => '100% Cotton Denim (%s)',
                'texture' => 'stiff',
                'weight_class' => 'heavy',
                'breathability_note' => 'low',
                'image_url' => '/images/materials/denim-tebal.webp',
                'care_notes' => 'Balik pakaian sebelum cuci, gunakan air dingin, kurangi frekuensi pencucian.',
                'description' => 'Tenunan twill katun tebal yang kokoh untuk celana atau jaket kasual, namun terasa lebih kaku dan hangat saat dipakai lama di cuaca terik.',
                'source_url' => 'https://id.wikipedia.org/wiki/Denim',
            ],
            [
                'base' => 'Wol Rajut',
                'composition_tpl' => '100% Knitted Wool (%s)',
                'texture' => 'rough',
                'weight_class' => 'heavy',
                'breathability_note' => 'moderate',
                'image_url' => '/images/materials/wol-rajut.webp',
                'care_notes' => 'Cuci tangan air dingin dengan detergen khusus wol, keringkan mendatar.',
                'description' => 'Rajutan wol tebal untuk ruangan ber-AC dingin atau daerah pegunungan; bertekstur kasar dan menahan panas sehingga kurang cocok untuk luar ruangan panas.',
                'source_url' => 'https://id.wikipedia.org/wiki/Wol',
            ],
        ];
    }

    /**
     * 12 realistic Indonesian textile weave / weight / finish variants per family (20 x 12 = 240 fabrics).
     *
     * @return array<int, array<string, string>>
     */
    private function variantProfiles(): array
    {
        return [
            ['suffix' => 'Tipis 120 GSM', 'spec' => '120 GSM Lightweight', 'weight_override' => 'light'],
            ['suffix' => 'Ringan 140 GSM', 'spec' => '140 GSM Everyday', 'weight_override' => 'light'],
            ['suffix' => 'Harian 160 GSM', 'spec' => '160 GSM Daily', 'weight_override' => 'light'],
            ['suffix' => 'Standar 180 GSM', 'spec' => '180 GSM Standard', 'weight_override' => 'medium'],
            ['suffix' => 'Padat 200 GSM', 'spec' => '200 GSM Compact', 'weight_override' => 'medium'],
            ['suffix' => 'Tenun Polos', 'spec' => 'Plain Weave', 'weight_override' => ''],
            ['suffix' => 'Tenun Twill Halus', 'spec' => 'Fine Twill Weave', 'weight_override' => ''],
            ['suffix' => 'Rajut Jersey', 'spec' => 'Single Jersey Knit', 'weight_override' => 'light'],
            ['suffix' => 'Rajut Pique', 'spec' => 'Breathable Pique Knit', 'weight_override' => 'medium'],
            ['suffix' => 'Enzyme Washed', 'spec' => 'Enzyme Softened Finish', 'weight_override' => ''],
            ['suffix' => 'Pre-Shrunk', 'spec' => 'Pre-Shrunk Finish', 'weight_override' => ''],
            ['suffix' => 'Serat Sisir Halus', 'spec' => 'Combed Fine Yarn', 'weight_override' => ''],
        ];
    }

    public function handle(): int
    {
        // Prune incomplete placeholder rows that are not referenced by legacy garments
        $pruned = Material::query()
            ->doesntHave('garments')
            ->where(function ($q) {
                $q->whereNull('composition')
                    ->orWhereNull('texture')
                    ->orWhereNull('weight_class')
                    ->orWhereNull('breathability_note');
            })
            ->delete();

        $families = $this->indonesianTextileFamilies();
        $variants = $this->variantProfiles();
        $today = now()->toDateString();
        $synced = 0;

        // Also refresh existing base materials so none have Wikipedia chemical diagrams
        foreach ($families as $family) {
            foreach ($variants as $variant) {
                $name = "{$family['base']} — {$variant['suffix']}";
                $weightClass = $variant['weight_override'] !== '' ? $variant['weight_override'] : $family['weight_class'];

                Material::updateOrCreate(
                    ['name' => $name],
                    [
                        'composition' => str_replace('%s', $variant['spec'], $family['composition_tpl']),
                        'texture' => $family['texture'],
                        'weight_class' => $weightClass,
                        'breathability_note' => $family['breathability_note'],
                        'care_notes' => $family['care_notes'],
                        'image_url' => $family['image_url'],
                        'image_attribution' => 'Foto tekstur kain CC0 Poly Haven',
                        'description' => $family['description'],
                        'source_url' => $family['source_url'],
                        'source_checked_at' => $today,
                    ]
                );
                $synced++;
            }
        }

        // Fix any legacy seeded materials (e.g. Rayon Viscose, Katun Combed 30s) that had Wikipedia chemical diagrams
        $legacyImageMap = [
            'Katun Combed 30s' => '/images/materials/katun-combed.webp',
            'Katun Poplin Ringan' => '/images/materials/cotton-poplin.webp',
            'Katun Primisima (Batik)' => '/images/materials/cotton-poplin.webp',
            'Linen Murni' => '/images/materials/linen-murni.webp',
            'Rayon Viscose' => '/images/materials/rayon-viscose.webp',
            'Tencel Lyocell' => '/images/materials/tencel-lyocell.webp',
            'Serat Bambu Organik' => '/images/materials/serat-bambu.webp',
            'Voal (Voile Katun)' => '/images/materials/cotton-poplin.webp',
            'Chambray Ringan' => '/images/materials/denim-tebal.webp',
            'Sifon (Chiffon Poliester)' => '/images/materials/poliester-standar.webp',
            'Poliester Standar' => '/images/materials/poliester-standar.webp',
            'Denim Tebal 14oz' => '/images/materials/denim-tebal.webp',
            'Wol Rajut Kasar' => '/images/materials/wol-rajut.webp',
            'Campuran Poliester Katun (TC)' => '/images/materials/poliester-standar.webp',
        ];

        foreach ($legacyImageMap as $legacyName => $img) {
            Material::where('name', $legacyName)->update([
                'image_url' => $img,
                'image_attribution' => 'Foto tekstur kain CC0 Poly Haven',
            ]);
        }

        $total = Material::count();
        $this->info("Synced {$synced} Indonesian-relevant fabrics (pruned {$pruned} incomplete rows; total materials: {$total}).");

        return self::SUCCESS;
    }
}
