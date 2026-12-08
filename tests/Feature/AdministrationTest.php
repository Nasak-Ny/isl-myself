<?php

use App\Actions\ManageAdminPermission;
use App\Models\AdminPermission;
use App\Models\Exercise;
use App\Models\Food;
use App\Models\FoodServing;
use App\Models\JournalEntry;
use App\Models\NutritionTarget;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Support\AccountEligibility;
use App\Support\AdminAuditAction;
use App\Support\AdminCapability;
use App\Support\FeatureRegistry;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Livewire;

test('administration redirects guests to the existing login', function () {
    $this->get(route('admin.index'))->assertRedirect(route('login'));
});

test('administration denies ordinary accounts and ignores unsupported stored capabilities', function () {
    $user = User::factory()->onboarded()->create();
    AdminPermission::factory()->for($user)->create(['capability' => 'MANAGE_USERS']);
    AdminPermission::factory()->for($user)->create(['capability' => 'manage_everything']);

    $this->actingAs($user)->withSession([
        'auth.password_confirmed_at' => now()->timestamp, 'manage_users' => true, 'access-admin' => true,
    ])->get(route('admin.index', ['capability' => 'manage_users']))->assertForbidden();

    expect($user->can('manage-users'))->toBeFalse()->and($user->can('manage-shared-catalogs'))->toBeFalse();
    $this->get(route('dashboard'))->assertOk()->assertDontSee('data-admin-entry', false);
});

test('actual verification is required even in local development', function () {
    $user = User::factory()->onboarded()->unverified()->create();
    AdminPermission::factory()->for($user)->create();
    app()->detectEnvironment(fn (): string => 'local');

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->get(route('admin.index'))->assertForbidden();
    expect($user->can('manage-users'))->toBeFalse();
    $this->get(route('dashboard'))->assertOk()->assertDontSee('data-admin-entry', false);
});

test('verified administrators use the existing password challenge without requiring onboarding', function () {
    $user = User::factory()->create();
    AdminPermission::factory()->for($user)->create();

    $this->actingAs($user)->get(route('admin.index'))->assertRedirect(route('password.confirm'));
    $this->post(route('password.confirm.store'), ['password' => 'bad-password'])->assertSessionHasErrors('password');
    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect(route('admin.index'));
    $response = $this->get(route('admin.index'))->assertOk()->assertSee('Administration overview');
    expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue();
    $this->get(route('dashboard'))->assertRedirect(route('onboarding.index'));

    $this->withSession(['auth.password_confirmed_at' => now()->subSeconds(config('auth.password_timeout') + 1)->timestamp])
        ->get(route('admin.index'))->assertRedirect(route('password.confirm'));
});

test('each administrative capability independently controls visibility and count queries', function (array $capabilities, bool $users, bool $catalogs) {
    $user = User::factory()->create();
    foreach ($capabilities as $capability) {
        AdminPermission::factory()->for($user)->create(['capability' => $capability->value]);
    }
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    DB::enableQueryLog();
    try {
        $response = $this->get(route('admin.index'))->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'count('))->implode(' ');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($user->can('manage-users'))->toBe($users)->and($user->can('manage-shared-catalogs'))->toBe($catalogs)
        ->and(str_contains($response->getContent(), 'data-admin-accounts'))->toBe($users)
        ->and(str_contains($response->getContent(), 'data-admin-catalogs'))->toBe($catalogs)
        ->and(str_contains($queries, 'from "users"'))->toBe($users)
        ->and(str_contains($queries, 'from "exercises"'))->toBe($catalogs)
        ->and(str_contains($queries, 'from "foods"'))->toBe($catalogs)
        ->and(str_contains($queries, 'from "food_servings"'))->toBe($catalogs);
    expect(str_contains($response->getContent(), '/admin/users'))->toBe($users);
    $response->assertDontSee('/admin/catalogs');
})->with([
    'accounts only' => [[AdminCapability::ManageUsers], true, false],
    'catalogs only' => [[AdminCapability::ManageSharedCatalogs], false, true],
    'both capabilities' => [[AdminCapability::ManageUsers, AdminCapability::ManageSharedCatalogs], true, true],
]);

test('overview counts registered accounts and active shared records exclusively', function () {
    $admin = User::factory()->create();
    $other = User::factory()->unverified()->create();
    foreach (AdminCapability::cases() as $capability) {
        AdminPermission::factory()->for($admin)->create(['capability' => $capability->value]);
    }
    Exercise::factory()->shared()->count(2)->create();
    Exercise::factory()->shared()->archived()->create();
    Exercise::factory()->for($other)->create(['name' => 'Private workout item']);

    $food = Food::factory()->shared()->create();
    $archived = Food::factory()->shared()->create(['archived_at' => now()]);
    $private = Food::factory()->for($other)->create(['name' => 'Private food item']);
    FoodServing::factory()->for($food)->count(3)->create();
    FoodServing::factory()->for($food)->create(['archived_at' => now()]);
    FoodServing::factory()->for($food)->create(['user_id' => $other->id]);
    FoodServing::factory()->for($private)->create(['user_id' => $other->id]);
    FoodServing::factory()->for($archived)->create();

    $response = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->get(route('admin.index'))->assertOk()->assertDontSeeText(['Private workout item', 'Private food item', $other->email]);
    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    foreach (['accounts' => 2, 'exercises' => 2, 'foods' => 1, 'servings' => 3] as $name => $count) {
        expect(trim($document->querySelector('[data-admin-count="'.$name.'"]')->textContent))->toBe((string) $count);
    }
});

test('revocation takes effect in an existing session and removes the personal account menu entry', function () {
    $user = User::factory()->onboarded()->create();
    foreach (AdminCapability::cases() as $capability) {
        AdminPermission::factory()->for($user)->create(['capability' => $capability->value]);
    }
    $user->load('adminPermissions');
    app(FeatureRegistry::class)->setVisibility($user, FeatureRegistry::HEALTH_FITNESS, false);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    $this->get(route('dashboard'))->assertOk()->assertSee('data-admin-entry', false);
    $this->get(route('admin.index'))->assertOk();
    $change = app(ManageAdminPermission::class);
    $change->change($user->id, AdminCapability::ManageUsers, AdminAuditAction::CapabilityRevoked);
    $this->get(route('admin.index'))->assertOk()->assertDontSee('data-admin-accounts', false)->assertSee('data-admin-catalogs', false);

    $change->change($user->id, AdminCapability::ManageSharedCatalogs, AdminAuditAction::CapabilityRevoked);
    $this->get(route('admin.index'))->assertForbidden();
    $this->get(route('dashboard'))->assertOk()->assertDontSee('data-admin-entry', false);
});

test('registration and profile updates cannot assign administrative privileges', function () {
    $this->post(route('register'), [
        'name' => 'New account', 'email' => 'new-account@example.test', 'password' => 'password',
        'password_confirmation' => 'password', 'is_admin' => true, 'admin_permissions' => ['manage_users'],
        'adult_confirmed' => '1', 'terms_accepted' => '1', 'policy_version' => AccountEligibility::POLICY_VERSION,
    ])->assertSessionHasNoErrors();
    $user = User::query()->where('email', 'new-account@example.test')->firstOrFail();
    $user->markEmailAsVerified();

    $profile = Livewire::actingAs($user)->test('pages::settings.profile')
        ->set('name', 'Updated account')->call('updateProfileInformation')->assertHasNoErrors();
    expect(fn () => $profile->set('adminPermissions', ['manage_shared_catalogs']))->toThrow(PublicPropertyNotFoundException::class);
    $this->assertDatabaseEmpty('admin_permissions');
    $this->get(route('admin.index'))->assertForbidden();
});

test('administrative capabilities never override personal ownership checks', function () {
    $admin = User::factory()->onboarded()->create();
    $owner = User::factory()->onboarded()->create();
    foreach (AdminCapability::cases() as $capability) {
        AdminPermission::factory()->for($admin)->create(['capability' => $capability->value]);
    }
    $foreignWorkout = WorkoutSession::factory()->completed()->for($owner)->create();
    $ownWorkout = WorkoutSession::factory()->completed()->for($admin)->create();
    $foreignEntry = JournalEntry::factory()->for($owner)->create();
    $foreignTarget = NutritionTarget::factory()->for($owner)->create();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->get(route('admin.index'))->assertOk();
    $this->get(route('fitness.workouts.show', $foreignWorkout))->assertNotFound();
    $this->get(route('fitness.workouts.show', $ownWorkout))->assertOk();
    expect(Gate::inspect('view', $foreignEntry)->status())->toBe(404)
        ->and(Gate::inspect('view', $foreignTarget)->status())->toBe(404);
});

test('the administration workspace uses the account locale', function () {
    $user = User::factory()->create(['locale' => 'km']);
    AdminPermission::factory()->for($user)->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->get(route('admin.index'))->assertOk()->assertSeeHtml('lang="km"')
        ->assertSeeText('ទិដ្ឋភាពទូទៅនៃការគ្រប់គ្រង');

    $this->actingAs(User::factory()->create(['locale' => 'km']))
        ->get(route('admin.index'))->assertForbidden()->assertSeeText('អ្នកមិនមានសិទ្ធិចូលកន្លែងការងាររបស់អ្នកគ្រប់គ្រងទេ។');
});
