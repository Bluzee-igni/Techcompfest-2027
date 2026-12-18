<?php

use App\Http\Controllers\ComfortProfileController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\OutfitHistoryController;
use App\Http\Controllers\OutfitRecommendationController;
use App\Http\Controllers\PilotEvaluationController;
use App\Http\Controllers\RecommendationInteractionController;
use App\Http\Controllers\WeatherController;
use App\Http\Middleware\EnforcePilotRespondentLock;
use App\Models\Region;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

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

Route::middleware(['auth', EnforcePilotRespondentLock::class])->group(function () {
    Route::get('dashboard', function (Request $request) {
        $user = $request->user();
        $profile = $user?->comfortProfile()->first();
        $defaultRegionCode = $profile?->default_region_code ?: '33.74.10.1001';
        $defaultRegion = Region::where('adm4_code', $defaultRegionCode)->first([
            'adm4_code',
            'village_name',
            'district_name',
            'city_name',
            'province_name',
        ]) ?? Region::orderBy('adm4_code')->first([
            'adm4_code',
            'village_name',
            'district_name',
            'city_name',
            'province_name',
        ]);

        return Inertia::render('dashboard', [
            'hasComfortProfile' => $profile !== null,
            'profileSummary' => $profile ? [
                'trigger_preferences' => $profile->trigger_preferences ?? [],
                'fit_preferences' => $profile->fit_preferences ?? [],
                'breathability_preference' => $profile->breathability_preference,
                'preferred_materials' => $profile->preferred_materials ?? [],
                'avoided_materials' => $profile->avoided_materials ?? [],
                'default_region_code' => $profile->default_region_code,
                'catalog_scope' => $profile->catalog_scope ?? 'all',
                'updated_at' => $profile->updated_at?->toIso8601String(),
            ] : null,
            'defaultRegion' => $defaultRegion,
        ]);
    })->name('dashboard');

    // Interactive Gamified Onboarding Quest (/onboarding)
    Route::get('/onboarding', [ComfortProfileController::class, 'onboarding'])->name('onboarding.show');
    Route::post('/onboarding', [ComfortProfileController::class, 'storeOnboarding'])->name('onboarding.store');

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
    Route::get('/materials/{material}', [MaterialController::class, 'show'])->name('materials.show');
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

    // F4: Planner & Recommendations (/planner/v2)
    Route::redirect('/planner', '/planner/v2')->name('outfits.recommend');
    Route::get('/planner/v2', [OutfitRecommendationController::class, 'plannerV2'])->name('outfits.planner-v2');
    Route::get('/planner/v2/customize', [OutfitRecommendationController::class, 'customizeV2'])->name('outfits.planner-v2.customize');
    Route::post('/planner/recommendations', [OutfitRecommendationController::class, 'recommend'])
        ->middleware('throttle:30,1')
        ->name('outfits.generate');
    Route::post('/planner/v2/recommendations', [OutfitRecommendationController::class, 'recommendV2'])
        ->middleware('throttle:30,1,planner_v2_rec')
        ->name('outfits.v2.generate');
    Route::post('/outfits/recommend', [OutfitRecommendationController::class, 'recommend'])
        ->middleware('throttle:30,1');
    Route::redirect('/outfits/recommend', '/planner/v2');

    // F4: Outfits History & Persistence (/outfits)
    Route::get('/outfits', [OutfitHistoryController::class, 'index'])->name('outfits.history');
    Route::post('/outfits', [OutfitRecommendationController::class, 'store'])->name('outfits.store');
    Route::post('/outfits/v2', [OutfitRecommendationController::class, 'storeV2'])
        ->middleware('throttle:30,1')
        ->name('outfits.v2.store');
    Route::post('/outfits/save', [OutfitRecommendationController::class, 'store']);
    Route::redirect('/outfits/history', '/outfits');
    Route::get('/outfits/{outfit}/customize', [OutfitRecommendationController::class, 'customizeSavedV2'])->name('outfits.customize');
    Route::patch('/outfits/{outfit}/v2', [OutfitRecommendationController::class, 'updateV2'])
        ->middleware('throttle:30,1')
        ->name('outfits.v2.update');
    Route::get('/outfits/{outfit}', [OutfitHistoryController::class, 'show'])->name('outfits.show');
    Route::delete('/outfits/{outfit}', [OutfitHistoryController::class, 'destroy'])->name('outfits.destroy');

    // F5: Comfort Check-in Feedback (/feedback) & AI-2 Recommendation Interactions
    Route::post('/recommendations/interactions', [RecommendationInteractionController::class, 'store'])
        ->middleware('throttle:60,1,rec_interactions')
        ->name('recommendations.interactions.store');

    // Isolated Pilot Human User Evaluation Harness (guarded by PILOT_EVAL_ENABLED=false default + auth + allowlist + CSRF + respondent lock)
    Route::prefix('/internal/pilot-eval')->middleware('throttle:60,1,pilot_eval')->group(function () {
        Route::get('/facilitator', [PilotEvaluationController::class, 'facilitator'])->name('pilot-eval.facilitator');
        Route::get('/respondent', [PilotEvaluationController::class, 'respondent'])->name('pilot-eval.respondent');
        Route::post('/session', [PilotEvaluationController::class, 'configureSession'])->name('pilot-eval.session');
        Route::post('/lock', [PilotEvaluationController::class, 'lockForRespondent'])->name('pilot-eval.lock');
        Route::post('/unlock', [PilotEvaluationController::class, 'unlockForFacilitator'])->name('pilot-eval.unlock');
        Route::post('/reset-adaptive', [PilotEvaluationController::class, 'resetAdaptive'])->name('pilot-eval.reset-adaptive');
        Route::get('/facilitator-state', [PilotEvaluationController::class, 'facilitatorState'])->name('pilot-eval.facilitator-state');
        Route::post('/recommend', [PilotEvaluationController::class, 'recommend'])->name('pilot-eval.recommend');
        Route::post('/interact', [PilotEvaluationController::class, 'interact'])->name('pilot-eval.interact');
        Route::post('/step-draft', [PilotEvaluationController::class, 'saveStepDraft'])->name('pilot-eval.step-draft');
        Route::post('/responses', [PilotEvaluationController::class, 'submitResponse'])->name('pilot-eval.responses');
    });
    Route::post('/feedback', [FeedbackController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('feedback.store');
    Route::delete('/feedback/{feedback}', [FeedbackController::class, 'destroy'])->name('feedback.destroy');
});

require __DIR__.'/settings.php';
