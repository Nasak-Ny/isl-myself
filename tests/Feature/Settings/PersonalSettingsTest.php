<?php

use App\Models\User;
use App\Models\UserPreference;
use App\Models\UserProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('an existing account uses its account name and default preferences without creating settings records', function () {
    $user = User::factory()->create(['name' => 'My Account Name']);

    $this->actingAs($user)->get(route('personal-profile.edit'))->assertOk()->assertSee('My Account Name');
    $this->get(route('preferences.edit'))->assertOk();

    Livewire::test('pages::settings.preferences')
        ->assertSet('timezone', 'Asia/Phnom_Penh')
        ->assertSet('measurement_system', 'metric')
        ->assertSet('time_format', '12h');

    expect($user->displayName())->toBe('My Account Name');
    $this->assertDatabaseMissing('user_profiles', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('user_preferences', ['user_id' => $user->id]);
});

test('Laravel PHP and Carbon default to Phnom Penh', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01T02:24:10Z'));

    expect(config('app.timezone'))->toBe('Asia/Phnom_Penh');
    expect(date_default_timezone_get())->toBe('Asia/Phnom_Penh');
    expect(now()->toIso8601String())->toBe('2026-12-01T09:24:10+07:00');
    expect(Carbon::now()->toIso8601String())->toBe('2026-12-01T09:24:10+07:00');
});

test('Eloquent writes and reads local timestamps and preserves the original creation time on update', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01T01:15:00Z'));

    $user = User::factory()->create();
    UserPreference::factory()->for($user)->create(['timezone' => 'Asia/Tokyo']);

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'created_at' => '2026-12-01 08:15:00',
        'updated_at' => '2026-12-01 08:15:00',
    ]);

    $this->travelTo(CarbonImmutable::parse('2026-12-01T02:24:10Z'));
    $user->update(['name' => 'Updated name']);

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'created_at' => '2026-12-01 08:15:00',
        'updated_at' => '2026-12-01 09:24:10',
    ]);
    $user->refresh();
    expect($user->updated_at->toIso8601String())->toBe('2026-12-01T09:24:10+07:00');
    expect($user->updated_at->setTimezone($user->preferences->timezone)->toIso8601String())->toBe('2026-12-01T11:24:10+09:00');
    expect($user->toArray())
        ->toHaveKey('created_at', '2026-12-01T01:15:00.000000Z')
        ->toHaveKey('updated_at', '2026-12-01T02:24:10.000000Z');
});

test('the database defaults an omitted timezone to Phnom Penh', function () {
    $user = User::factory()->create();

    DB::table('user_preferences')->insert(['user_id' => $user->id]);

    expect($user->preferences->timezone)->toBe('Asia/Phnom_Penh');
});

test('a user can create and update a private profile with either supported gender', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $profile = Livewire::test('pages::settings.personal-profile')
        ->set('display_name', 'Preferred Name')
        ->set('date_of_birth', '2001-03-03')
        ->set('gender', 'male')
        ->set('bio', 'A private biography')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('03 Mar, 2001');

    $this->assertDatabaseHas('user_profiles', [
        'user_id' => $user->id,
        'display_name' => 'Preferred Name',
        'date_of_birth' => '2001-03-03',
        'gender' => 'male',
        'bio' => 'A private biography',
    ]);

    $profile->set('gender', 'female')->call('save')->assertHasNoErrors();

    $this->assertDatabaseCount('user_profiles', 1);
    expect($user->refresh()->profile->gender)->toBe('female');
    expect($user->profile->toArray())->toHaveKey('date_of_birth', '2001-03-03');
    expect($user->displayName())->toBe('Preferred Name');
});

test('profile fields may be omitted or cleared including a saved gender', function () {
    $user = User::factory()->create(['name' => 'Account Fallback']);
    $this->actingAs($user);

    $emptyFields = ['display_name' => null, 'date_of_birth' => null, 'gender' => null, 'bio' => null];

    Livewire::test('pages::settings.personal-profile')->call('save')->assertHasNoErrors();
    $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id, ...$emptyFields]);

    $user->profile()->update(['display_name' => 'Old Name', 'date_of_birth' => '2000-01-01', 'gender' => 'male', 'bio' => 'Old bio']);
    $user->unsetRelation('profile');

    Livewire::test('pages::settings.personal-profile')
        ->set('display_name', '')
        ->set('date_of_birth', '')
        ->set('gender', '')
        ->set('bio', '')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDontSee('Saved date of birth:');

    $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id, ...$emptyFields]);
    expect($user->refresh()->displayName())->toBe('Account Fallback');
});

test('invalid profile values are rejected without creating a profile', function (string $field, string $value) {
    $this->travelTo(CarbonImmutable::parse('2026-03-03 08:00:00', 'UTC'));
    $user = User::factory()->create();

    $this->actingAs($user);
    Livewire::test('pages::settings.personal-profile')
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors([$field]);

    $this->assertDatabaseMissing('user_profiles', ['user_id' => $user->id]);
})->with([
    'unsupported gender' => ['gender', 'unsupported'],
    'noncanonical gender' => ['gender', 'Male'],
    'invalid calendar date' => ['date_of_birth', '2001-02-30'],
    'invalid date syntax' => ['date_of_birth', '03/03/2001'],
    'future birth date' => ['date_of_birth', '2026-03-04'],
    'display name too long' => ['display_name', str_repeat('a', 101)],
    'biography too long' => ['bio', str_repeat('a', 501)],
]);

test('preferences can be saved and later edits preserve the selected timezone', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::settings.preferences')
        ->set('timezone', 'Asia/Tokyo')
        ->set('measurement_system', 'imperial')
        ->set('time_format', '24h')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('editorBaseline.values', ['timezone' => 'Asia/Tokyo', 'measurement_system' => 'imperial', 'time_format' => '24h']);

    $this->assertDatabaseHas('user_preferences', [
        'user_id' => $user->id,
        'timezone' => 'Asia/Tokyo',
        'measurement_system' => 'imperial',
        'time_format' => '24h',
    ]);

    Livewire::test('pages::settings.preferences')
        ->assertSet('timezone', 'Asia/Tokyo')
        ->set('measurement_system', 'metric')
        ->set('time_format', '12h')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseCount('user_preferences', 1);
    $this->assertDatabaseHas('user_preferences', [
        'user_id' => $user->id,
        'timezone' => 'Asia/Tokyo',
        'measurement_system' => 'metric',
        'time_format' => '12h',
    ]);

    $phnomPenh = CarbonImmutable::parse('2026-03-03 23:30:00', 'Asia/Phnom_Penh');
    expect($user->refresh()->preferences->localDate($phnomPenh)->toIso8601String())->toBe('2026-03-04T00:00:00+09:00');
});

test('invalid preference values leave the saved preferences unchanged', function (string $field, string $value) {
    $user = User::factory()->create();
    $preferences = UserPreference::factory()->for($user)->create();

    $this->actingAs($user);
    Livewire::test('pages::settings.preferences')
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors([$field]);

    expect($preferences->fresh()->getAttribute($field))->toBe($preferences->getAttribute($field));
})->with([
    'unknown timezone' => ['timezone', 'Asia/Nowhere'],
    'numeric timezone offset' => ['timezone', '+07:00'],
    'unsupported measurement system' => ['measurement_system', 'other'],
    'unsupported time format' => ['time_format', '25h'],
]);

test('the preferences page uses the account language switcher and the profile displays a localized birth date', function () {
    $user = User::factory()->create(['locale' => 'en']);
    UserProfile::factory()->for($user)->create(['date_of_birth' => '2001-03-03']);

    $this->actingAs($user)->get(route('preferences.edit'))
        ->assertOk()
        ->assertSee(route('locale.update'));

    $this->from(route('preferences.edit'))->post(route('locale.update'), ['locale' => 'km'])
        ->assertRedirect(route('preferences.edit'));

    expect($user->refresh()->locale)->toBe('km');
    $this->get(route('preferences.edit'))->assertOk()->assertSeeHtml('<html lang="km"');
    $this->get(route('personal-profile.edit'))
        ->assertOk()
        ->assertSee('03 មីនា, 2001')
        ->assertSee('ប្រុស')
        ->assertSee('ស្រី');
    $this->assertDatabaseMissing('user_preferences', ['user_id' => $user->id]);
});

test('appearance remains a separate settings page with light dark and system choices', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('preferences.edit'))
        ->assertOk()
        ->assertSee(route('appearance.edit'))
        ->assertDontSee('Date format');

    $this->get(route('appearance.edit'))
        ->assertOk()
        ->assertSeeText('Light')
        ->assertSeeText('Dark')
        ->assertSeeText('System');

    $this->assertDatabaseMissing('user_preferences', ['user_id' => $user->id]);
});

test('guests are redirected from personal settings pages and cannot mount the Livewire forms', function (string $route, string $component) {
    $this->get(route($route))->assertRedirect(route('login'));
    Livewire::test($component)->assertForbidden();
})->with([
    'personal profile' => ['personal-profile.edit', 'pages::settings.personal-profile'],
    'preferences' => ['preferences.edit', 'pages::settings.preferences'],
]);

test('unverified accounts may use personal settings locally but not in production', function (string $route, string $component) {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);

    app()->detectEnvironment(fn (): string => 'production');
    $this->get(route($route))->assertRedirect(route('verification.notice'));
    Livewire::test($component)->assertForbidden();

    app()->detectEnvironment(fn (): string => 'local');
    $this->get(route($route))->assertOk();
    Livewire::test($component)->call('save')->assertHasNoErrors();
    expect($user->fresh()->email_verified_at)->toBeNull();
})->with([
    'personal profile' => ['personal-profile.edit', 'pages::settings.personal-profile'],
    'preferences' => ['preferences.edit', 'pages::settings.preferences'],
]);

test('a settings snapshot cannot be used to save after switching accounts', function (string $route, string $component, string $model, string $field, string $original, string $otherValue, string $changed) {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $ownerRecord = $model::factory()->for($owner)->create([$field => $original]);
    $otherRecord = $model::factory()->for($otherUser)->create([$field => $otherValue]);

    $page = $this->actingAs($owner)->get(route($route))->assertOk();
    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    expect($matches)->toHaveCount(2);

    $this->actingAs($otherUser);
    Livewire::test($component)->assertSet($field, $otherValue);

    $this->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'),
            'updates' => [$field => $changed],
            'calls' => [['path' => '', 'method' => 'save', 'params' => []]],
        ]],
    ], ['X-Livewire' => 'true'])->assertForbidden();

    expect($ownerRecord->fresh()->getAttribute($field))->toBe($original);
    expect($otherRecord->fresh()->getAttribute($field))->toBe($otherValue);
})->with([
    'personal profile' => ['personal-profile.edit', 'pages::settings.personal-profile', UserProfile::class, 'bio', 'Private only to its owner', 'Other biography', 'Attempted edit'],
    'preferences' => ['preferences.edit', 'pages::settings.preferences', UserPreference::class, 'timezone', 'Asia/Phnom_Penh', 'UTC', 'Europe/London'],
]);

test('each personal settings table permits only one record per account', function (string $model) {
    $user = User::factory()->create();
    $model::factory()->for($user)->create();

    expect(fn () => $model::factory()->for($user)->create())->toThrow(UniqueConstraintViolationException::class);
})->with([UserProfile::class, UserPreference::class]);
