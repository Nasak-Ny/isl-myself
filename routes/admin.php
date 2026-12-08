<?php

use App\Http\Controllers\AdminOverviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'can:access-admin', 'cache.headers:private;no_store'])
    ->group(function (): void {
        Route::get('/', AdminOverviewController::class)->middleware('password.confirm')->name('index');
        Route::livewire('users', 'pages::admin.users')->middleware(['can:manage-users', 'password.confirm'])->name('users.index');
        Route::middleware(['can:manage-shared-catalogs', 'password.confirm'])->group(function (): void {
            Route::livewire('exercises', 'pages::admin.catalog')->defaults('catalogKey', 'exercises')->name('exercises.index');
            Route::livewire('foods', 'pages::admin.catalog')->defaults('catalogKey', 'foods')->name('foods.index');
            Route::livewire('servings', 'pages::admin.catalog')->defaults('catalogKey', 'servings')->name('servings.index');
        });
    });
