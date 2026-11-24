<?php

namespace Tests\Feature;

use App\Enums\FeedbackComfortStatus;
use App\Enums\FeedbackReasonTag;
use App\Models\ComfortProfile;
use App\Models\Feedback;
use App\Models\Garment;
use App\Models\Material;
use App\Models\Outfit;
use App\Models\Region;
use App\Models\User;
use App\Models\WeatherSnapshot;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_is_strictly_idempotent_with_zero_duplicates(): void
    {
        // First run
        $this->seed(DatabaseSeeder::class);

        $initialRegionCount = Region::count();
        $initialMaterialCount = Material::count();
        $initialGarmentCount = Garment::count();
        $initialUserCount = User::count();
        $initialProfileCount = ComfortProfile::count();

        $this->assertGreaterThanOrEqual(25, $initialRegionCount, 'Regions catalog should have at least 25 entries.');
        $this->assertGreaterThanOrEqual(12, $initialMaterialCount, 'Materials catalog should have at least 12 entries.');
        $this->assertGreaterThanOrEqual(18, $initialGarmentCount, 'Garments catalog should have at least 18 entries.');

        // Verify required data quality constraints
        $nullAttributeMaterials = Material::whereNull('composition')
            ->orWhereNull('texture')
            ->orWhereNull('weight_class')
            ->orWhereNull('breathability_note')
            ->orWhereNull('source_url')
            ->get();

        $this->assertGreaterThanOrEqual(2, $nullAttributeMaterials->count(), 'At least 2 materials must have null attributes for anti-hallucination / insufficient_data testing.');

        $conflictNoteMaterials = Material::whereNotNull('source_conflict_note')->get();
        $this->assertGreaterThanOrEqual(1, $conflictNoteMaterials->count(), 'At least 1 material must retain a source_conflict_note.');

        // Create dependent mock records: weather snapshot, outfit, and feedback
        $testUser = User::factory()->create();
        $region = Region::first();
        $garment = Garment::first();

        $snapshot = WeatherSnapshot::create([
            'region_code' => $region->adm4_code,
            'temperature' => 31.5,
            'humidity' => 82.0,
            'weather_desc' => 'Hujan Ringan',
            'wind_speed' => 12.0,
            'forecast_time' => now(),
            'fetched_at' => now(),
            'is_fallback' => false,
        ]);

        $outfit = Outfit::create([
            'user_id' => $testUser->id,
            'region_code' => $region->adm4_code,
            'activity' => 'campus_work',
            'selected_garment_ids' => [$garment->id],
            'weather_snapshot_id' => $snapshot->id,
            'recommendation_reasons' => ['Bahan nyaman'],
            'missing_data' => [],
        ]);

        $feedback = Feedback::create([
            'user_id' => $testUser->id,
            'outfit_id' => $outfit->id,
            'comfort_status' => FeedbackComfortStatus::Comfortable,
            'reason_tags' => [FeedbackReasonTag::Heat],
        ]);

        // Second run of DatabaseSeeder (Must not throw FK errors or duplicate records)
        $this->seed(DatabaseSeeder::class);

        // Verify counts remain unchanged (idempotent)
        $this->assertEquals($initialRegionCount, Region::count(), 'Region count must remain identical after re-seeding.');
        $this->assertEquals($initialMaterialCount, Material::count(), 'Material count must remain identical after re-seeding.');
        $this->assertEquals($initialGarmentCount, Garment::count(), 'Garment count must remain identical after re-seeding.');
        $this->assertEquals($initialUserCount + 1, User::count(), 'User count should only reflect seeded users + testUser.');
        $this->assertEquals($initialProfileCount, ComfortProfile::count(), 'Demo comfort profile must remain single.');

        // Verify dependent records were NOT corrupted or wiped
        $this->assertDatabaseHas('weather_snapshots', ['id' => $snapshot->id]);
        $this->assertDatabaseHas('outfits', ['id' => $outfit->id]);
        $this->assertDatabaseHas('feedback', ['id' => $feedback->id]);
    }
}
