<?php

use App\Actions\ManageAccountStatus;
use App\Actions\ManageAdminPermission;
use App\Models\AdminAuditLog;
use App\Models\AdminPermission;
use App\Models\JournalEntry;
use App\Models\User;
use App\Models\UserProfile;
use App\Support\AccountEligibility;
use App\Support\AdminAuditAction;
use App\Support\AdminCapability;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('the users route requires a verified user-management administrator and password confirmation', function () {
    $user = User::factory()->create();
    $catalog = User::factory()->create();
    $unverified = User::factory()->unverified()->create();
    $admin = User::factory()->create();
    AdminPermission::factory()->for($catalog)->create(['capability' => AdminCapability::ManageSharedCatalogs->value]);
    AdminPermission::factory()->for($unverified)->create();
    AdminPermission::factory()->for($admin)->create();
    $url = route('admin.users.index');

    $this->get($url)->assertRedirect(route('login'));
    foreach ([$user, $catalog, $unverified] as $denied) {
        $this->actingAs($denied)->get($url)->assertForbidden();
    }
    $this->actingAs($admin)->get($url)->assertRedirect(route('password.confirm'));
    $response = $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->get($url)->assertOk();
    expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue();
});

test('reactive search matches literal wildcard characters and exact IDs while filters compose', function () {
    $admin = suspensionActor();
    $literal = User::factory()->onboarded()->create(['name' => 'Percent % Under_ ! Mark', 'email' => 'literal-search@example.test']);
    $other = User::factory()->unverified()->create(['name' => 'Percent X UnderY Mark', 'email' => 'plain-search@example.test']);
    $other->forceFill(['suspended_at' => now()])->save();
    $unknown = User::factory()->create();
    AdminPermission::factory()->for($unknown)->create(['capability' => 'MANAGE_USERS']);
    $both = User::factory()->create();
    AdminPermission::factory()->for($both)->create();
    AdminPermission::factory()->for($both)->create(['capability' => 'manage_shared_catalogs']);

    $page = Livewire::actingAs($admin)->test('pages::admin.users');
    foreach (['%', '_', '!'] as $needle) {
        $page->set('filterInput.search', $needle)->assertSeeHtml('data-admin-user="'.$literal->id.'"')
            ->assertDontSeeHtml('data-admin-user="'.$other->id.'"');
    }
    $page->set('filterInput.search', (string) $literal->id)->assertSeeHtml('data-admin-user="'.$literal->id.'"');
    $page->call('resetFilters');
    $page->set('filterInput.status', 'suspended')->set('filterInput.verification', 'unverified')
        ->set('filterInput.onboarding', 'incomplete')->set('filterInput.privileges', 'ordinary')
        ->assertSeeHtml('data-admin-user="'.$other->id.'"')->assertDontSeeHtml('data-admin-user="'.$literal->id.'"');
    $page->set('filterInput.status', 'invented')->assertHasErrors('filters.status')->assertSet('filters.status', 'suspended');
    $page->call('resetFilters')->set('filterInput.privileges', 'admins')
        ->assertSee('2 accounts found')->assertSeeHtml('data-admin-user="'.$both->id.'"')
        ->assertDontSeeHtml('data-admin-user="'.$unknown->id.'"');
});

test('pagination is bounded and the newest ID wins ties before filter updates reset the page', function () {
    $admin = suspensionActor();
    $others = User::factory()->count(18)->create(['created_at' => '2026-01-01 18:00:00']);
    $page = Livewire::actingAs($admin)->test('pages::admin.users')
        ->assertSeeHtml('data-admin-user="'.$others->last()->id.'"')->assertDontSeeHtml('data-admin-user="'.$others->first()->id.'"')
        ->call('setPage', 2)->assertSeeHtml('data-admin-user="'.$others->first()->id.'"')
        ->assertDontSeeHtml('data-admin-user="'.$others->last()->id.'"');
    $page->set('filterInput.search', $others->last()->email)->assertSeeHtml('data-admin-user="'.$others->last()->id.'"')
        ->assertSet('paginators.page', 1);
});

test('account details show only operational fields in the viewing administrator timezone', function () {
    $admin = suspensionActor();
    $admin->preferences()->create(['timezone' => 'America/Los_Angeles', 'time_format' => '24h']);
    $target = User::factory()->withTwoFactor()->create([
        'name' => 'Operational account', 'created_at' => '2026-12-07 12:00:00', 'email_verified_at' => '2026-12-07 13:00:00',
    ]);
    UserProfile::factory()->for($target)->create(['bio' => 'Hidden biography', 'date_of_birth' => '2001-01-02']);
    JournalEntry::factory()->for($target)->create(['content' => 'Hidden journal record']);

    Livewire::actingAs($admin)->test('pages::admin.users')->call('showDetails', $target->id)
        ->assertSee(['Account details', $target->email, '06/12/2026 21:00:00', '06/12/2026 22:00:00'])
        ->assertDontSee(['Hidden biography', '2001-01-02', 'Hidden journal record', $target->getAuthPassword(), $target->two_factor_secret]);
});

test('suspension and reactivation are confirmed, audited once, and preserve user records', function () {
    $actor = suspensionActor();
    $user = User::factory()->onboarded()->withTwoFactor()->create();
    $entry = JournalEntry::factory()->for($user)->create();
    $password = $user->getAuthPassword();
    $page = Livewire::actingAs($actor)->test('pages::admin.users')->call('reviewStatus', $user->id, true);
    expect($user->fresh()->isSuspended())->toBeFalse();

    $page->call('confirmStatus')->assertHasNoErrors();
    $suspended = $user->fresh();
    expect($suspended->isSuspended())->toBeTrue()->and($suspended->auth_version)->toBeGreaterThan(0)
        ->and($suspended->getRawOriginal('remember_token'))->toBeNull()
        ->and($suspended->getAuthPassword())->toBe($password);
    $page->call('reviewStatus', $user->id, true)->call('confirmStatus')->assertHasNoErrors();
    $page->call('reviewStatus', $user->id, false)->call('confirmStatus')->assertHasNoErrors();
    expect($user->fresh()->isSuspended())->toBeFalse()
        ->and($user->fresh()->auth_version)->toBeGreaterThan($suspended->auth_version)
        ->and($user->fresh()->two_factor_secret)->toBe($suspended->two_factor_secret);
    $this->assertModelExists($entry);

    $events = AdminAuditLog::query()->orderBy('id')->get();
    expect($events->pluck('action')->all())->toBe(['account_suspended', 'account_reactivated']);
    foreach ($events as $event) {
        expect($event->only(['actor_user_id', 'source', 'subject_type', 'subject_id', 'metadata']))->toBe([
            'actor_user_id' => $actor->id, 'source' => 'web', 'subject_type' => 'user', 'subject_id' => $user->id, 'metadata' => null,
        ]);
    }
});

test('the status action rejects self, any administrative record, stale state and missing subjects', function () {
    $actor = suspensionActor();
    $protected = User::factory()->create();
    AdminPermission::factory()->for($protected)->create(['capability' => 'obsolete']);
    $target = User::factory()->create();
    $page = Livewire::actingAs($actor)->test('pages::admin.users')
        ->call('reviewStatus', $actor->id, true)->assertHasErrors('accountStatus')
        ->call('reviewStatus', $protected->id, true)->assertHasErrors('accountStatus');
    $page->call('showDetails', PHP_INT_MAX)->assertNotFound();

    $page = Livewire::actingAs($actor)->test('pages::admin.users')->call('reviewStatus', $target->id, true);
    $target->forceFill(['auth_version' => 5])->save();
    $page->call('confirmStatus')->assertHasErrors('accountStatus');
    expect(fn () => $page->set('statusReview.id', $protected->id))->toThrow(CannotUpdateLockedPropertyException::class);
    $this->assertDatabaseEmpty('admin_audit_logs');
});

test('a newly granted permission blocks a reviewed suspension, and a suspended account cannot be granted access', function () {
    $actor = suspensionActor();
    $target = User::factory()->create();
    $page = Livewire::actingAs($actor)->test('pages::admin.users')->call('reviewStatus', $target->id, true);
    $permissions = app(ManageAdminPermission::class);
    $permissions->change($target->id, AdminCapability::ManageUsers, AdminAuditAction::CapabilityGranted);
    $page->call('confirmStatus')->assertHasErrors('accountStatus');
    expect($target->fresh()->isSuspended())->toBeFalse();

    $permissions->change($target->id, AdminCapability::ManageUsers, AdminAuditAction::CapabilityRevoked);
    transitionTestAccount($actor, $target, true);
    expect(fn () => $permissions->change($target->id, AdminCapability::ManageUsers, AdminAuditAction::CapabilityGranted))
        ->toThrow(DomainException::class, 'Reactivate this account');
});

test('Livewire persistent authorization rejects updates after revocation or password expiry', function () {
    $actor = suspensionActor();
    AdminPermission::factory()->for($actor)->create(['capability' => 'manage_shared_catalogs']);
    $target = User::factory()->create();
    $page = $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => now()->timestamp])->get(route('admin.users.index'))->assertOk();
    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    $body = ['components' => [[
        'snapshot' => html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'),
        'updates' => [],
        'calls' => [['method' => 'reviewStatus', 'params' => [$target->id, true], 'path' => '']],
    ]]];
    $headers = ['X-Livewire' => 'true'];

    $this->withSession(['auth.password_confirmed_at' => 0])->postJson(Livewire::getUpdateUri(), $body, $headers)->assertStatus(423);
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->postJson(Livewire::getUpdateUri(), $body, $headers)->assertOk();
    app(ManageAdminPermission::class)->change($actor->id, AdminCapability::ManageUsers, AdminAuditAction::CapabilityRevoked);
    $this->postJson(Livewire::getUpdateUri(), $body, $headers)->assertForbidden();
    expect(Gate::forUser($actor)->allows('access-admin'))->toBeTrue()->and($target->fresh()->isSuspended())->toBeFalse();
});

test('a failed audit insert rolls back suspension and remember-token changes', function () {
    $actor = suspensionActor();
    $user = User::factory()->create();
    Event::listen('eloquent.creating: '.AdminAuditLog::class, fn (): bool => false);

    expect(fn () => app(ManageAccountStatus::class)->change($actor->id, $user->id, true, false, $user->auth_version))
        ->toThrow(RuntimeException::class);
    expect($user->fresh()->isSuspended())->toBeFalse()->and($user->fresh()->auth_version)->toBe(0)
        ->and($user->fresh()->getRememberToken())->toBe($user->getRememberToken());
    $this->assertDatabaseEmpty('admin_audit_logs');
});

test('registration does not accept suspension or authentication version fields', function () {
    $this->post(route('register'), [
        'name' => 'Public account', 'email' => 'account-status@example.test', 'password' => 'password', 'password_confirmation' => 'password',
        'auth_version' => 5000, 'suspended_at' => '2026-12-07 11:00:00',
        'adult_confirmed' => '1', 'terms_accepted' => '1', 'policy_version' => AccountEligibility::POLICY_VERSION,
    ])->assertSessionHasNoErrors();
    $user = User::where('email', 'account-status@example.test')->firstOrFail();
    expect($user->isSuspended())->toBeFalse()->and($user->auth_version)->toBe(0);

    $profile = Livewire::actingAs($user)->test('pages::settings.profile');
    expect(fn () => $profile->set('auth_version', 99))->toThrow(PublicPropertyNotFoundException::class);
});

test('the overview counts active and suspended accounts only for the user management capability', function () {
    $actor = suspensionActor();
    transitionTestAccount($actor, User::factory()->create(), true);

    $response = $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => now()->timestamp])->get(route('admin.index'))->assertOk();
    $html = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    expect($html->querySelector('[data-admin-count="accounts"]')->textContent)->toBe('2')
        ->and($html->querySelector('[data-admin-count="active"]')->textContent)->toBe('1')
        ->and($html->querySelector('[data-admin-count="suspended"]')->textContent)->toBe('1');
});
