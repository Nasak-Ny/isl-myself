<?php

use App\Models\User;
use App\Models\UserFeaturePreference;
use App\Models\UserPreference;
use App\Models\UserProfile;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('users who completed onboarding can visit the dashboard', function () {
    $user = User::factory()->onboarded()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('the workspace greets the user by display name and shows their local calendar date', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-30T16:30:00Z'));
    $user = User::factory()->onboarded()->create(['name' => 'Account Name']);
    UserProfile::factory()->for($user)->create(['display_name' => 'My Display Name']);
    UserPreference::factory()->for($user)->create(['timezone' => 'Asia/Tokyo']);

    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSeeText('Hello, My Display Name')
        ->assertDontSeeText('Hello, Account Name')
        ->assertSeeHtml('<time datetime="2026-12-01">01/12/2026</time>');
});

test('the default dashboard uses one feature preference query and shows working shortcuts and an honest domain status', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-30T16:30:00Z'));
    $user = User::factory()->onboarded()->create(['name' => 'Account Name']);
    DB::enableQueryLog();

    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSeeText('Hello, Account Name')
        ->assertSeeHtml('<time datetime="2026-11-30">30/11/2026</time>')
        ->assertSeeText('Health & Fitness')
        ->assertSeeText('Manage your fitness profile, goals, and phases. Body progress tracking is coming next.')
        ->assertSeeText('Open Health & Fitness')
        ->assertSeeHtml('href="'.route('fitness.index').'"')
        ->assertSeeText('Quick access')
        ->assertSee(route('personal-profile.edit'))
        ->assertSee(route('preferences.edit'))
        ->assertSee(route('modules.edit'))
        ->assertSee(route('profile.edit'))
        ->assertSee(route('appearance.edit'))
        ->assertSee(route('logout'))
        ->assertSeeHtml('aria-current="page"')
        ->assertDontSeeText('Calories')
        ->assertDontSeeText('Workout streak')
        ->assertDontSeeText('No life domains are visible');

    $featureQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'user_feature_preferences'));
    DB::disableQueryLog();
    expect($featureQueries)->toHaveCount(1);
    $this->assertDatabaseEmpty('user_feature_preferences');
});

test('hiding and restoring a domain updates both workspace surfaces without affecting another account', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    UserFeaturePreference::factory()->for($owner)->create(['feature_key' => 'retired_feature']);
    $this->actingAs($owner);

    Livewire::test('pages::settings.modules')->set('showHealthFitness', false)->call('save')->assertHasNoErrors();

    $this->get(route('dashboard'))->assertOk()
        ->assertDontSeeText('Health & Fitness')
        ->assertDontSeeText('Manage your fitness profile, goals, and phases. Body progress tracking is coming next.')
        ->assertDontSeeHtml('href="'.route('fitness.index').'"')
        ->assertSeeText('No life domains are visible')
        ->assertSee(route('modules.edit'))
        ->assertSee(route('profile.edit'));
    $this->get(route('preferences.edit'))->assertOk()->assertDontSeeText('Health & Fitness');
    $this->get(route('appearance.edit'))->assertOk()->assertSeeText('System');
    $this->assertDatabaseHas('user_feature_preferences', ['user_id' => $owner->id, 'feature_key' => FeatureRegistry::HEALTH_FITNESS, 'is_enabled' => false]);

    $this->actingAs($other)->get(route('dashboard'))->assertOk()->assertSeeHtml('href="'.route('fitness.index').'"');

    $this->actingAs($owner);
    Livewire::test('pages::settings.modules')->set('showHealthFitness', true)->call('save')->assertHasNoErrors();
    $this->get(route('dashboard'))->assertOk()->assertSeeHtml('href="'.route('fitness.index').'"')->assertDontSeeText('No life domains are visible');
    $this->get(route('preferences.edit'))->assertOk()->assertSeeText('Health & Fitness');
});

test('released module links require visibility, a working GET route, and authorization', function () {
    $user = User::factory()->onboarded()->create();
    Gate::define('open-test-module', fn (User $user): bool => true);
    Gate::define('open-restricted-test-module', fn (User $user): bool => false);

    Route::middleware(['web', 'auth', 'verified'])->group(function (): void {
        Route::get('/workspace-test/released', fn () => Blade::render('<x-layouts::app>Module destination</x-layouts::app>'))
            ->can('open-test-module')->name('workspace-test.released');
        Route::get('/workspace-test/restricted', fn () => 'Restricted')
            ->can('open-restricted-test-module')->name('workspace-test.restricted');
        Route::get('/workspace-test/{record}/detail', fn (string $record) => $record)->name('workspace-test.detail');
        Route::post('/workspace-test/store', fn () => 'Store')->name('workspace-test.store');
    });
    Route::getRoutes()->refreshNameLookups();

    $domain = FeatureRegistry::HEALTH_FITNESS;
    $module = ['description' => 'Test fixture', 'icon' => 'heart', 'available' => true, 'default_visible' => true, 'parent' => $domain, 'ability' => 'open-test-module'];
    config()->set('workspace.features', [
        ...config('workspace.features'),
        'test_released' => [...$module, 'name' => 'Released test module', 'route' => 'workspace-test.released'],
        'test_hidden' => [...$module, 'name' => 'Hidden test module', 'route' => 'workspace-test.released'],
        'test_unavailable' => [...$module, 'name' => 'Unavailable test module', 'route' => 'workspace-test.released', 'available' => false],
        'test_unknown' => [...$module, 'name' => 'Missing test destination', 'route' => 'workspace-test.missing'],
        'test_restricted' => [...$module, 'name' => 'Restricted test module', 'route' => 'workspace-test.restricted', 'ability' => 'open-restricted-test-module'],
        'test_detail' => [...$module, 'name' => 'Parameter-dependent test module', 'route' => 'workspace-test.detail'],
        'test_store' => [...$module, 'name' => 'Write-only test module', 'route' => 'workspace-test.store'],
        'test_no_ability' => [...$module, 'name' => 'Undeclared test module', 'route' => 'workspace-test.released', 'ability' => null],
    ]);
    UserFeaturePreference::factory()->for($user)->create(['feature_key' => 'test_hidden', 'is_enabled' => false]);

    $href = 'href="'.route('workspace-test.released').'"';
    $response = $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSeeText('Released test module')
        ->assertDontSeeText('Hidden test module')
        ->assertDontSeeText('Unavailable test module')
        ->assertDontSeeText('Missing test destination')
        ->assertDontSeeText('Restricted test module')
        ->assertDontSeeText('Parameter-dependent test module')
        ->assertDontSeeText('Write-only test module')
        ->assertDontSeeText('Undeclared test module');
    expect(substr_count($response->getContent(), $href))->toBe(2);
    $this->get(route('workspace-test.released'))->assertOk()->assertSeeHtml('aria-current="page"');
    $this->get(route('workspace-test.restricted'))->assertForbidden();

    app(FeatureRegistry::class)->setVisibility($user, $domain, false);

    $this->get(route('dashboard'))->assertOk()->assertDontSeeHtml($href);
    $this->get(route('workspace-test.released'))->assertOk();
});

test('the dashboard renders translated shell and empty state copy in Khmer', function () {
    $user = User::factory()->onboarded()->create(['name' => 'Account Name', 'locale' => 'km']);
    UserFeaturePreference::factory()->for($user)->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSeeHtml('<html lang="km"')
        ->assertSeeText('សួស្តី Account Name')
        ->assertSeeText('ទិដ្ឋភាពទូទៅ')
        ->assertSeeText('គ្មានផ្នែកនៃជីវិតកំពុងបង្ហាញទេ')
        ->assertSeeText('ចូលប្រើរហ័ស')
        ->assertSeeText('ម៉ូឌុលរបស់ខ្ញុំ');
});

test('completed unverified accounts can use the workspace locally without marking their email verified', function () {
    $user = User::factory()->onboarded()->unverified()->create();
    app()->detectEnvironment(fn (): string => 'local');

    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSeeText('Health & Fitness')
        ->assertSee(route('modules.edit'));

    expect($user->refresh()->email_verified_at)->toBeNull();
});
