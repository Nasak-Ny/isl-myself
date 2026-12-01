<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use App\Http\Middleware\EnsureOnboardingCompleted;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::post('locale', LocaleController::class)->name('locale.update');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('onboarding', 'pages::onboarding')->name('onboarding.index');
    Route::get('dashboard', DashboardController::class)->middleware(EnsureOnboardingCompleted::class)->name('dashboard');
    Route::view('fitness', 'fitness.index')
        ->middleware([EnsureOnboardingCompleted::class, 'can:access-fitness'])
        ->name('fitness.index');
});

require __DIR__.'/settings.php';
