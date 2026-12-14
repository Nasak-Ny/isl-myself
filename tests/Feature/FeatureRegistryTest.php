<?php

use App\Models\User;
use App\Models\UserFeaturePreference;
use App\Support\FeatureRegistry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

test('existing accounts see the workspace default without saving preference rows', function () {
    $user = User::factory()->create();

    $visible = app(FeatureRegistry::class)->visibleTo($user);

    expect(array_keys($visible))->toBe([FeatureRegistry::HEALTH_FITNESS, FeatureRegistry::FITNESS_PROFILE, FeatureRegistry::FITNESS_GOALS, FeatureRegistry::FITNESS_PHASES, FeatureRegistry::BODY_PROGRESS, FeatureRegistry::EXERCISE_LIBRARY, FeatureRegistry::WORKOUT_PROGRAMS, FeatureRegistry::WORKOUTS, FeatureRegistry::FOOD_LIBRARY, FeatureRegistry::FOOD_DIARY, FeatureRegistry::DAILY_JOURNAL, FeatureRegistry::HABITS]);
    expect($visible[FeatureRegistry::HEALTH_FITNESS])
        ->toHaveKey('route', 'fitness.index')
        ->toHaveKey('ability', 'access-fitness');
    expect($visible[FeatureRegistry::FITNESS_PROFILE])
        ->toHaveKey('parent', FeatureRegistry::HEALTH_FITNESS)
        ->toHaveKey('route', 'fitness.profile')
        ->toHaveKey('ability', 'access-fitness');
    expect($visible[FeatureRegistry::FITNESS_GOALS])
        ->toHaveKey('parent', FeatureRegistry::HEALTH_FITNESS)
        ->toHaveKey('route', 'fitness.goals')
        ->toHaveKey('ability', 'access-fitness');
    expect($visible[FeatureRegistry::FITNESS_PHASES])
        ->toHaveKey('parent', FeatureRegistry::HEALTH_FITNESS)
        ->toHaveKey('route', 'fitness.phases')
        ->toHaveKey('ability', 'access-fitness');
    expect($visible[FeatureRegistry::BODY_PROGRESS])
        ->toHaveKey('parent', FeatureRegistry::HEALTH_FITNESS)
        ->toHaveKey('route', 'fitness.body-progress')
        ->toHaveKey('ability', 'access-fitness');
    expect($visible[FeatureRegistry::EXERCISE_LIBRARY])
        ->toHaveKey('parent', FeatureRegistry::HEALTH_FITNESS)
        ->toHaveKey('route', 'fitness.exercises')
        ->toHaveKey('ability', 'access-fitness');
    expect($visible[FeatureRegistry::DAILY_JOURNAL])
        ->toHaveKey('route', 'journal.index')
        ->toHaveKey('ability', 'access-journal')
        ->not->toHaveKey('parent');
    expect($visible[FeatureRegistry::HABITS])
        ->toHaveKey('route', 'habits.index')
        ->toHaveKey('ability', 'access-habits')
        ->not->toHaveKey('parent');
    $this->assertDatabaseEmpty('user_feature_preferences');
});

test('released modules follow defaults and saved overrides when their parent domain is visible', function () {
    $user = User::factory()->create();
    $registry = app(FeatureRegistry::class);
    $domain = FeatureRegistry::HEALTH_FITNESS;
    $module = [...$registry->all()[$domain], 'parent' => $domain];
    config()->set('workspace.features', [
        ...$registry->all(),
        'test_default_visible' => $module,
        'test_default_hidden' => [...$module, 'default_visible' => false],
        'test_opt_in' => [...$module, 'default_visible' => false],
        'test_opt_out' => $module,
        'test_unavailable' => [...$module, 'available' => false],
        'test_orphaned' => [...$module, 'parent' => 'retired_domain'],
    ]);
    UserFeaturePreference::factory()->for($user)->create(['feature_key' => 'retired_module', 'is_enabled' => true]);
    UserFeaturePreference::factory()->for($user)->create(['feature_key' => 'test_unavailable', 'is_enabled' => true]);

    $registry->setVisibility($user, 'test_opt_in', true);
    $registry->setVisibility($user, 'test_opt_out', false);

    expect(array_keys($registry->visibleTo($user)))->toBe([$domain, FeatureRegistry::FITNESS_PROFILE, FeatureRegistry::FITNESS_GOALS, FeatureRegistry::FITNESS_PHASES, FeatureRegistry::BODY_PROGRESS, FeatureRegistry::EXERCISE_LIBRARY, FeatureRegistry::WORKOUT_PROGRAMS, FeatureRegistry::WORKOUTS, FeatureRegistry::FOOD_LIBRARY, FeatureRegistry::FOOD_DIARY, FeatureRegistry::DAILY_JOURNAL, FeatureRegistry::HABITS, 'test_default_visible', 'test_opt_in']);
});

test('hiding and restoring a domain preserves individual module choices', function () {
    $user = User::factory()->create();
    $registry = app(FeatureRegistry::class);
    $domain = FeatureRegistry::HEALTH_FITNESS;
    $module = [...$registry->all()[$domain], 'parent' => $domain];
    config()->set('workspace.features', [
        ...$registry->all(),
        'test_enabled' => [...$module, 'default_visible' => false],
        'test_hidden' => $module,
    ]);
    $enabled = UserFeaturePreference::factory()->for($user)->create(['feature_key' => 'test_enabled', 'is_enabled' => true]);
    $hidden = UserFeaturePreference::factory()->for($user)->create(['feature_key' => 'test_hidden']);

    $registry->setVisibility($user, $domain, false);
    expect(array_keys($registry->visibleTo($user)))->toBe([FeatureRegistry::DAILY_JOURNAL, FeatureRegistry::HABITS]);

    $registry->setVisibility($user, $domain, true);

    expect(array_keys($registry->visibleTo($user)))->toBe([$domain, FeatureRegistry::FITNESS_PROFILE, FeatureRegistry::FITNESS_GOALS, FeatureRegistry::FITNESS_PHASES, FeatureRegistry::BODY_PROGRESS, FeatureRegistry::EXERCISE_LIBRARY, FeatureRegistry::WORKOUT_PROGRAMS, FeatureRegistry::WORKOUTS, FeatureRegistry::FOOD_LIBRARY, FeatureRegistry::FOOD_DIARY, FeatureRegistry::DAILY_JOURNAL, FeatureRegistry::HABITS, 'test_enabled']);
    expect($enabled->refresh()->is_enabled)->toBeTrue();
    expect($hidden->refresh()->is_enabled)->toBeFalse();
    $this->assertDatabaseCount('user_feature_preferences', 2);
});

test('unavailable and unregistered keys cannot be enabled', function (string $key, string $message) {
    $user = User::factory()->create();
    $registry = app(FeatureRegistry::class);
    config()->set('workspace.features.test_unavailable', [
        ...$registry->all()[FeatureRegistry::HEALTH_FITNESS],
        'parent' => FeatureRegistry::HEALTH_FITNESS,
        'available' => false,
    ]);

    expect(fn () => $registry->setVisibility($user, $key, true))->toThrow(ValidationException::class, $message);

    $this->assertDatabaseEmpty('user_feature_preferences');
})->with([
    'unavailable module' => ['test_unavailable', 'This workspace feature is currently unavailable.'],
    'unregistered roadmap item' => ['workout_history', 'Unknown workspace feature.'],
    'wrong case' => ['Health_Fitness', 'Unknown workspace feature.'],
]);

test('a user can store only one override per feature', function () {
    $preference = UserFeaturePreference::factory()->create();

    expect(fn () => UserFeaturePreference::factory()->for($preference->user)->create())
        ->toThrow(UniqueConstraintViolationException::class);
});

test('deleting a user cascades only their feature preferences', function () {
    $preference = UserFeaturePreference::factory()->create();
    $otherPreference = UserFeaturePreference::factory()->create();

    $preference->user->delete();

    $this->assertModelMissing($preference);
    $this->assertModelExists($otherPreference);
});
