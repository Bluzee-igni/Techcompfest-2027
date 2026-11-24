<?php

use App\Http\Controllers\ComfortProfileController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\OutfitHistoryController;
use App\Http\Controllers\OutfitRecommendationController;
use App\Http\Controllers\WeatherController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // F1: Comfort Profile (/profile/comfort)
    Route::get('/profile/comfort', [ComfortProfileController::class, 'edit'])->name('comfort-profile.edit');
    Route::put('/profile/comfort', [ComfortProfileController::class, 'update'])->name('comfort-profile.update');
    Route::delete('/profile/comfort', [ComfortProfileController::class, 'destroy'])->name('comfort-profile.destroy');
    // Backward compatibility alias
    Route::redirect('/comfort-profile', '/profile/comfort');

    // F2: Materials Catalog & Matching (/materials)
    Route::get('/materials', [MaterialController::class, 'index'])->name('materials.index');
    Route::post('/materials/match', [MaterialController::class, 'match'])->name('materials.match');

    // F3: Internal Weather endpoints (/internal/regions & /internal/weather)
    Route::get('/internal/regions', [WeatherController::class, 'regions'])->name('weather.regions');
    Route::get('/internal/weather/{adm4Code?}', [WeatherController::class, 'current'])->name('weather.current');
    // Backward compatibility aliases
    Route::get('/weather/regions', [WeatherController::class, 'regions']);
    Route::get('/weather/{adm4Code}', [WeatherController::class, 'current']);

    // F4: Planner & Recommendations (/planner)
    Route::get('/planner', [OutfitRecommendationController::class, 'index'])->name('outfits.recommend');
    Route::post('/planner/recommendations', [OutfitRecommendationController::class, 'recommend'])->name('outfits.generate');
    Route::post('/planner/v2/recommendations', [OutfitRecommendationController::class, 'recommendV2'])->name('outfits.v2.generate');
    Route::post('/outfits/recommend', [OutfitRecommendationController::class, 'recommend']);
    Route::redirect('/outfits/recommend', '/planner');

    // F4: Outfits History & Persistence (/outfits)
    Route::get('/outfits', [OutfitHistoryController::class, 'index'])->name('outfits.history');
    Route::post('/outfits', [OutfitRecommendationController::class, 'store'])->name('outfits.store');
    Route::post('/outfits/save', [OutfitRecommendationController::class, 'store']);
    Route::redirect('/outfits/history', '/outfits');
    Route::get('/outfits/{outfit}', [OutfitHistoryController::class, 'show'])->name('outfits.show');
    Route::delete('/outfits/{outfit}', [OutfitHistoryController::class, 'destroy'])->name('outfits.destroy');

    // F5: Comfort Check-in Feedback (/feedback)
    Route::post('/feedback', [FeedbackController::class, 'store'])->name('feedback.store');
    Route::delete('/feedback/{feedback}', [FeedbackController::class, 'destroy'])->name('feedback.destroy');
});

require __DIR__.'/settings.php';
