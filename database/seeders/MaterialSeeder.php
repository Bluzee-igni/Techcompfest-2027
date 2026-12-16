<?php

namespace Database\Seeders;

use App\Models\Material;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class MaterialSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $path = database_path('data/materials.json');
        if (! File::exists($path)) {
            return;
        }

        $materials = json_decode(File::get($path), true);

        foreach ($materials as $data) {
            Material::updateOrCreate(
                ['name' => $data['name']],
                [
                    'composition' => $data['composition'] ?? null,
                    'texture' => $data['texture'] ?? null,
                    'weight_class' => $data['weight_class'] ?? null,
                    'breathability_note' => $data['breathability_note'] ?? null,
                    'care_notes' => $data['care_notes'] ?? null,
                    'image_url' => $data['image_url'] ?? null,
                    'image_attribution' => $data['image_attribution'] ?? null,
                    'description' => $data['description'] ?? null,
                    'source_conflict_note' => $data['source_conflict_note'] ?? null,
                    'source_url' => $data['source_url'] ?? null,
                    'source_checked_at' => $data['source_checked_at'] ?? null,
                ]
            );
        }
    }
}
