<?php

namespace Database\Seeders;

use App\Models\ComfortProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RegionSeeder::class,
            MaterialSeeder::class,
            GarmentSeeder::class,
        ]);

        $demoUser = User::updateOrCreate(
            ['email' => 'demo@skinaware.test'],
            [
                'name' => 'Demo User',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        ComfortProfile::updateOrCreate(
            ['user_id' => $demoUser->id],
            [
                'trigger_preferences' => ['heat_sensitive', 'rough_texture'],
                'other_trigger_note' => null,
                'fit_preferences' => ['loose', 'breathable_cut'],
                'notes' => 'Lebih menyukai bahan lembut bersirkulasi udara baik untuk cuaca tropis hangat.',
            ]
        );
    }
}
