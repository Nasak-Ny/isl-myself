<?php

use App\Http\Controllers\DeleteAccountController;
use App\Http\Controllers\ExportAccountDataController;
use App\Http\Middleware\EnsureEligibilityAcknowledged;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', 'pages::settings.profile')->name('profile.edit');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::middleware(EnsureEligibilityAcknowledged::class)->group(function () {
        Route::livewire('settings/personal-profile', 'pages::settings.personal-profile')->name('personal-profile.edit');
        Route::livewire('settings/preferences', 'pages::settings.preferences')->name('preferences.edit');
        Route::livewire('settings/modules', 'pages::settings.modules')->name('modules.edit');
    });
    Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');

    Route::livewire('settings/security', 'pages::settings.security')
        ->middleware([
            'password.confirm',
        ])
        ->name('security.edit');
});

Route::middleware(['auth', EnsureEmailIsVerified::class, 'cache.headers:private;no_store'])->group(function () {
    Route::view('settings/account-data', 'pages.settings.account-data')
        ->middleware('password.confirm')->name('account-data.edit');
    Route::post('settings/account-data/export', ExportAccountDataController::class)
        ->middleware(['password.confirm:account-data.edit', 'throttle:account-data-export'])->name('account-data.export');
    Route::post('settings/account-data/delete', DeleteAccountController::class)
        ->middleware(['password.confirm:account-data.edit', 'throttle:account-data-delete'])->name('account-data.delete');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
