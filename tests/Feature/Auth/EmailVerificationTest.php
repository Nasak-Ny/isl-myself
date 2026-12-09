<?php

use App\Models\User;
use App\Support\AccountEligibility;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Features;
use Livewire\Livewire;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::emailVerification());
});

test('email verification screen can be rendered', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('verification.notice'));

    $response->assertOk()->assertSeeText($user->email)->assertSee(route('profile.edit', ['from' => 'verification']));
});

test('an unverified account can correct its email and return to the verification flow', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    $oldLink = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
    $this->actingAs($user)->get(route('profile.edit', ['from' => 'verification']))->assertOk();

    Livewire::withQueryParams(['from' => 'verification'])->test('pages::settings.profile')
        ->set('email', 'not-an-email')->call('updateProfileInformation')->assertHasErrors(['email'])
        ->set('email', 'corrected@example.test')->call('updateProfileInformation')->assertHasNoErrors()
        ->assertRedirect(route('verification.notice'));
    Notification::assertNothingSent();

    $user->refresh();
    expect($user->email)->toBe('corrected@example.test');
    expect($user->email_verified_at)->toBeNull();
    $this->get(route('verification.notice'))->assertOk()->assertSeeText('corrected@example.test');
    $this->get($oldLink)->assertForbidden();
    $this->post(route('verification.send'))->assertRedirect();
    Notification::assertSentTo($user, VerifyEmail::class, fn (VerifyEmail $notification, array $channels, User $recipient): bool => $recipient->email === 'corrected@example.test');
});

test('unverified users are redirected to the email verification prompt', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('appearance.edit'));

    $response->assertRedirect(route('verification.notice'));
});

test('local users can register, log in and access protected pages without verifying their email', function () {
    $user = User::factory()->unverified()->make();
    $this->assertDatabaseMissing('users', ['email' => $user->email]);

    app()->detectEnvironment(fn (): string => 'local');

    $this->get(route('register'))->assertOk();
    $this->post(route('register'), [
        '_token' => csrf_token(),
        'name' => $user->name,
        'email' => $user->email,
        'password' => 'password',
        'password_confirmation' => 'password',
        'adult_confirmed' => '1', 'terms_accepted' => '1', 'policy_version' => AccountEligibility::POLICY_VERSION,
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->get(route('dashboard'))->assertRedirect(route('onboarding.index'));
    $this->get(route('onboarding.index'))->assertOk();
    $this->get(route('appearance.edit'))->assertOk();
    $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));

    $this->post(route('logout'), ['_token' => csrf_token()])->assertRedirect(route('home'));
    $this->get(route('dashboard'))->assertRedirect(route('login'));

    $this->post(route('login'), [
        '_token' => csrf_token(),
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->get(route('dashboard'))->assertRedirect(route('onboarding.index'));
    $this->get(route('onboarding.index'))->assertOk();
    $this->assertDatabaseHas('users', ['email' => $user->email, 'email_verified_at' => null]);
});

test('unverified users cannot open protected pages outside local development', function (string $environment) {
    $user = User::factory()->unverified()->create();

    app()->detectEnvironment(fn (): string => $environment);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('verification.notice'));

    $this->get(route('appearance.edit'))->assertRedirect(route('verification.notice'));
})->with(['production', 'staging']);

test('production enforces verification again on a protected Livewire update', function () {
    $user = User::factory()->unverified()->create();

    app()->detectEnvironment(fn (): string => 'local');

    $page = $this->actingAs($user)->get(route('appearance.edit'))->assertOk();

    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    expect($matches)->toHaveCount(2);

    app()->detectEnvironment(fn (): string => 'production');

    $this->postJson(Livewire::getUpdateUri(), [
        '_token' => csrf_token(),
        'components' => [[
            'snapshot' => html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'),
            'updates' => [],
            'calls' => [],
        ]],
    ], ['X-Livewire' => 'true'])->assertForbidden();
});

test('email can be verified', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01T02:24:10Z'));
    $user = User::factory()->unverified()->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $response = $this->actingAs($user)->get($verificationUrl);

    Event::assertDispatched(Verified::class);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->assertDatabaseHas('users', ['id' => $user->id, 'email_verified_at' => '2026-12-01 09:24:10']);
    $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
});

test('an expired email verification link leaves the account unverified', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01T02:24:10Z'));
    $user = User::factory()->unverified()->create();
    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->travel(61)->minutes();
    $this->actingAs($user)->get($verificationUrl)->assertForbidden();

    expect($user->refresh()->email_verified_at)->toBeNull();
});

test('email is not verified with invalid hash', function () {
    $user = User::factory()->unverified()->create();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1('wrong-email')],
    );

    $this->actingAs($user)->get($verificationUrl);

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('already verified user visiting verification link is redirected without firing event again', function () {
    $user = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)->get($verificationUrl)
        ->assertRedirect(route('dashboard', absolute: false).'?verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertNotDispatched(Verified::class);
});
