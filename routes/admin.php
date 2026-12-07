<?php

use App\Http\Controllers\AdminOverviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'can:access-admin', 'cache.headers:private;no_store'])
    ->group(function (): void {
        Route::get('/', AdminOverviewController::class)->middleware('password.confirm')->name('index');
        Route::livewire('users', 'pages::admin.users')->middleware(['can:manage-users', 'password.confirm'])->name('users.index');
    });
