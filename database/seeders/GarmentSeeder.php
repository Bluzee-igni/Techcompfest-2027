<?php

namespace Database\Seeders;

use App\Models\Garment;
use App\Models\Material;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class GarmentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $path = database_path('data/garments.json');
        if (! File::exists($path)) {
            return;
        }

        $garments = json_decode(File::get($path), true);

        foreach ($garments as $data) {
            $material = Material::where('name', $data['material_name'])->first();
            if (! $material) {
                continue;
            }

            Garment::updateOrCreate(
                ['name' => $data['name']],
                [
                    'category' => $data['category'],
                    'material_id' => $material->id,
                    'fit_type' => $data['fit_type'],
                    'suitable_activities' => $data['suitable_activities'],
                    'weather_tags' => $data['weather_tags'],
                    'image_url' => $data['image_url'] ?? null,
                ]
            );
        }
    }
}
