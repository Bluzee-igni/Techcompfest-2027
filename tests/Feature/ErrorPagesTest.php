<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->group(function () {
            Route::match(['get', 'post'], '/_test-error/{status}', function (int $status) {
                abort($status);
            })->whereNumber('status');
        });
    }

    public function test_missing_web_route_renders_custom_inertia_404_page(): void
    {
        $response = $this->get('/halaman-yang-tidak-pernah-ada-12345');

        $response->assertStatus(404);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('errors/error')
            ->where('status', 404)
            ->has('requestPath')
            ->has('timestamp')
        );
    }

    public function test_web_403_409_419_429_render_custom_inertia_error_pages(): void
    {
        foreach ([403, 409, 419, 429] as $status) {
            $response = $this->get("/_test-error/{$status}");

            $response->assertStatus($status);
            $response->assertInertia(fn (Assert $page) => $page
                ->component('errors/error')
                ->where('status', $status)
            );
        }
    }

    public function test_inertia_header_requests_also_receive_custom_error_page(): void
    {
        $version = app(HandleInertiaRequests::class)->version(request()) ?? '';

        $response = $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
        ])->get('/_test-error/419');

        $response->assertStatus(419);
        $response->assertHeader('X-Inertia', 'true');
        $response->assertJsonPath('component', 'errors/error');
        $response->assertJsonPath('props.status', 419);
    }

    public function test_500_and_503_render_custom_error_page_when_debug_is_false(): void
    {
        Config::set('app.debug', false);

        foreach ([500, 503] as $status) {
            $response = $this->get("/_test-error/{$status}");

            $response->assertStatus($status);
            $response->assertInertia(fn (Assert $page) => $page
                ->component('errors/error')
                ->where('status', $status)
            );
        }
    }

    public function test_pure_json_requests_keep_standard_json_responses(): void
    {
        $jsonNotFound = $this->getJson('/internal/non-existent-json-endpoint');
        $jsonNotFound->assertStatus(404);
        $jsonNotFound->assertHeader('Content-Type', 'application/json');

        $jsonForbidden = $this->getJson('/_test-error/403');
        $jsonForbidden->assertStatus(403);
        $jsonForbidden->assertHeader('Content-Type', 'application/json');
    }
}
