<?php

use App\Models\User;
use App\Models\UserFeaturePreference;
use App\Support\FeatureRegistry;
use Livewire\Livewire;

test('my modules is linked from settings and renders the workspace and child preferences in either language', function (string $locale, string $title, string $status, string $saved, string $workouts) {
    $user = User::factory()->create(['locale' => $locale]);
    $this->actingAs($user);

    $this->get(route('preferences.edit'))->assertOk()->assertSee(route('modules.edit'));
    $this->get(route('modules.edit'))->assertOk()
        ->assertSeeHtml('<html lang="'.$locale.'"')
        ->assertSeeText($title)
        ->assertSeeText($status)
        ->assertSeeText($workouts);

    Livewire::test('pages::settings.modules')
        ->assertSet('showFitnessProfile', true)
        ->assertSet('showFitnessGoals', true)
        ->assertSet('showFitnessPhases', true)
        ->assertSet('showBodyProgress', true)
        ->assertSet('showWorkouts', true)
        ->set('showHealthFitness', false)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', slots: ['text' => $saved]);
})->with([
    'English' => ['en', 'My Modules', 'Manage your fitness profile, goals, phases, and body measurements.', 'Module preferences saved.', 'Strength training'],
    'Khmer' => ['km', 'ម៉ូឌុលរបស់ខ្ញុំ', 'គ្រប់គ្រងប្រវត្តិរូប គោលដៅ ដំណាក់កាលកាយសម្បទា និងរង្វាស់រាងកាយ។', 'បានរក្សាទុកចំណូលចិត្តម៉ូឌុល។', 'ហាត់កម្លាំង'],
]);

test('a user can hide and restore their workspace without changing another account', function () {
    $user = User::factory()->create(['onboarding_step' => 3]);
    $other = UserFeaturePreference::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::settings.modules')
        ->assertSet('showHealthFitness', true)
        ->set('showHealthFitness', false)
        ->call('save')->assertHasNoErrors()
        ->call('save')->assertHasNoErrors();

    $this->assertDatabaseHas('user_feature_preferences', [
        'user_id' => $user->id,
        'feature_key' => FeatureRegistry::HEALTH_FITNESS,
        'is_enabled' => false,
    ]);
    $this->assertDatabaseCount('user_feature_preferences', 2);

    Livewire::test('pages::settings.modules')
        ->assertSet('showHealthFitness', false)
        ->set('showHealthFitness', true)
        ->call('save')->assertHasNoErrors();

    $this->assertDatabaseMissing('user_feature_preferences', ['user_id' => $user->id]);
    expect($other->refresh()->is_enabled)->toBeFalse();
    expect($user->refresh()->onboarding_step)->toBe(3);
    expect($user->hasCompletedOnboarding())->toBeFalse();
});

test('invalid workspace visibility input leaves the saved override intact', function () {
    $preference = UserFeaturePreference::factory()->create();
    $this->actingAs($preference->user);

    Livewire::test('pages::settings.modules')
        ->set('showHealthFitness', 'true')
        ->call('save')
        ->assertHasErrors(['showHealthFitness' => 'boolean']);

    expect($preference->refresh()->is_enabled)->toBeFalse();
});

test('guests cannot open my modules or mount its Livewire page', function () {
    $this->get(route('modules.edit'))->assertRedirect(route('login'));
    Livewire::test('pages::settings.modules')->assertForbidden();
});

test('unverified accounts can manage modules only in the local environment', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);

    app()->detectEnvironment(fn (): string => 'production');
    $this->get(route('modules.edit'))->assertRedirect(route('verification.notice'));
    Livewire::test('pages::settings.modules')->assertForbidden();
    $this->assertDatabaseEmpty('user_feature_preferences');

    app()->detectEnvironment(fn (): string => 'local');
    $this->get(route('modules.edit'))->assertOk();
    Livewire::test('pages::settings.modules')
        ->set('showHealthFitness', false)
        ->call('save')->assertHasNoErrors();

    expect($user->refresh()->email_verified_at)->toBeNull();
    $this->assertDatabaseHas('user_feature_preferences', ['user_id' => $user->id, 'is_enabled' => false]);
});

test('an open modules page cannot save if the account loses verification in production', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    app()->detectEnvironment(fn (): string => 'production');
    $page = Livewire::test('pages::settings.modules')->set('showHealthFitness', false);

    $user->forceFill(['email_verified_at' => null])->save();
    $page->call('save')->assertForbidden();

    $this->assertDatabaseEmpty('user_feature_preferences');
});

test('an open modules page cannot write after the authenticated account changes', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $page = $this->actingAs($owner)->get(route('modules.edit'))->assertOk();
    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    expect($matches)->toHaveCount(2);

    $this->actingAs($other)->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'),
            'updates' => ['showHealthFitness' => false],
            'calls' => [['path' => '', 'method' => 'save', 'params' => []]],
        ]],
    ], ['X-Livewire' => 'true'])->assertForbidden();

    $this->assertDatabaseEmpty('user_feature_preferences');
});
