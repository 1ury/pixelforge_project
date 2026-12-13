<?php

use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\GenerationController;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'generations.index' : 'login'))->name('home');

Route::middleware(['auth'])->group(function () {

    Route::get('generate', [GenerationController::class, 'index'])->name('generations.index');
    Route::post('generations', [GenerationController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('generations.store');
    Route::post('generations/{generation}/retry', [GenerationController::class, 'retry'])
        ->middleware('throttle:20,1')
        ->name('generations.retry');

    Route::post('credits', [CreditController::class, 'store'])->name('credits.store');

    Route::get('admin/report', ReportController::class)
        ->middleware(EnsureUserIsAdmin::class)
        ->name('admin.report');
});

require __DIR__.'/settings.php';
