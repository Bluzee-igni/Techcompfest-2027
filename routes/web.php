<?php

use App\Http\Controllers\ComfortProfileController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\OutfitHistoryController;
use App\Http\Controllers\OutfitRecommendationController;
use App\Http\Controllers\RecommendationInteractionController;
use App\Http\Controllers\WeatherController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// API Documentation (Swagger UI & OpenAPI Specification)
Route::get('/docs', function () {
    return view('swagger');
})->name('docs');
Route::redirect('/swagger', '/docs');
Route::redirect('/api/docs', '/docs');
Route::get('/openapi.yaml', function () {
    $path = public_path('openapi.yaml');
    if (! file_exists($path)) {
        abort(404);
    }

    return response(file_get_contents($path), 200, [
        'Content-Type' => 'application/yaml; charset=utf-8',
        'Access-Control-Allow-Origin' => '*',
    ]);
});

Route::middleware(['auth'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // F1: Comfort Profile (/profile/comfort)
    Route::get('/profile/comfort', [ComfortProfileController::class, 'edit'])->name('comfort-profile.edit');
    Route::post('/profile/comfort/interpret', [ComfortProfileController::class, 'interpret'])
        ->middleware('throttle:30,1,comfort_interpret')
        ->name('comfort-profile.interpret');
    Route::get('/profile/comfort/adaptive-weights', [ComfortProfileController::class, 'adaptiveWeights'])
        ->middleware('throttle:60,1,adaptive_weights_read')
        ->name('comfort-profile.adaptive-weights.index');
    Route::delete('/profile/comfort/adaptive-weights', [ComfortProfileController::class, 'resetAdaptiveWeights'])
        ->middleware('throttle:20,1,adaptive_weights_reset')
        ->name('comfort-profile.adaptive-weights.destroy');
    Route::put('/profile/comfort', [ComfortProfileController::class, 'update'])->name('comfort-profile.update');
    Route::delete('/profile/comfort', [ComfortProfileController::class, 'destroy'])->name('comfort-profile.destroy');
    // Backward compatibility alias
    Route::redirect('/comfort-profile', '/profile/comfort');

    // F2: Materials Catalog & Matching (/materials)
    Route::get('/materials', [MaterialController::class, 'index'])->name('materials.index');
    Route::post('/materials/match', [MaterialController::class, 'match'])
        ->middleware('throttle:30,1')
        ->name('materials.match');

    // F3: Internal Weather endpoints (/internal/regions & /internal/weather)
    Route::get('/internal/regions', [WeatherController::class, 'regions'])
        ->middleware('throttle:60,1')
        ->name('weather.regions');
    Route::get('/internal/weather/{adm4Code?}', [WeatherController::class, 'current'])
        ->middleware('throttle:20,1')
        ->name('weather.current');
    // Backward compatibility aliases
    Route::get('/weather/regions', [WeatherController::class, 'regions'])
        ->middleware('throttle:60,1');
    Route::get('/weather/{adm4Code}', [WeatherController::class, 'current'])
        ->middleware('throttle:20,1');

    // F4: Planner & Recommendations (/planner)
    Route::get('/planner', [OutfitRecommendationController::class, 'index'])->name('outfits.recommend');
    Route::get('/planner/v2', [OutfitRecommendationController::class, 'plannerV2'])->name('outfits.planner-v2');
    Route::post('/planner/recommendations', [OutfitRecommendationController::class, 'recommend'])
        ->middleware('throttle:30,1')
        ->name('outfits.generate');
    Route::post('/planner/v2/recommendations', [OutfitRecommendationController::class, 'recommendV2'])
        ->middleware('throttle:30,1,planner_v2_rec')
        ->name('outfits.v2.generate');
    Route::post('/outfits/recommend', [OutfitRecommendationController::class, 'recommend'])
        ->middleware('throttle:30,1');
    Route::redirect('/outfits/recommend', '/planner');

    // F4: Outfits History & Persistence (/outfits)
    Route::get('/outfits', [OutfitHistoryController::class, 'index'])->name('outfits.history');
    Route::post('/outfits', [OutfitRecommendationController::class, 'store'])->name('outfits.store');
    Route::post('/outfits/v2', [OutfitRecommendationController::class, 'storeV2'])
        ->middleware('throttle:30,1')
        ->name('outfits.v2.store');
    Route::post('/outfits/save', [OutfitRecommendationController::class, 'store']);
    Route::redirect('/outfits/history', '/outfits');
    Route::get('/outfits/{outfit}', [OutfitHistoryController::class, 'show'])->name('outfits.show');
    Route::delete('/outfits/{outfit}', [OutfitHistoryController::class, 'destroy'])->name('outfits.destroy');

    // F5: Comfort Check-in Feedback (/feedback) & AI-2 Recommendation Interactions
    Route::post('/recommendations/interactions', [RecommendationInteractionController::class, 'store'])
        ->middleware('throttle:60,1,rec_interactions')
        ->name('recommendations.interactions.store');
    Route::post('/feedback', [FeedbackController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('feedback.store');
    Route::delete('/feedback/{feedback}', [FeedbackController::class, 'destroy'])->name('feedback.destroy');
});

require __DIR__.'/settings.php';
