<?php

use App\Actions\DeleteAccount;
use App\Actions\ExportAccountData;
use App\Actions\ManageAdminPermission;
use App\Models\AdminAuditLog;
use App\Models\AdminPermission;
use App\Models\Exercise;
use App\Models\FitnessPhase;
use App\Models\Food;
use App\Models\FoodServing;
use App\Models\Goal;
use App\Models\JournalEntry;
use App\Models\User;
use App\Support\AccountAuthentication;
use App\Support\AccountDatabaseSessionHandler;
use App\Support\AccountEligibility;
use App\Support\AdminAuditAction;
use App\Support\AdminCapability;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Exceptions\ComponentNotFoundException;
use Livewire\Livewire;
use Tests\AccountDeletionFixture;

function deletionInput(array $changes = []): array
{
    return array_replace(['password' => 'password', 'acknowledge' => '1'], $changes);
}

function deletionConfirmation(): array
{
    return ['auth.password_confirmed_at' => now()->timestamp];
}

test('self-service deletion denies guests, suspension, and stale authenticated sessions', function () {
    $endpoint = route('account-data.delete');
    $this->post($endpoint, deletionInput())->assertRedirect(route('login'));

    $suspended = User::factory()->create(['suspended_at' => now()]);
    $this->actingAs($suspended)->withSession(deletionConfirmation())->post($endpoint, deletionInput())
        ->assertRedirect(route('account.suspended'));

    $owner = User::factory()->create(['auth_version' => 9]);
    $this->actingAs($owner)->withSession([
        ...deletionConfirmation(), Auth::guard('web')->getName() => $owner->id,
        AccountAuthentication::SESSION_VERSION => 8,
    ])->post($endpoint, deletionInput())->assertRedirect(route('login'));
    $this->assertGuest();
    $this->assertModelExists($owner);
    $this->assertModelExists($suspended);
});

test('local development still requires actual verified email to delete an account', function () {
    $owner = User::factory()->unverified()->create();
    app()->instance('env', 'local');
    try {
        $this->actingAs($owner)->withSession([...deletionConfirmation(), '_token' => 'fixture-token'])
            ->post(route('account-data.delete'), [...deletionInput(), '_token' => 'fixture-token'])
            ->assertRedirect(route('verification.notice'));
        $this->assertModelExists($owner);
    } finally {
        app()->instance('env', 'testing');
    }
});

test('Fortify confirmation returns to Account Data without replaying the deletion', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp - (int) config('auth.password_timeout') - 1])
        ->post(route('account-data.delete'), deletionInput())->assertRedirect(route('account-data.edit'));
    $this->get(route('account-data.edit'))->assertRedirect(route('password.confirm'))
        ->assertSessionHas('url.intended', route('account-data.edit'));
    $this->post(route('password.confirm'), ['password' => 'password'])->assertRedirect(route('account-data.edit'));
    $this->get(route('account-data.edit'))->assertOk()->assertSee(['Export your data', 'Delete account']);
    $this->assertModelExists($owner);
});

test('deletion validates both consent and the current password without flashing credentials', function () {
    $owner = User::factory()->create();
    $endpoint = route('account-data.delete');
    $this->actingAs($owner)->withSession(deletionConfirmation());
    $this->post($endpoint, ['password' => 'password'])->assertRedirect(route('account-data.edit'))
        ->assertSessionHasErrorsIn('accountDeletion', ['acknowledge'])->assertSessionMissing('_old_input.password');
    $this->post($endpoint, deletionInput(['password' => 'fixture-secret-password']))
        ->assertRedirect(route('account-data.edit'))->assertSessionHasErrorsIn('accountDeletion', ['password' => trans('auth.password')])
        ->assertSessionMissing('_old_input.password')->assertDontSee('fixture-secret-password');
    $this->assertModelExists($owner);
});

test('CSRF and per-account throttling protect the destructive endpoint', function () {
    $this->app->instance(PreventRequestForgery::class, new class($this->app, app('encrypter')) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
    $owner = User::factory()->create();
    $this->actingAs($owner)->withSession([...deletionConfirmation(), '_token' => 'fixture-token']);
    $endpoint = route('account-data.delete');
    $this->post($endpoint, deletionInput())->assertStatus(419);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post($endpoint, [...deletionInput(['password' => 'wrong']), '_token' => 'fixture-token'])
            ->assertSessionHasErrorsIn('accountDeletion', ['password']);
    }
    $this->post($endpoint, [...deletionInput(), '_token' => 'fixture-token'])->assertStatus(303)->assertHeader('Retry-After')
        ->assertSessionHasErrorsIn('accountDeletion', ['account']);
    $this->assertModelExists($owner);
});

test('administrative permission records including legacy keys prevent self-service deletion', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $grant = app(ManageAdminPermission::class);
    $endpoint = route('account-data.delete');

    $this->actingAs($owner)->withSession(deletionConfirmation())->get(route('account-data.edit'))->assertSee('confirm-delete-user-button');
    $grant->change($owner->id, AdminCapability::ManageUsers, AdminAuditAction::CapabilityGranted);
    $this->post($endpoint, [...deletionInput(), 'user_id' => $other->id])->assertSessionHasErrorsIn('accountDeletion', ['account']);
    $this->get(route('account-data.edit'))->assertSee('Revoke all administrative permissions')->assertDontSee('confirm-delete-user-button');
    $grant->change($owner->id, AdminCapability::ManageUsers, AdminAuditAction::CapabilityRevoked);
    AdminPermission::factory()->for($owner)->create(['capability' => 'legacy-unknown']);
    $this->post($endpoint, deletionInput())->assertSessionHasErrorsIn('accountDeletion', ['account']);
    $this->assertModelExists($owner);
    $this->assertModelExists($other);
});

test('deletion cascades through the complete inventory and preserves shared data, other records and existing audits', function () {
    $disk = Storage::fake('public');
    $disk->put('foods/deletion-fixture.png', 'synthetic illustration');
    $owner = User::factory()->onboarded()->withTwoFactor()->create(['remember_token' => 'fixture-remember']);
    $other = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create(['demonstration_file' => 'exercises/fixture.mp4']);
    $exercise->syncMuscles(['chest' => 'primary']);
    $food = Food::factory()->shared()->create(['image_path' => 'foods/deletion-fixture.png']);
    $serving = FoodServing::factory()->for($food)->create();
    $owned = AccountDeletionFixture::populate($owner, $exercise, $food, $serving);
    $kept = AccountDeletionFixture::populate($other, $exercise, $food, $serving);
    $audit = AdminAuditLog::factory()->create([
        'actor_user_id' => $owner->id, 'source' => 'web', 'subject_type' => 'user', 'subject_id' => $owner->id,
        'action' => AdminAuditAction::AccountSuspended->value,
    ]);
    $shared = [
        'exercises' => [$exercise->id], 'exercise_muscles' => $exercise->muscles()->pluck('id')->all(),
        'foods' => [$food->id], 'food_servings' => [$serving->id],
    ];
    $this->assertDatabaseCount('fitness_phase_goal', 2);
    $this->assertDatabaseCount('password_reset_tokens', 2);
    foreach ($owned as $table => $ids) {
        $this->assertDatabaseCount($table, count($ids) + count($kept[$table]) + count($shared[$table] ?? []));
    }

    $this->actingAs($owner)->withSession([...deletionConfirmation(), '_token' => 'old-fixture-csrf'])
        ->post(route('account-data.delete').'?user_id='.$other->id, [...deletionInput(), 'email' => $other->email])
        ->assertStatus(303)->assertRedirect(route('home'))->assertSessionHas('status', 'account-deleted');
    $this->assertGuest();
    expect(session()->token())->not->toBe('old-fixture-csrf');
    $this->get(route('home'))->assertSee('Your account and personal records have been deleted from the live application.');

    foreach ($owned as $table => $ids) {
        $this->assertDatabaseCount($table, count($kept[$table]) + count($shared[$table] ?? []));
        expect(DB::table($table)->whereIn('id', $ids)->count())->toBe(0);
        expect(DB::table($table)->whereIn('id', [...$kept[$table], ...($shared[$table] ?? [])])->count())
            ->toBe(count($kept[$table]) + count($shared[$table] ?? []));
    }
    $this->assertDatabaseMissing('fitness_phase_goal', ['fitness_phase_id' => $owned['fitness_phases'][0]]);
    $this->assertDatabaseHas('fitness_phase_goal', ['fitness_phase_id' => $kept['fitness_phases'][0], 'goal_id' => $kept['goals'][0]]);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $owner->email]);
    $this->assertDatabaseHas('password_reset_tokens', ['email' => $other->email]);
    $this->assertDatabaseCount('admin_audit_logs', 1);
    expect($audit->fresh()->actor_user_id)->toBeNull()->and($audit->fresh()->subject_id)->toBe($owner->id);
    expect($exercise->fresh()->demonstration_file)->toBe('exercises/fixture.mp4');
    $disk->assertExists('foods/deletion-fixture.png');
    expect(app(DeleteAccount::class)->delete($owner->id, $owner->auth_version, 'password'))->toBeFalse();
});

test('malformed ownership links block cascading deletion of unrelated data', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $food = Food::factory()->for($owner)->create();
    $serving = FoodServing::factory()->for($food)->for($other)->create();
    $this->actingAs($owner)->withSession(deletionConfirmation());
    $this->post(route('account-data.delete'), deletionInput())->assertSessionHasErrorsIn('accountDeletion', ['account']);
    $this->assertModelExists($serving);
    $this->assertModelExists($food);

    $serving->delete();
    $goal = Goal::factory()->for($owner)->create();
    $phase = FitnessPhase::factory()->for($other)->create();
    DB::table('fitness_phase_goal')->insert(['goal_id' => $goal->id, 'fitness_phase_id' => $phase->id]);
    $this->post(route('account-data.delete'), deletionInput())->assertSessionHasErrorsIn('accountDeletion', ['account']);
    $this->assertDatabaseHas('fitness_phase_goal', ['goal_id' => $goal->id, 'fitness_phase_id' => $phase->id]);
    $this->assertModelExists($owner);
});

test('a failure after cascades rolls back all deletion work and keeps the current session authenticated', function () {
    $owner = User::factory()->create();
    $journal = JournalEntry::factory()->for($owner)->create();
    Password::broker()->createToken($owner);
    DB::table('sessions')->insert(['id' => 'rollback-session', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    Log::spy();
    Event::listen('eloquent.deleted: '.User::class, fn () => throw new RuntimeException('private fixture data'));

    $this->actingAs($owner)->withSession(deletionConfirmation())->post(route('account-data.delete'), deletionInput())
        ->assertRedirect(route('account-data.edit'))->assertSessionHasErrorsIn('accountDeletion', ['account'])
        ->assertSessionMissing('status')->assertSessionMissing('_old_input.password');
    Log::shouldHaveReceived('warning')->once()->with('Self-service account deletion failed.');
    $this->assertAuthenticatedAs($owner);
    $this->assertModelExists($owner);
    $this->assertModelExists($journal);
    $this->assertDatabaseHas('password_reset_tokens', ['email' => $owner->email]);
    $this->assertDatabaseHas('sessions', ['id' => 'rollback-session', 'user_id' => $owner->id]);
});

test('old reset links remain invalid after registration reuses the email and stale recovery cannot write or clear replacement tokens', function () {
    $owner = User::factory()->create();
    $oldVerification = URL::temporarySignedRoute('verification.verify', now()->addMinutes(15), [
        'id' => $owner->id, 'hash' => sha1($owner->getEmailForVerification()),
    ]);
    $broker = Password::broker();
    $oldToken = $broker->createToken($owner);
    JournalEntry::factory()->for($owner)->create();
    $this->actingAs($owner)->withSession(deletionConfirmation())
        ->post(route('account-data.delete'), deletionInput())->assertRedirect(route('home'));
    $this->post(route('register.store'), [
        'name' => 'New fixture account', 'email' => $owner->email,
        'password' => 'replacement-password', 'password_confirmation' => 'replacement-password',
        'adult_confirmed' => '1', 'terms_accepted' => '1', 'policy_version' => AccountEligibility::POLICY_VERSION,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $new = User::where('email', $owner->email)->sole();
    expect($new->id)->not->toBe($owner->id)->and($new->journalEntries()->count())->toBe(0);
    $this->get($oldVerification)->assertForbidden();
    expect($new->fresh()->hasVerifiedEmail())->toBeFalse();

    $newToken = $broker->createToken($new);
    expect(fn () => $broker->createToken($owner))->toThrow(ValidationException::class);
    $broker->deleteToken($owner);
    expect($broker->tokenExists($new, $newToken))->toBeTrue()->and($broker->tokenExists($new, $oldToken))->toBeFalse();
    AccountAuthentication::endSession(request(), $new);
    $this->post(route('password.update'), [
        'email' => $new->email, 'token' => $oldToken, 'password' => 'another-password', 'password_confirmation' => 'another-password',
    ])->assertSessionHasErrors('email');
    expect(Hash::check('replacement-password', $new->fresh()->getAuthPassword()))->toBeTrue();
});

test('deleted identities cannot write a new database session through an in-flight request', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $handler = fn () => new AccountDatabaseSessionHandler(DB::connection(), 'sessions', 120, app());
    $this->actingAs($other);
    $handler()->write('other-visible-session', 'fixture');
    $this->assertDatabaseHas('sessions', ['id' => 'other-visible-session', 'user_id' => $other->id]);

    $this->actingAs($owner);
    app(DeleteAccount::class)->delete($owner->id, $owner->auth_version, 'password');
    $handler()->write('stale-new-session', 'fixture');
    $this->assertDatabaseMissing('sessions', ['id' => 'stale-new-session']);
    $this->assertDatabaseHas('sessions', ['id' => 'other-visible-session', 'user_id' => $other->id]);
});

test('a former session, remembered device, two-factor challenge and Livewire snapshot cannot authenticate after deletion', function () {
    $owner = User::factory()->onboarded()->create();
    $recaller = Auth::guard('web')->getRecallerName();
    $guard = Auth::guard('web')->getName();
    $cookie = $this->postJson(route('login.store'), ['email' => $owner->email, 'password' => 'password', 'remember' => true])
        ->assertOk()->getCookie($recaller, decrypt: false);
    $page = $this->get(route('profile.edit'))->assertOk();
    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    $snapshot = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
    $rememberedValue = $cookie->getValue();

    $this->withUnencryptedCookie($recaller, $rememberedValue)->withSession(deletionConfirmation())
        ->post(route('account-data.delete'), deletionInput())->assertRedirect(route('home'))->assertCookieExpired($recaller);
    Auth::forgetGuards();
    $this->withSession([$guard => $owner->id, AccountAuthentication::SESSION_VERSION => $owner->auth_version])
        ->get(route('dashboard'))->assertRedirect(route('login'));
    $this->postJson(Livewire::getUpdateUri(), [
        '_token' => csrf_token(), 'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]],
    ], ['X-Livewire' => 'true'])->assertUnauthorized();
    $this->withSession(['login.id' => $owner->id, AccountAuthentication::TWO_FACTOR_VERSION => $owner->auth_version])
        ->postJson(route('two-factor.login.store'), ['recovery_code' => 'fixture'])->assertUnprocessable()->assertSessionMissing('login.id');
    $this->assertGuest();
});

test('a pending passkey authentication cannot use a credential removed by deletion', function () {
    $owner = User::factory()->create();
    DB::table('passkeys')->insert([
        'user_id' => $owner->id, 'name' => 'Fixture passkey', 'credential_id' => 'aWQ', 'credential' => '{"id":"aWQ"}',
    ]);
    $this->getJson(route('passkey.login-options'))->assertOk()->assertSessionHas(AccountAuthentication::PASSKEY_ISSUED_AT);
    app(DeleteAccount::class)->delete($owner->id, $owner->auth_version, 'password');
    $encode = fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    $this->postJson(route('passkey.login'), ['credential' => [
        'id' => 'aWQ', 'rawId' => 'aWQ', 'type' => 'public-key',
        'response' => [
            'clientDataJSON' => $encode(json_encode(['type' => 'webauthn.get', 'challenge' => 'Y2hhbGxlbmdl', 'origin' => config('app.url')])),
            'authenticatorData' => $encode(str_repeat("\0", 32)."\x01".pack('N', 1)),
            'signature' => 'c2ln',
        ],
    ]])->assertUnprocessable()->assertJsonValidationErrors('credential');
    $this->assertDatabaseMissing('passkeys', ['credential_id' => 'aWQ']);
    $this->assertGuest();
});

test('an export prepared before deletion is withheld if the final eligibility check sees deletion', function () {
    $owner = User::factory()->create();
    $temp = null;
    $this->mock(ExportAccountData::class, function ($mock) use ($owner, &$temp): void {
        $mock->shouldReceive('write')->once()->andReturnUsing(function (int $id, $stream, CarbonInterface $at) use ($owner, &$temp): void {
            $temp = stream_get_meta_data($stream)['uri'];
            (new ExportAccountData)->write($id, $stream, $at);
            app(DeleteAccount::class)->delete($owner->id, $owner->auth_version, 'password');
        });
    });
    $this->actingAs($owner)->withSession(deletionConfirmation())->post(route('account-data.export'))
        ->assertRedirect(route('login'))->assertHeaderMissing('Content-Disposition');
    clearstatcache();
    expect(is_file($temp))->toBeFalse();
    $this->assertGuest();
});

test('the old profile deletion UI and Livewire component no longer provide an action', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->get(route('profile.edit'))->assertOk()->assertDontSee('delete-user-button');
    expect(fn () => Livewire::test('pages::settings.delete-user-modal'))->toThrow(ComponentNotFoundException::class);
    $this->assertModelExists($owner);
});
