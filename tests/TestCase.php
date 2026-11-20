<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'https://api.bmkg.go.id/*adm4=99.99.99.9999*' => Http::response([], 404),
            'https://api.bmkg.go.id/*' => Http::response([
                'data' => [
                    [
                        'cuaca' => [
                            [
                                [
                                    'local_datetime' => now()->format('Y-m-d H:i:s'),
                                    't' => 30.5,
                                    'hu' => 75,
                                    'weather_desc' => 'Cerah Berawan',
                                    'ws' => 10.0,
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
