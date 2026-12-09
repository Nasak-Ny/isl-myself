<?php

use App\Models\User;
use App\Models\UserPreference;
use App\Models\UserProfile;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('guests cannot access onboarding or mount the wizard directly', function () {
    $this->get(route('onboarding.index'))->assertRedirect(route('login'));
    Livewire::test('pages::onboarding')->assertForbidden();
});

test('new and existing incomplete accounts enter the wizard from the dashboard', function () {
    $newUser = User::factory()->create();
    $existing = User::factory()->create(['onboarding_step' => 3]);

    $this->actingAs($newUser)->get(route('dashboard'))->assertRedirect(route('onboarding.index'));
    $this->get(route('onboarding.index'))->assertOk()->assertSee('Step 1 of 7');

    $this->actingAs($existing)->get(route('dashboard'))->assertRedirect(route('onboarding.index'));
    $this->get(route('onboarding.index'))->assertOk()->assertSee('Step 3 of 7');
    $this->get(route('profile.edit'))->assertOk();
    $this->get(route('preferences.edit'))->assertOk();
});

test('completed accounts do not loop between the dashboard and onboarding', function () {
    $this->actingAs(User::factory()->onboarded()->create());

    $this->get(route('onboarding.index'))->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertOk();
});

test('steps advance and backtracking reloads saved information after a new sign-in', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->call('continueSetup')->assertSet('step', 2)
        ->set('display_name', 'Saved name')
        ->call('continueSetup')->assertSet('step', 3)
        ->set('timezone', 'Invalid/Unsaved')
        ->call('back')->assertSet('step', 2)->assertSet('display_name', 'Saved name');

    $this->assertDatabaseHas('users', ['id' => $user->id, 'onboarding_step' => 2]);
    $this->assertDatabaseMissing('user_preferences', ['user_id' => $user->id]);

    $this->post(route('logout'))->assertRedirect(route('home'));
    $this->assertGuest();
    $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
    $this->get(route('dashboard'))->assertRedirect(route('onboarding.index'));
    $this->get(route('onboarding.index'))->assertOk()->assertSee('Step 2 of 7')->assertSee('Saved name');
});

test('the optional profile accepts either supported gender or an unset value and preserves biography', function (?string $gender) {
    $user = User::factory()->create(['onboarding_step' => 2]);
    UserProfile::factory()->for($user)->create(['display_name' => 'Existing', 'gender' => 'female', 'bio' => 'Keep this']);
    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->assertSet('display_name', 'Existing')
        ->set('display_name', 'Preferred')
        ->set('date_of_birth', '2001-03-03')
        ->set('gender', $gender)
        ->call('continueSetup')->assertHasNoErrors()->assertSet('step', 3)
        ->call('back')->assertSee('03 Mar, 2001');

    $this->assertDatabaseHas('user_profiles', [
        'user_id' => $user->id,
        'display_name' => 'Preferred',
        'date_of_birth' => '2001-03-03',
        'gender' => $gender,
        'bio' => 'Keep this',
    ]);
    $this->assertDatabaseCount('user_profiles', 1);
})->with([
    'male' => ['male'],
    'female' => ['female'],
    'unset' => [null],
]);

test('invalid values cannot save onboarding answers or advance the step', function (int $step, string $field, string $value) {
    $user = User::factory()->create(['onboarding_step' => $step]);
    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set($field, $value)
        ->call('continueSetup')->assertHasErrors([$field])->assertSet('step', $step);

    expect($user->fresh()->onboarding_step)->toBe($step);
    $this->assertDatabaseMissing('user_profiles', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('user_preferences', ['user_id' => $user->id]);
})->with([
    'unsupported gender' => [2, 'gender', 'other'],
    'invalid date' => [2, 'date_of_birth', '2001-02-30'],
    'future birth date' => [2, 'date_of_birth', '2099-01-01'],
    'invalid timezone' => [3, 'timezone', 'Asia/Nowhere'],
    'invalid units' => [3, 'measurement_system', 'other'],
    'invalid time display' => [3, 'time_format', '25h'],
]);

test('saved preferences are prefilled and the summary displays the saved choices', function () {
    $user = User::factory()->create(['name' => 'Account Fallback', 'onboarding_step' => 3]);
    UserPreference::factory()->for($user)->create(['timezone' => 'UTC', 'time_format' => '24h']);
    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->assertSet('timezone', 'UTC')
        ->assertSet('time_format', '24h')
        ->set('measurement_system', 'imperial')
        ->call('continueSetup')->assertSet('step', 5)
        ->call('skipStep')->call('skipStep')->call('skipStep')->assertSet('step', 4)
        ->assertSee('Welcome, Account Fallback')
        ->assertSee('UTC')
        ->assertSee('Imperial (lb, ft, in, mi)')
        ->assertSee('24-hour (18:30)');

    $this->assertDatabaseHas('user_preferences', ['user_id' => $user->id, 'timezone' => 'UTC', 'measurement_system' => 'imperial', 'time_format' => '24h']);
    $this->assertDatabaseCount('user_preferences', 1);
    expect($user->fresh()->onboarding_completed_at)->toBeNull();
});

test('skipping optional steps discards invalid drafts and preserves saved values and effective defaults', function () {
    $user = User::factory()->create(['onboarding_step' => 2]);
    UserProfile::factory()->for($user)->create(['display_name' => 'Already saved', 'gender' => 'male']);
    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('gender', 'unsupported')
        ->call('skipStep')->assertSet('step', 3)
        ->assertSet('timezone', 'Asia/Phnom_Penh')
        ->set('timezone', 'Invalid/Unsaved')
        ->call('skipStep')->assertSet('step', 5)
        ->call('skipStep')->call('skipStep')->call('skipStep')->assertSet('step', 4)
        ->assertSee('Welcome, Already saved')
        ->assertSee('Asia/Phnom_Penh')
        ->assertSee('Metric (kg, cm, km)')
        ->assertSee('12-hour (6:30 PM)');

    $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id, 'display_name' => 'Already saved', 'gender' => 'male']);
    $this->assertDatabaseMissing('user_preferences', ['user_id' => $user->id]);
    expect($user->fresh()->onboarding_completed_at)->toBeNull();
});

test('skip setup finishes without creating any personal settings records', function () {
    $user = User::factory()->create(['onboarding_step' => 2]);
    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('date_of_birth', 'invalid')
        ->call('skipSetup')->assertRedirect(route('dashboard'));

    expect($user->fresh()->hasCompletedOnboarding())->toBeTrue();
    $this->assertDatabaseMissing('user_profiles', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('user_preferences', ['user_id' => $user->id]);
    $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
});

test('completion requires the final step and repeated submissions keep its original timestamp', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01T02:24:10Z'));
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::onboarding')->call('complete')->assertForbidden();
    expect($user->fresh()->onboarding_completed_at)->toBeNull();

    $wizard = Livewire::test('pages::onboarding')
        ->call('continueSetup')
        ->call('skipStep')
        ->call('skipStep')
        ->call('skipStep')
        ->call('skipStep')
        ->call('skipStep')
        ->call('complete')->assertRedirect(route('dashboard'));

    $completedAt = $user->fresh()->onboarding_completed_at;
    expect($completedAt?->toIso8601String())->toBe('2026-12-01T09:24:10+07:00');
    $this->assertDatabaseHas('users', ['id' => $user->id, 'onboarding_completed_at' => '2026-12-01 09:24:10']);

    $this->travel(5)->minutes();
    $wizard->call('complete')->assertRedirect(route('dashboard'));
    expect($user->fresh()->onboarding_completed_at->equalTo($completedAt))->toBeTrue();
});

test('an old onboarding request cannot change either account after the signed-in account switches', function () {
    $owner = User::factory()->create(['onboarding_step' => 2]);
    $otherUser = User::factory()->create(['onboarding_step' => 2]);
    UserProfile::factory()->for($owner)->create(['display_name' => 'Owner profile']);
    $this->actingAs($owner);
    $page = $this->get(route('onboarding.index'))->assertOk();
    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    expect($matches)->toHaveCount(2);

    $this->actingAs($otherUser)->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'),
            'updates' => ['display_name' => 'Attempted cross-account edit'],
            'calls' => [['path' => '', 'method' => 'continueSetup', 'params' => []]],
        ]],
    ], ['X-Livewire' => 'true'])->assertForbidden();

    $this->assertDatabaseHas('user_profiles', ['user_id' => $owner->id, 'display_name' => 'Owner profile']);
    $this->assertDatabaseMissing('user_profiles', ['user_id' => $otherUser->id]);
    expect($owner->fresh()->onboarding_step)->toBe(2);
    expect($otherUser->fresh()->onboarding_step)->toBe(2);
});

test('a second submission of an already saved step reloads progress without changing the answers', function () {
    $user = User::factory()->create(['onboarding_step' => 2]);
    $this->actingAs($user);

    $oldWizard = Livewire::test('pages::onboarding');
    Livewire::test('pages::onboarding')
        ->set('display_name', 'First save')
        ->call('continueSetup')->assertSet('step', 3);

    $oldWizard->set('display_name', 'Stale save')->call('continueSetup')->assertSet('step', 3);

    $this->assertDatabaseCount('user_profiles', 1);
    $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id, 'display_name' => 'First save']);
    $this->assertDatabaseMissing('user_preferences', ['user_id' => $user->id]);
});

test('onboarding respects the local-only verification bypass', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);

    app()->detectEnvironment(fn (): string => 'production');
    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    $this->get(route('onboarding.index'))->assertRedirect(route('verification.notice'));
    Livewire::test('pages::onboarding')->assertForbidden();

    app()->detectEnvironment(fn (): string => 'local');
    $this->get(route('dashboard'))->assertRedirect(route('onboarding.index'));
    $this->get(route('onboarding.index'))->assertOk();
    expect($user->fresh()->email_verified_at)->toBeNull();
});

test('switching language on preferences keeps progress and localizes the next Livewire step', function () {
    $user = User::factory()->create(['onboarding_step' => 3, 'name' => 'Dara', 'locale' => 'en']);
    $this->actingAs($user);
    $this->get(route('onboarding.index'))->assertSee('Step 3 of 7');

    $this->from(route('onboarding.index'))->post(route('locale.update'), ['locale' => 'km'])
        ->assertRedirect(route('onboarding.index'));
    $this->get(route('onboarding.index'))->assertSeeHtml('<html lang="km"');

    Livewire::test('pages::onboarding')->assertSet('step', 3)
        ->assertSet('editorBaseline.values.timezone', 'Asia/Phnom_Penh')
        ->call('continueSetup')->assertSet('step', 5)->assertSee('ជ្រើសរើសមុខងាររបស់អ្នក')
        ->call('skipStep')->call('skipStep')->call('skipStep')->assertSet('step', 4)->assertSet('editorBaseline', null)
        ->assertSee('សូមស្វាគមន៍ Dara');
    expect($user->fresh()->locale)->toBe('km');
});
