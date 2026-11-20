<?php

namespace Database\Seeders;

use App\Models\Region;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class RegionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $path = database_path('data/regions.json');
        if (! File::exists($path)) {
            return;
        }

        $regions = json_decode(File::get($path), true);

        foreach ($regions as $data) {
            Region::updateOrCreate(
                ['adm4_code' => $data['adm4_code']],
                [
                    'village_name' => $data['village_name'],
                    'district_name' => $data['district_name'],
                    'city_name' => $data['city_name'],
                    'province_name' => $data['province_name'],
                ]
            );
        }
    }
}
