<?php

use App\Http\Controllers\AccountEligibilityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FitnessWorkspaceController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ProgressPhotoController;
use App\Http\Controllers\WorkoutOverviewController;
use App\Http\Middleware\EnsureEligibilityAcknowledged;
use App\Http\Middleware\EnsureOnboardingCompleted;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::view('privacy', 'pages.policy', ['policy' => 'privacy'])->name('policy.privacy');
Route::view('terms', 'pages.policy', ['policy' => 'terms'])->name('policy.terms');
Route::view('account/suspended', 'account-suspended')->name('account.suspended');
Route::post('locale', LocaleController::class)->name('locale.update');

Route::middleware(['auth', 'cache.headers:private;no_store'])->group(function () {
    Route::view('account/eligibility', 'pages.account-eligibility')->name('eligibility.show');
    Route::post('account/eligibility', [AccountEligibilityController::class, 'store'])->name('eligibility.store');
});

Route::middleware(['auth', 'verified', EnsureEligibilityAcknowledged::class])->group(function () {
    Route::livewire('onboarding', 'pages::onboarding')->name('onboarding.index');
    Route::get('dashboard', DashboardController::class)->middleware(EnsureOnboardingCompleted::class)->name('dashboard');

    Route::middleware([EnsureOnboardingCompleted::class, 'can:access-journal'])->group(function () {
        Route::livewire('journal', 'pages::journal.index')->name('journal.index');
        Route::livewire('journal/history', 'pages::journal.history')->name('journal.history');
    });

    Route::middleware([EnsureOnboardingCompleted::class, 'can:access-habits'])->group(function () {
        Route::livewire('habits', 'pages::habit-checklist')->name('habits.index');
        Route::livewire('habits/manage', 'pages::habits')->name('habits.manage');
        Route::livewire('habits/history', 'pages::habit-history')->name('habits.history');
        Route::livewire('habits/analytics', 'pages::habit-analytics')->name('habits.analytics');
    });

    Route::middleware([EnsureOnboardingCompleted::class, 'can:access-fitness'])->group(function () {
        Route::get('fitness', FitnessWorkspaceController::class)->name('fitness.index');
        Route::livewire('fitness/profile', 'pages::fitness.profile')->name('fitness.profile');
        Route::livewire('fitness/goals', 'pages::fitness.goals')->name('fitness.goals');
        Route::livewire('fitness/phases', 'pages::fitness.phases')->name('fitness.phases');
        Route::livewire('fitness/recovery', 'pages::fitness.recovery')->name('fitness.recovery');
        Route::livewire('fitness/recovery/history', 'pages::fitness.recovery-history')->name('fitness.recovery.history');
        Route::livewire('fitness/recovery/analytics', 'pages::fitness.recovery-analytics')->name('fitness.recovery.analytics');
        Route::livewire('fitness/supplements', 'pages::fitness.supplement-checklist')->name('fitness.supplements');
        Route::livewire('fitness/supplements/manage', 'pages::fitness.supplements')->name('fitness.supplements.manage');
        Route::livewire('fitness/supplements/history', 'pages::fitness.supplement-history')->name('fitness.supplements.history');
        Route::livewire('fitness/supplements/analytics', 'pages::fitness.supplement-analytics')->name('fitness.supplements.analytics');
        Route::livewire('fitness/body-progress', 'pages::fitness.body-progress')->name('fitness.body-progress');
        Route::livewire('fitness/body-progress/history', 'pages::fitness.measurement-history')->name('fitness.body-progress.history');
        Route::livewire('fitness/body-progress/analytics', 'pages::fitness.progress-analytics')->name('fitness.body-progress.analytics');
        Route::livewire('fitness/body-progress/photos', 'pages::fitness.progress-photos')
            ->middleware('cache.headers:private;no_store')->name('fitness.body-progress.photos.index');
        Route::livewire('fitness/body-progress/photos/compare', 'pages::fitness.progress-photo-comparison')
            ->middleware('cache.headers:private;no_store')->name('fitness.body-progress.photos.compare');
        Route::get('fitness/body-progress/photos/{photo}/{variant}', [ProgressPhotoController::class, 'show'])
            ->whereNumber('photo')->whereIn('variant', ['image', 'thumbnail'])->name('fitness.body-progress.photos.show');
        Route::get('fitness/body-progress/photos/{photo}/download', [ProgressPhotoController::class, 'download'])
            ->whereNumber('photo')->name('fitness.body-progress.photos.download');
        Route::post('fitness/body-progress/photos', [ProgressPhotoController::class, 'store'])->name('fitness.body-progress.photos.store');
        Route::livewire('fitness/exercises', 'pages::fitness.exercises')->name('fitness.exercises');
        Route::livewire('fitness/foods', 'pages::fitness.foods')->name('fitness.foods');
        Route::livewire('fitness/foods/recipes', 'pages::fitness.recipes')->name('fitness.foods.recipes');
        Route::livewire('fitness/foods/recipes/{recipeId}', 'pages::fitness.recipe')->whereNumber('recipeId')->name('fitness.foods.recipes.show');
        Route::livewire('fitness/nutrition', 'pages::fitness.nutrition')->name('fitness.nutrition');
        Route::livewire('fitness/nutrition/templates', 'pages::fitness.meal-templates')->name('fitness.nutrition.templates');
        Route::livewire('fitness/nutrition/templates/{templateId}', 'pages::fitness.meal-template')->whereNumber('templateId')->name('fitness.nutrition.templates.show');
        Route::livewire('fitness/nutrition/history', 'pages::fitness.food-history')->name('fitness.nutrition.history');
        Route::livewire('fitness/nutrition/targets', 'pages::fitness.nutrition-targets')->name('fitness.nutrition.targets');
        Route::livewire('fitness/nutrition/analytics', 'pages::fitness.nutrition-analytics')->name('fitness.nutrition.analytics');
        Route::livewire('fitness/foods/{food}/servings', 'pages::fitness.food-servings')->whereNumber('food')->name('fitness.foods.servings');
        Route::livewire('fitness/programs', 'pages::fitness.programs')->name('fitness.programs');
        Route::livewire('fitness/programs/{program}', 'pages::fitness.program-builder')->whereNumber('program')->name('fitness.programs.show');
        Route::livewire('fitness/workouts', 'pages::fitness.workouts')->name('fitness.workouts');
        Route::get('fitness/workouts/overview', WorkoutOverviewController::class)->name('fitness.workouts.overview');
        Route::livewire('fitness/workouts/cardio', 'pages::fitness.cardio')->name('fitness.workouts.cardio');
        Route::livewire('fitness/workouts/cardio/history', 'pages::fitness.cardio-history')->name('fitness.workouts.cardio.history');
        Route::livewire('fitness/workouts/cardio/analytics', 'pages::fitness.cardio-analytics')->name('fitness.workouts.cardio.analytics');
        Route::livewire('fitness/workouts/history', 'pages::fitness.workout-history')->name('fitness.workouts.history');
        Route::livewire('fitness/workouts/progression', 'pages::fitness.workout-progression')->name('fitness.workouts.progression');
        Route::livewire('fitness/workouts/records', 'pages::fitness.personal-records')->name('fitness.workouts.records');
        Route::livewire('fitness/workouts/analytics', 'pages::fitness.workout-analytics')->name('fitness.workouts.analytics');
        Route::livewire('fitness/workouts/exercises/{exercise}/history', 'pages::fitness.exercise-history')->whereNumber('exercise')->name('fitness.workouts.exercises.history');
        Route::livewire('fitness/workouts/{session}', 'pages::fitness.workout-session')->whereNumber('session')->name('fitness.workouts.show');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
