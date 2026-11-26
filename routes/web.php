<?php

use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\PixelforgeWebhookController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');
Route::post('/webhooks/pixelforge', PixelforgeWebhookController::class)->name('webhooks.pixelforge');
Route::middleware(['auth:sanctum', config('jetstream.auth_session')])->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::resource('admin/users', AdminUserController::class)
        ->except('show')->names('admin.users')->middleware('can:manage-users');
    Route::resource('generations', GenerationController::class)->only(['index', 'create', 'store']);
    Route::post('/generations/quote', [GenerationController::class, 'quote'])->middleware('throttle:30,1')->name('generations.quote');
    Route::post('/generations/{generation}/retry', [GenerationController::class, 'retry'])->middleware('throttle:5,1')->name('generations.retry');
    Route::get('/usage', [LedgerController::class, 'index'])->name('usage.index');
    Route::post('/credits', [LedgerController::class, 'store'])->middleware('throttle:10,1')->name('credits.store');
});
