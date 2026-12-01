<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
});

test('reset password link screen can be rendered', function () {
    $response = $this->get(route('password.request'));

    $response->assertOk();
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.request'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.request'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $response = $this->get(route('password.reset', $notification->token));

        $response->assertOk();

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.request'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $response = $this->post(route('password.update'), [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login', absolute: false));

        return true;
    });
});

test('password reset timestamps use Phnom Penh and tokens expire after their configured lifetime', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01T02:24:10Z'));
    $user = User::factory()->create();
    $broker = Password::broker();
    $token = $broker->createToken($user);
    $originalPassword = $user->getAuthPassword();
    $lifetime = config('auth.passwords.users.expire');

    $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email, 'created_at' => '2026-12-01 09:24:10']);

    $this->travel($lifetime - 1)->minutes();
    expect($broker->tokenExists($user, $token))->toBeTrue();

    $this->travel(2)->minutes();
    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasErrors(['email']);

    expect($user->refresh()->getAuthPassword())->toBe($originalPassword);
});
