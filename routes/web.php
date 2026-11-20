<?php

use App\Http\Controllers\ComfortProfileController;
use App\Http\Controllers\OutfitHistoryController;
use App\Http\Controllers\OutfitRecommendationController;
use App\Http\Controllers\WeatherController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // F1: Comfort Profile
    Route::get('/comfort-profile', [ComfortProfileController::class, 'edit'])->name('comfort-profile.edit');
    Route::put('/comfort-profile', [ComfortProfileController::class, 'update'])->name('comfort-profile.update');
    Route::delete('/comfort-profile', [ComfortProfileController::class, 'destroy'])->name('comfort-profile.destroy');

    // F2: Internal Weather JSON endpoints (autocomplete & current snapshot)
    Route::get('/weather/regions', [WeatherController::class, 'regions'])->name('weather.regions');
    Route::get('/weather/{adm4Code}', [WeatherController::class, 'current'])->name('weather.current');

    // F3: Outfit Recommendation
    Route::get('/outfits/recommend', [OutfitRecommendationController::class, 'index'])->name('outfits.recommend');
    Route::post('/outfits/recommend', [OutfitRecommendationController::class, 'recommend'])->name('outfits.generate');
    Route::post('/outfits/save', [OutfitRecommendationController::class, 'store'])->name('outfits.store');

    // F4: Outfit History
    Route::get('/outfits/history', [OutfitHistoryController::class, 'index'])->name('outfits.history');
    Route::get('/outfits/history/{outfit}', [OutfitHistoryController::class, 'show'])->name('outfits.show');
    Route::delete('/outfits/history/{outfit}', [OutfitHistoryController::class, 'destroy'])->name('outfits.destroy');
});

require __DIR__.'/settings.php';
