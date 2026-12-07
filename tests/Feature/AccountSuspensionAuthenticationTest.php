<?php

use App\Actions\ManageAccountStatus;
use App\Models\AdminPermission;
use App\Models\JournalEntry;
use App\Models\User;
use App\Support\AccountAuthentication;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Passkey;
use Livewire\Livewire;

function suspensionActor(): User
{
    $actor = User::factory()->create();
    AdminPermission::factory()->for($actor)->create();

    return $actor;
}

function transitionTestAccount(User $actor, User $user, bool $suspend): User
{
    $current = $user->fresh();
    app(ManageAccountStatus::class)->change($actor->id, $current->id, $suspend, $current->isSuspended(), $current->auth_version);

    return $current->fresh();
}

function testPasswordLogin(User $user, bool $remember = false): TestResponse
{
    return test()->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => $remember]);
}

test('password login binds a version and suspended users receive the ordinary authentication error', function () {
    $actor = suspensionActor();
    $user = User::factory()->onboarded()->create();
    $suspended = transitionTestAccount($actor, $user, true);
    testPasswordLogin($suspended)->assertUnprocessable()->assertJsonValidationErrors('email')
        ->assertJsonPath('errors.email.0', trans('auth.failed'));
    $this->assertGuest();

    $active = transitionTestAccount($actor, $suspended, false);
    testPasswordLogin($active)->assertOk()->assertSessionHas(AccountAuthentication::SESSION_VERSION, $active->auth_version);
    $this->assertAuthenticatedAs($active);
});

test('a legacy session without its version is rejected and cleared even for an active account', function () {
    $user = User::factory()->onboarded()->create();
    $key = Auth::guard('web')->getName();

    $this->withSession([$key => $user->id])->get(route('dashboard'))->assertRedirect(route('login'))->assertSessionMissing($key);
    $this->assertGuest();
});

test('existing requests and Livewire updates stop on suspension and stale sessions remain invalid after reactivation', function () {
    $actor = suspensionActor();
    $user = User::factory()->onboarded()->create();
    JournalEntry::factory()->for($user)->create(['content' => 'Preserved private entry']);
    testPasswordLogin($user)->assertOk();
    $guardKey = Auth::guard('web')->getName();
    $page = $this->get(route('journal.index'))->assertOk();
    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    $snapshot = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');

    $suspended = transitionTestAccount($actor, $user, true);
    Auth::forgetGuards();
    $this->postJson(Livewire::getUpdateUri(), [
        '_token' => csrf_token(),
        'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]],
    ], ['X-Livewire' => 'true'])->assertForbidden()->assertSessionMissing($guardKey);
    $this->assertGuest();

    Auth::forgetGuards();
    $this->withSession([$guardKey => $user->id, AccountAuthentication::SESSION_VERSION => $user->auth_version])
        ->get(route('dashboard'))->assertRedirect(route('account.suspended'));
    $this->get(route('account.suspended'))->assertOk()->assertSeeText('Your account is currently suspended.');

    transitionTestAccount($actor, $suspended, false);
    Auth::forgetGuards();
    $this->withSession([$guardKey => $user->id, AccountAuthentication::SESSION_VERSION => $user->auth_version])
        ->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
    $this->assertDatabaseHas('journal_entries', ['user_id' => $user->id, 'content' => 'Preserved private entry']);
});

test('remembered sessions are versioned on recall and their old cookies cannot be used after suspension or reactivation', function () {
    $actor = suspensionActor();
    $user = User::factory()->onboarded()->create();
    $guard = Auth::guard('web');
    $name = $guard->getRecallerName();
    $initial = testPasswordLogin($user, true)->assertOk()->getCookie($name, decrypt: false);
    expect($initial)->not->toBeNull();

    session()->flush();
    Auth::forgetGuards();
    $this->withUnencryptedCookie($name, $initial->getValue())->get(route('dashboard'))->assertOk()
        ->assertSessionHas(AccountAuthentication::SESSION_VERSION, $user->auth_version);

    session()->flush();
    $suspended = transitionTestAccount($actor, $user, true);
    Auth::forgetGuards();
    $this->withUnencryptedCookie($name, $initial->getValue())->get(route('dashboard'))->assertRedirect(route('login'));
    expect($suspended->getRawOriginal('remember_token'))->toBeNull();

    transitionTestAccount($actor, $suspended, false);
    Auth::forgetGuards();
    $this->withUnencryptedCookie($name, $initial->getValue())->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('a pending two-factor challenge cannot authenticate across suspension and reactivation', function () {
    $actor = suspensionActor();
    $user = User::factory()->onboarded()->withTwoFactor()->create();
    testPasswordLogin($user)->assertOk()->assertJsonPath('two_factor', true)
        ->assertSessionHas(AccountAuthentication::TWO_FACTOR_VERSION, $user->auth_version);
    $this->get(route('two-factor.login'))->assertOk();

    $suspended = transitionTestAccount($actor, $user, true);
    $this->postJson(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertUnprocessable()
        ->assertSessionMissing('login.id');
    $active = transitionTestAccount($actor, $suspended, false);
    $this->withSession(['login.id' => $user->id, AccountAuthentication::TWO_FACTOR_VERSION => $user->auth_version])
        ->postJson(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertUnprocessable();
    $this->assertGuest();
    expect($active->recoveryCodes())->toContain('recovery-code-1');

    testPasswordLogin($active)->assertOk()->assertJsonPath('two_factor', true);
    $this->postJson(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertNoContent()
        ->assertSessionHas(AccountAuthentication::SESSION_VERSION, $active->auth_version);
    $this->assertAuthenticatedAs($active);
});

test('resetting a password preserves the suspension and does not create an authenticated session', function () {
    $actor = suspensionActor();
    $user = transitionTestAccount($actor, User::factory()->onboarded()->create(), true);
    $token = Password::broker()->createToken($user);
    $this->post(route('password.update'), [
        'email' => $user->email, 'token' => $token, 'password' => 'fresh-password', 'password_confirmation' => 'fresh-password',
    ])->assertSessionHasNoErrors()->assertRedirect(route('login'));
    $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'fresh-password'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
    expect($user->fresh()->isSuspended())->toBeTrue();
    $this->assertGuest();
});

test('passkey login verifies suspension and challenge freshness at the vendor controller boundary', function () {
    $actor = suspensionActor();
    $user = User::factory()->onboarded()->create();
    $passkey = new Passkey;
    $verification = Mockery::mock(VerifyPasskey::class);
    $verification->shouldReceive('__invoke')->times(3)->andReturnUsing(function () use ($passkey, $user): Passkey {
        return $passkey->setRelation('user', $user->fresh());
    });
    app()->instance(VerifyPasskey::class, $verification);

    $encode = fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    $payload = ['credential' => [
        'id' => 'aWQ', 'rawId' => 'aWQ', 'type' => 'public-key',
        'response' => [
            'clientDataJSON' => $encode(json_encode(['type' => 'webauthn.get', 'challenge' => 'Y2hhbGxlbmdl', 'origin' => config('app.url')])),
            'authenticatorData' => $encode(str_repeat("\0", 32)."\x01".pack('N', 1)),
            'signature' => 'c2ln',
        ],
    ]];

    $this->getJson(route('passkey.login-options'))->assertOk()->assertSessionHas(AccountAuthentication::PASSKEY_ISSUED_AT);
    $suspended = transitionTestAccount($actor, $user, true);
    $this->postJson(route('passkey.login'), $payload)->assertUnprocessable()->assertJsonValidationErrors('credential');
    $this->assertGuest();

    $this->getJson(route('passkey.login-options'))->assertOk();
    $active = transitionTestAccount($actor, $suspended, false);
    $this->postJson(route('passkey.login'), $payload)->assertUnprocessable()->assertJsonValidationErrors('credential');
    $this->assertGuest();

    $this->getJson(route('passkey.login-options'))->assertOk();
    $this->postJson(route('passkey.login'), $payload)->assertOk()
        ->assertSessionHas(AccountAuthentication::SESSION_VERSION, $active->auth_version);
    $this->assertAuthenticatedAs($active);
});
