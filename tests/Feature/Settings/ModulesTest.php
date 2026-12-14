<?php

use App\Models\User;
use App\Models\UserFeaturePreference;
use App\Support\FeatureRegistry;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('my modules is linked from settings and renders the workspace and child preferences in either language', function (string $locale, string $title, string $status, string $workouts) {
    $user = User::factory()->create(['locale' => $locale]);
    $this->actingAs($user);

    $this->get(route('preferences.edit'))->assertOk()->assertSee(route('modules.edit'));
    $this->get(route('modules.edit'))->assertOk()
        ->assertSeeHtml('<html lang="'.$locale.'"')
        ->assertSeeText([$title, $status, $workouts])
        ->assertSeeHtml(['data-module-toggle="health_fitness"', 'data-workspace-domain-navigation'])
        ->assertDontSeeHtml('wire:submit="save"');

    Livewire::test('pages::settings.modules')
        ->assertSet('visibility.fitness_profile', true)->assertSet('visibility.fitness_goals', true)
        ->assertSet('visibility.fitness_phases', true)->assertSet('visibility.body_progress', true)
        ->assertSet('visibility.workouts', true)->assertSet('visibility.cardio', false)
        ->call('saveVisibility', FeatureRegistry::HEALTH_FITNESS, false)->assertReturned(true)
        ->assertSet('visibility.health_fitness', false)->assertDispatchedTo('workspace-sidebar-domains', 'module-visibility-saved');
})->with([
    'English' => ['en', 'My Modules', 'Manage your fitness profile, goals, phases, and body measurements.', 'Strength training'],
    'Khmer' => ['km', 'ម៉ូឌុលរបស់ខ្ញុំ', 'គ្រប់គ្រងប្រវត្តិរូប គោលដៅ ដំណាក់កាលកាយសម្បទា និងរង្វាស់រាងកាយ។', 'ហាត់កម្លាំង'],
]);

test('the rendered switch exposes valid Alpine expressions for saving and restoring its value', function () {
    $user = User::factory()->onboarded()->create();
    $response = $this->actingAs($user)->get(route('modules.edit'))->assertOk();
    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    $switch = $document->querySelector('[data-module-toggle="cardio"]');

    expect($switch->getAttribute('x-on:change'))->toBe('change($el.dataset.moduleToggle, $el.checked)')
        ->and($switch->getAttribute('x-effect'))->toBe('syncSwitch($el, $el.dataset.moduleToggle)')
        ->and($switch->getAttribute('x-bind:aria-busy'))->toBe('saving[$el.dataset.moduleToggle] || null');
});

test('a user can hide and restore their workspace without changing another account', function () {
    $user = User::factory()->create(['onboarding_step' => 3]);
    $other = UserFeaturePreference::factory()->create();
    $page = Livewire::actingAs($user)->test('pages::settings.modules')->assertSet('visibility.health_fitness', true);

    $page->call('saveVisibility', FeatureRegistry::HEALTH_FITNESS, false)->assertReturned(true)
        ->call('saveVisibility', FeatureRegistry::HEALTH_FITNESS, false)->assertReturned(true);

    $this->assertDatabaseHas('user_feature_preferences', [
        'user_id' => $user->id, 'feature_key' => FeatureRegistry::HEALTH_FITNESS, 'is_enabled' => false,
    ]);
    $this->assertDatabaseCount('user_feature_preferences', 2);

    Livewire::test('pages::settings.modules')->assertSet('visibility.health_fitness', false)
        ->call('saveVisibility', FeatureRegistry::HEALTH_FITNESS, true)->assertReturned(true);

    $this->assertDatabaseMissing('user_feature_preferences', ['user_id' => $user->id]);
    expect($other->refresh()->is_enabled)->toBeFalse();
    expect($user->refresh()->onboarding_step)->toBe(3);
    expect($user->hasCompletedOnboarding())->toBeFalse();
});

test('invalid visibility input leaves the saved override intact', function () {
    $preference = UserFeaturePreference::factory()->create();

    Livewire::actingAs($preference->user)->test('pages::settings.modules')
        ->call('saveVisibility', FeatureRegistry::HEALTH_FITNESS, 'true')->assertReturned(false)
        ->call('saveVisibility', 'unknown_module', true)->assertReturned(false)
        ->assertSet('visibility.health_fitness', false)->assertNotDispatched('module-visibility-saved');

    expect($preference->refresh()->is_enabled)->toBeFalse();
    $this->assertDatabaseCount('user_feature_preferences', 1);
});

test('a failed write keeps the persisted switch value and skips the sidebar refresh', function () {
    $user = User::factory()->onboarded()->create();
    DB::unprepared("CREATE TEMP TRIGGER reject_cardio_preference BEFORE INSERT ON user_feature_preferences
        WHEN NEW.feature_key = 'cardio' BEGIN SELECT RAISE(ABORT, 'Test write failure'); END");

    Livewire::actingAs($user)->test('pages::settings.modules')
        ->call('saveVisibility', FeatureRegistry::CARDIO, true)->assertReturned(false)
        ->assertSet('visibility.cardio', false)->assertNotDispatched('module-visibility-saved')
        ->call('saveVisibility', FeatureRegistry::WORKOUTS, false)->assertReturned(true)
        ->assertSet('visibility.workouts', false)->assertDispatchedTo('workspace-sidebar-domains', 'module-visibility-saved');

    $this->assertDatabaseMissing('user_feature_preferences', ['user_id' => $user->id, 'feature_key' => FeatureRegistry::CARDIO]);
    $this->assertDatabaseHas('user_feature_preferences', ['user_id' => $user->id, 'feature_key' => FeatureRegistry::WORKOUTS, 'is_enabled' => false]);
});

test('the mounted sidebar refreshes from saved preferences and preserves hierarchy and workout grouping', function () {
    $user = User::factory()->onboarded()->create();
    $strengthLink = 'href="'.route('fitness.workouts').'"';
    $cardioLink = 'href="'.route('fitness.workouts.cardio').'"';
    $overviewLink = 'href="'.route('fitness.workouts.overview').'"';
    $fitnessLink = 'href="'.route('fitness.index').'"';
    $journalLink = 'href="'.route('journal.index').'"';
    $page = Livewire::actingAs($user)->test('pages::settings.modules');
    $sidebar = Livewire::test('workspace-sidebar-domains')
        ->assertSeeHtml([$strengthLink, $overviewLink, $journalLink])->assertDontSeeHtml($cardioLink);
    $oldPage = Livewire::test('pages::settings.modules')->assertSet('visibility.cardio', false);

    $page->call('saveVisibility', FeatureRegistry::CARDIO, true)->assertReturned(true)
        ->assertDispatchedTo('workspace-sidebar-domains', 'module-visibility-saved');
    $sidebar->dispatch('module-visibility-saved')->assertSeeHtml([$strengthLink, $cardioLink, $overviewLink, 'data-workouts-navigation']);

    $oldPage->call('saveVisibility', FeatureRegistry::WORKOUTS, false)->assertReturned(true)
        ->assertDispatchedTo('workspace-sidebar-domains', 'module-visibility-saved');
    $sidebar->dispatch('module-visibility-saved')->assertSeeHtml([$cardioLink, $overviewLink])->assertDontSeeHtml($strengthLink);

    $page->call('saveVisibility', FeatureRegistry::HEALTH_FITNESS, false)->assertReturned(true);
    $sidebar->dispatch('module-visibility-saved')->assertSeeHtml($journalLink)
        ->assertDontSeeHtml([$fitnessLink, $overviewLink, $strengthLink, $cardioLink, 'data-workouts-navigation']);

    $oldPage->call('saveVisibility', FeatureRegistry::DAILY_JOURNAL, false)->assertReturned(true);
    $page->call('saveVisibility', FeatureRegistry::HEALTH_FITNESS, true)->assertReturned(true);
    $sidebar->dispatch('module-visibility-saved')->assertSeeHtml([$fitnessLink, $cardioLink, $overviewLink])
        ->assertDontSeeHtml([$strengthLink, $journalLink]);

    $page->call('saveVisibility', FeatureRegistry::CARDIO, false)->assertReturned(true);
    $sidebar->dispatch('module-visibility-saved')->assertDontSeeHtml([$strengthLink, $cardioLink, $overviewLink, 'data-workouts-navigation']);
});

test('guests cannot open my modules or mount its Livewire page', function () {
    $this->get(route('modules.edit'))->assertRedirect(route('login'));
    Livewire::test('pages::settings.modules')->assertForbidden();
    Livewire::test('workspace-sidebar-domains')->assertForbidden();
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
    Livewire::test('pages::settings.modules')->call('saveVisibility', FeatureRegistry::HEALTH_FITNESS, false)->assertReturned(true);

    expect($user->refresh()->email_verified_at)->toBeNull();
    $this->assertDatabaseHas('user_feature_preferences', ['user_id' => $user->id, 'is_enabled' => false]);
});

test('an open modules page cannot save if the account loses verification in production', function () {
    $user = User::factory()->create();
    app()->detectEnvironment(fn (): string => 'production');
    $page = Livewire::actingAs($user)->test('pages::settings.modules');

    $user->forceFill(['email_verified_at' => null])->save();
    $page->call('saveVisibility', FeatureRegistry::HEALTH_FITNESS, false)->assertForbidden();

    $this->assertDatabaseEmpty('user_feature_preferences');
});

test('an open modules page cannot write after the authenticated account changes', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $page = $this->actingAs($owner)->get(route('modules.edit'))->assertOk();
    $document = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR, 'UTF-8');
    $snapshots = [];
    foreach ($document->getElementsByTagName('section') as $section) {
        if ($section->hasAttribute('wire:snapshot')) {
            $snapshot = $section->getAttribute('wire:snapshot');
            $snapshots[json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR)['memo']['name']] = $snapshot;
        }
    }

    $this->actingAs($other)->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => $snapshots['pages::settings.modules'],
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'saveVisibility', 'params' => [FeatureRegistry::HEALTH_FITNESS, false]]],
        ]],
    ], ['X-Livewire' => 'true'])->assertForbidden();

    $this->assertDatabaseEmpty('user_feature_preferences');
});
