<?php

use App\Http\Controllers\Api\V1\Admin\Insights\FxRatesAdminController;
use App\Http\Controllers\Api\V1\Insights\AlertsController;
use App\Http\Controllers\Api\V1\Insights\ForecastController;
use App\Http\Controllers\Api\V1\Insights\FxInsightsController;
use App\Http\Controllers\Api\V1\Insights\FxRatesController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Loaded by InsightsServiceProvider only while the `insights` module is on: forecast, anomaly alerts and exchange rates.
Route::middleware(['api', 'module:insights'])->prefix('api/v1')->name('api.v1.')->group(function (): void {
    Route::middleware(['auth:sanctum', 'business.member'])->prefix('businesses/{business:ulid}')->name('businesses.insights.')->group(function (): void {
        Route::get('insights/forecast', [ForecastController::class, 'show'])->name('forecast');
        Route::get('insights/forecast/accuracy', [ForecastController::class, 'accuracy'])->name('forecast.accuracy');
        Route::get('insights/alerts', [AlertsController::class, 'index'])->name('alerts.index');
        Route::get('insights/forecast/consolidated', [FxInsightsController::class, 'consolidated'])->name('forecast.consolidated');
        Route::get('insights/fx/unrealised', [FxInsightsController::class, 'unrealised'])->name('fx.unrealised');
        Route::get('fx-overrides', [FxInsightsController::class, 'overrides'])->name('fx-overrides.index');
        Route::get('fx-rates', [FxRatesController::class, 'show'])->name('fx-rates');

        Route::group([], function (): void {
            Route::put('fx-overrides', [FxInsightsController::class, 'setOverride'])->name('fx-overrides.set');
            Route::delete('fx-overrides/{override}', [FxInsightsController::class, 'deleteOverride'])->name('fx-overrides.destroy');
            Route::patch('insights/alerts/{alert}', [AlertsController::class, 'update'])->name('alerts.update');
            Route::post('insights/alerts/scan', [AlertsController::class, 'scan'])->middleware('throttle:6,60')->name('alerts.scan');
        });
    });

    Route::middleware(['auth:sanctum', 'ip.allowlist', 'can:insights.fx.manage'])->prefix('admin/fx-rates')->name('admin.fx-rates.')->group(function (): void {
        Route::get('/', [FxRatesAdminController::class, 'index'])->name('index');
        Route::put('/', [FxRatesAdminController::class, 'upsert'])->name('upsert');
        Route::delete('{rate}', [FxRatesAdminController::class, 'destroy'])->name('destroy');
    });
});

// Admin pages (React/Inertia). The data comes from the API routes in this file.
Route::middleware(['web', 'auth', 'verified', RequirePassword::class, 'ip.allowlist', 'module:insights'])->group(function (): void {
    Route::get('admin/fx-rates', fn () => Inertia::render('admin/fx-rates'))->middleware('can:insights.fx.manage')->name('admin.fx-rates.edit');
});
