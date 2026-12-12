<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\ProfitReportController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\GenerationEstimateController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', 'dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('dashboard', 'generations/create')->name('dashboard');

    Route::get('generations/estimate', GenerationEstimateController::class)
        ->middleware('throttle:estimates')
        ->name('generations.estimate');

    Route::resource('generations', GenerationController::class)
        ->only(['index', 'create', 'store'])
        ->middlewareFor('store', 'throttle:generations');

    Route::resource('credits', CreditController::class)
        ->only(['index', 'store'])
        ->middlewareFor('store', 'throttle:credits');

    Route::prefix('admin')
        ->name('admin.')
        ->middleware('can:view-admin-report')
        ->group(function () {
            Route::get('profit-report', ProfitReportController::class)->name('profit-report');
        });
});

require __DIR__.'/settings.php';
