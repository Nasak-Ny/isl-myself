<?php

use App\Http\Controllers\AdminOverviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'can:access-admin', 'password.confirm', 'cache.headers:private;no_store'])
    ->group(function (): void {
        Route::get('/', AdminOverviewController::class)->name('index');
    });
