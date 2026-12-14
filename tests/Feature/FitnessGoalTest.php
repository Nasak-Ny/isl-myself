<?php

use App\Actions\SaveFitnessGoal;
use App\Models\FitnessGoalTarget;
use App\Models\Goal;
use App\Models\User;
use App\Models\UserPreference;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

test('an onboarded account can create multiple private custom goals and edit optional details', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 10:30:00'));
    $user = User::factory()->onboarded()->create();
    $this->actingAs($user)->get(route('fitness.goals'))->assertOk()->assertSeeText('No goals with this status');

    $page = Livewire::test('pages::fitness.goals')
        ->call('newGoal')->assertSet('startDate', '2026-06-01')
        ->set('title', '  Walk most mornings  ')
        ->set('targetValue', '85')->call('save')
        ->assertHasNoErrors()->assertDispatched('toast-show', slots: ['text' => 'Goal saved.']);
    $goal = $user->goals()->sole();
    expect($goal->title)->toBe('Walk most mornings')
        ->and($goal->domain_key)->toBe(FeatureRegistry::HEALTH_FITNESS)
        ->and($goal->status)->toBe('active')
        ->and($goal->notes)->toBeNull()
        ->and($goal->target_date)->toBeNull();
    $this->assertDatabaseHas('goals', ['id' => $goal->id, 'start_date' => '2026-06-01']);

    $page->call('newGoal')->set('title', 'Build consistency')->call('save')->assertHasNoErrors();
    $page->call('edit', $goal->id)
        ->assertSet('editorBaseline.values.title', 'Walk most mornings')
        ->set('title', 'Walk before work')
        ->set('notes', '<b>Personal note</b>')
        ->set('startDate', '2026-05-01')
        ->set('targetDate', '2026-07-15')
        ->call('save')->assertHasNoErrors()->assertSet('editorBaseline', null);

    $this->get(route('fitness.goals'))->assertOk()
        ->assertSeeText(['Walk before work', 'Build consistency', '01/06/2026', '15/07/2026'])
        ->assertSeeHtml('&lt;b&gt;Personal note&lt;/b&gt;')
        ->assertDontSeeHtml('<b>Personal note</b>');
    expect($goal->refresh()->start_date->toDateString())->toBe('2026-06-01');
    $this->assertDatabaseEmpty('fitness_goal_targets');
});

test('goal forms reject invalid details without saving a record', function (string $field, mixed $value, string $rule) {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 10:30:00'));
    $user = User::factory()->onboarded()->create();

    Livewire::actingAs($user)->test('pages::fitness.goals')->set('title', 'Build consistency')
        ->set($field, $value)->call('save')->assertHasErrors([$field => $rule]);

    $this->assertDatabaseEmpty('goals');
})->with([
    'missing title' => ['title', '   ', 'required'],
    'long title' => ['title', str_repeat('a', 121), 'max'],
    'long notes' => ['notes', str_repeat('a', 2001), 'max'],
    'unsupported kind' => ['kind', 'exercise_streak', 'in'],
    'future start' => ['startDate', '2026-06-02', 'before_or_equal'],
    'historically invalid date' => ['startDate', '0999-12-31', 'after_or_equal'],
    'impossible start' => ['startDate', '2026-02-30', 'date_format'],
    'invalid deadline' => ['targetDate', '02/07/2026', 'date_format'],
    'deadline before start' => ['targetDate', '2026-05-31', 'after_or_equal'],
]);

test('numeric goal conditions store exact canonical values and perform one rounding operation', function (string $kind, string $system, string $comparison, string $value, ?string $upper, string $canonical, ?string $canonicalUpper) {
    $user = User::factory()->onboarded()->create();
    UserPreference::factory()->for($user)->create(['measurement_system' => $system]);
    $page = Livewire::actingAs($user)->test('pages::fitness.goals')
        ->set('title', 'Measurement goal')
        ->set('kind', $kind)
        ->set('comparison', $comparison)
        ->set('targetValue', $value)
        ->set('targetUpperValue', $upper)
        ->call('save')->assertHasNoErrors();

    $goal = $user->goals()->sole();
    $target = $goal->targets()->sole();
    expect($target->comparison)->toBe($comparison)
        ->and($target->target_value)->toBe($canonical)
        ->and($target->target_upper_value)->toBe($canonicalUpper)
        ->and($target->effective_from->toDateString())->toBe($goal->start_date->toDateString());
    $page->call('edit', $goal->id)->call('save')->assertHasNoErrors();
    expect($goal->targets()->count())->toBe(1);
})->with([
    'metric minimum' => ['body_weight', 'metric', 'at_least', '20', '123', '20.00', null],
    'metric maximum waist' => ['waist_circumference', 'metric', 'at_most', '300', null, '300.00', null],
    'metric range' => ['body_weight', 'metric', 'range', '60.25', '62.75', '60.25', '62.75'],
    'imperial pounds range' => ['body_weight', 'imperial', 'range', '150', '160.25', '68.04', '72.69'],
    'imperial waist' => ['waist_circumference', 'imperial', 'at_most', '30.125', null, '76.52', null],
    'imperial weight bound roundtrip' => ['body_weight', 'imperial', 'at_least', '44.093', null, '20.00', null],
    'imperial waist bound roundtrip' => ['waist_circumference', 'imperial', 'at_most', '118.11', null, '300.00', null],
]);

test('invalid measurements and target comparisons are rejected without a partial goal', function (string $kind, string $system, string $comparison, mixed $value, mixed $upper, string $error) {
    $user = User::factory()->onboarded()->create();
    UserPreference::factory()->for($user)->create(['measurement_system' => $system]);

    Livewire::actingAs($user)->test('pages::fitness.goals')->set('title', 'Measurement goal')
        ->set('kind', $kind)->set('comparison', $comparison)->set('targetValue', $value)->set('targetUpperValue', $upper)
        ->call('save')->assertHasErrors([$error]);
    $this->assertDatabaseEmpty('goals');
    $this->assertDatabaseEmpty('fitness_goal_targets');
})->with([
    'unknown comparison' => ['body_weight', 'metric', 'equal', '65', null, 'comparison'],
    'required single value' => ['body_weight', 'metric', 'at_least', null, null, 'targetValue'],
    'required upper' => ['body_weight', 'metric', 'range', '65', null, 'targetUpperValue'],
    'reversed range' => ['body_weight', 'metric', 'range', '70', '60', 'targetUpperValue'],
    'equal after rounding' => ['waist_circumference', 'imperial', 'range', '30', '30.001', 'targetUpperValue'],
    'zero' => ['body_weight', 'metric', 'at_most', '0', null, 'targetValue'],
    'negative' => ['body_weight', 'metric', 'at_least', '-60', null, 'targetValue'],
    'nonfinite' => ['body_weight', 'metric', 'at_least', 'NaN', null, 'targetValue'],
    'exponent notation' => ['body_weight', 'metric', 'at_least', '6e1', null, 'targetValue'],
    'malformed' => ['waist_circumference', 'metric', 'at_least', '60cm', null, 'targetValue'],
    'too many decimals' => ['body_weight', 'metric', 'at_least', '62.345', null, 'targetValue'],
    'weight below range' => ['body_weight', 'metric', 'at_least', '19.99', null, 'targetValue'],
    'waist below range' => ['waist_circumference', 'metric', 'at_least', '29.99', null, 'targetValue'],
    'weight above range' => ['body_weight', 'metric', 'at_most', '500.01', null, 'targetValue'],
    'waist above range' => ['waist_circumference', 'metric', 'at_most', '300.01', null, 'targetValue'],
    'imperial below range before rounding' => ['body_weight', 'imperial', 'at_most', '44.092', null, 'targetValue'],
    'imperial above range before rounding' => ['waist_circumference', 'imperial', 'at_most', '118.111', null, 'targetValue'],
]);

test('target revisions use fixed dates and the latest same-day version is effective', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 00:30:00'));
    $user = User::factory()->onboarded()->create();
    $preferences = UserPreference::factory()->for($user)->create(['timezone' => 'America/Los_Angeles']);
    $page = Livewire::actingAs($user)->test('pages::fitness.goals')
        ->assertSet('startDate', '2026-05-31')
        ->set('startDate', '2026-05-29')->set('title', 'Reach a body weight')
        ->set('kind', 'body_weight')->set('targetValue', '64')->call('save')->assertHasNoErrors();
    $goal = $user->goals()->sole();
    $initial = $goal->targets()->sole();

    $page->call('edit', $goal->id)->set('targetValue', '65')->call('save')->assertHasNoErrors();
    $page->call('edit', $goal->id)->set('targetValue', '66')->call('save')->assertHasNoErrors();
    $page->call('showHistory', $goal->id)->assertSeeText(['Effective 29/05/2026', 'Effective 31/05/2026', 'At least 65 kg']);

    expect($goal->targetOn('2026-05-28'))->toBeNull()
        ->and($goal->targetOn('2026-05-30')->id)->toBe($initial->id)
        ->and($goal->targetOn('2026-05-31')->target_value)->toBe('66.00')
        ->and($initial->refresh()->target_value)->toBe('64.00');
    $this->assertDatabaseHas('fitness_goal_targets', ['id' => $initial->id, 'effective_from' => '2026-05-29']);

    $preferences->update(['timezone' => 'Asia/Phnom_Penh', 'measurement_system' => 'imperial']);
    $user->unsetRelation('preferences');
    Livewire::test('pages::fitness.goals')->call('edit', $goal->id)->assertSet('targetValue', '145.505')
        ->call('save')->assertHasNoErrors();
    expect($goal->targets()->count())->toBe(3)
        ->and($goal->targetOn('2026-05-31')->target_value)->toBe('66.00');
});

test('the current target uses the effective date even if a previous timezone put a revision on a later day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01T00:30:00+07:00'));
    $user = User::factory()->onboarded()->create();
    $preference = UserPreference::factory()->for($user)->create();
    $goal = Goal::factory()->for($user)->create(['kind' => 'body_weight', 'start_date' => '2026-05-28']);
    FitnessGoalTarget::factory()->for($goal)->create(['effective_from' => '2026-05-28', 'target_value' => '60.00']);
    FitnessGoalTarget::factory()->for($goal)->create(['effective_from' => '2026-06-01', 'target_value' => '65.00']);

    $this->actingAs($user)->get(route('fitness.goals'))->assertOk()->assertSeeText('At least 65 kg');
    $preference->update(['timezone' => 'America/Los_Angeles']);
    $user->unsetRelation('preferences');
    $this->get(route('fitness.goals'))->assertOk()->assertSeeText('At least 60 kg')->assertDontSeeText('At least 65 kg');
    expect($goal->targetOn('2026-06-01')->target_value)->toBe('65.00');
});

test('switching units while a measurement form is open prevents ambiguous writes', function () {
    $user = User::factory()->onboarded()->create();
    $preferences = UserPreference::factory()->for($user)->create();
    $page = Livewire::actingAs($user)->test('pages::fitness.goals')->set('title', 'Measurement goal')
        ->set('kind', 'body_weight')->set('targetValue', '62');

    $preferences->update(['measurement_system' => 'imperial']);
    $page->call('save')->assertHasErrors(['goal']);
    $this->assertDatabaseEmpty('goals');
});

test('a failed target insert rolls back creation and goal edits', function () {
    $user = User::factory()->onboarded()->create();
    $action = app(SaveFitnessGoal::class);
    $date = $user->preferences->localDate()->toDateString();
    $details = ['title' => 'Goal with initial target', 'notes' => null, 'target_date' => null];
    $target = ['comparison' => 'at_least', 'target_value' => '60.00', 'target_upper_value' => null];
    $action->execute($user, null, 'body_weight', $date, $details, $target, $date);
    $existing = $user->goals()->sole();
    FitnessGoalTarget::creating(function (): never {
        throw new RuntimeException('Target insert failed');
    });

    expect(fn () => $action->execute($user, null, 'body_weight', $date, $details, $target, $date))
        ->toThrow(RuntimeException::class, 'Target insert failed');
    expect(fn () => $action->execute($user, $existing->id, 'body_weight', $date, [...$details, 'title' => 'Changed title'], [...$target, 'target_value' => '65.00'], $date))
        ->toThrow(RuntimeException::class, 'Target insert failed');

    $this->assertDatabaseCount('goals', 1);
    $this->assertDatabaseCount('fitness_goal_targets', 1);
    expect($existing->refresh()->title)->toBe('Goal with initial target')
        ->and($existing->targets()->sole()->target_value)->toBe('60.00');
});

test('goal lifecycle permits the intended transitions and sets the appropriate timestamps', function (string $from, string $to) {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 12:00:00'));
    $user = User::factory()->onboarded()->create();
    $completedAt = $from === 'completed' ? '2026-05-30 12:00:00' : null;
    $goal = Goal::factory()->for($user)->create(['status' => $from, 'completed_at' => $completedAt]);

    Livewire::actingAs($user)->test('pages::fitness.goals')
        ->call('changeStatus', $goal->id, $to)->assertHasNoErrors()
        ->call('filter', $to)->assertSeeText($goal->title);
    $goal->refresh();
    expect($goal->status)->toBe($to)
        ->and($goal->completed_at?->toDateTimeString())->toBe($to === 'completed' ? '2026-06-01 12:00:00' : $completedAt)
        ->and($goal->archived_at?->toDateTimeString())->toBe($to === 'archived' ? '2026-06-01 12:00:00' : null);
})->with([
    ['active', 'paused'],
    ['paused', 'active'],
    ['active', 'completed'],
    ['paused', 'completed'],
    ['active', 'archived'],
    ['paused', 'archived'],
    ['completed', 'archived'],
]);

test('disallowed transitions leave status and timestamps intact', function (string $from, string $to) {
    $user = User::factory()->onboarded()->create();
    $goal = Goal::factory()->for($user)->create(['status' => $from]);

    Livewire::actingAs($user)->test('pages::fitness.goals')->call('changeStatus', $goal->id, $to)
        ->assertHasErrors(['lifecycle'])->assertSeeText('This goal cannot move to that status.');
    expect($goal->refresh()->status)->toBe($from)
        ->and($goal->completed_at)->toBeNull()
        ->and($goal->archived_at)->toBeNull();
})->with([
    ['active', 'failed'],
    ['completed', 'paused'],
    ['completed', 'active'],
    ['archived', 'active'],
    ['archived', 'completed'],
]);

test('missed deadlines leave goals active and repeated completion and archive keep original timestamps', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 12:00:00'));
    $user = User::factory()->onboarded()->create();
    $goal = Goal::factory()->for($user)->create(['start_date' => '2026-05-20', 'target_date' => '2026-05-31']);

    $page = Livewire::actingAs($user)->test('pages::fitness.goals')->assertSeeText($goal->title);
    expect($goal->refresh()->status)->toBe('active');
    $page->call('changeStatus', $goal->id, 'completed')->assertHasNoErrors();
    $this->travel(1)->day();
    $page->call('changeStatus', $goal->id, 'completed')->assertHasNoErrors()
        ->call('changeStatus', $goal->id, 'archived')->assertHasNoErrors();
    $this->travel(1)->day();
    $page->call('changeStatus', $goal->id, 'archived')->assertHasNoErrors();
    expect($goal->refresh()->completed_at->toDateTimeString())->toBe('2026-06-01 12:00:00')
        ->and($goal->archived_at->toDateTimeString())->toBe('2026-06-02 12:00:00');
});

test('a goal opened for editing cannot be changed after completion or archive', function (string $status) {
    $user = User::factory()->onboarded()->create();
    $goal = Goal::factory()->for($user)->create(['kind' => 'waist_circumference']);
    $target = FitnessGoalTarget::factory()->for($goal)->create(['target_value' => '75.00']);

    $stale = Livewire::actingAs($user)->test('pages::fitness.goals')->call('edit', $goal->id)->set('targetValue', '78');
    Livewire::test('pages::fitness.goals')->call('changeStatus', $goal->id, $status)->assertHasNoErrors();
    $stale->call('save')->assertHasErrors(['goal']);
    Livewire::test('pages::fitness.goals')->call('edit', $goal->id)->assertForbidden();
    expect($goal->targets()->sole()->id)->toBe($target->id);
    expect($target->refresh()->target_value)->toBe('75.00');
})->with(['completed', 'archived']);

test('paused goals remain editable and the type cannot be changed after creation', function () {
    $user = User::factory()->onboarded()->create();
    $goal = Goal::factory()->for($user)->create(['kind' => 'body_weight', 'status' => 'paused']);
    FitnessGoalTarget::factory()->for($goal)->create();
    $page = Livewire::actingAs($user)->test('pages::fitness.goals')->call('edit', $goal->id)
        ->set('kind', 'waist_circumference')->set('targetValue', '75')->call('save')->assertHasErrors(['kind' => 'in']);
    $page->set('kind', 'body_weight')->call('save')->assertHasNoErrors();
    expect($goal->refresh()->kind)->toBe('body_weight')
        ->and($goal->status)->toBe('paused')
        ->and($goal->targets()->count())->toBe(2);
});

test('the route and component require sign in and completed onboarding', function () {
    $this->get(route('fitness.goals'))->assertRedirect(route('login'));
    Livewire::test('pages::fitness.goals')->assertForbidden();

    $user = User::factory()->create();
    $this->actingAs($user)->get(route('fitness.goals'))->assertRedirect(route('onboarding.index'));
    Livewire::test('pages::fitness.goals')->assertForbidden();
});

test('unverified goals access follows the existing local bypass only', function (string $environment) {
    $user = User::factory()->onboarded()->unverified()->create();
    $this->actingAs($user);
    app()->detectEnvironment(fn (): string => $environment);

    if ($environment === 'local') {
        $this->get(route('fitness.goals'))->assertOk();
        Livewire::test('pages::fitness.goals')->set('title', 'Local goal')->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('goals', ['user_id' => $user->id, 'title' => 'Local goal']);
        expect($user->refresh()->email_verified_at)->toBeNull();
    } else {
        $this->get(route('fitness.goals'))->assertRedirect(route('verification.notice'));
        Livewire::test('pages::fitness.goals')->assertForbidden();
        $this->assertDatabaseEmpty('goals');
    }
})->with(['local', 'production', 'staging']);

test('goals and target history are scoped to their owner and the fitness domain', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $visible = Goal::factory()->for($owner)->create(['title' => 'My visible goal']);
    $foreign = Goal::factory()->for($other)->create(['title' => 'Private goal', 'kind' => 'body_weight']);
    $otherDomain = Goal::factory()->for($owner)->create(['title' => 'Out-of-domain goal', 'domain_key' => 'personal_life', 'kind' => 'body_weight']);
    $target = FitnessGoalTarget::factory()->for($foreign)->create(['target_value' => '450.00']);

    $this->actingAs($owner)->get(route('fitness.goals'))->assertOk()->assertSeeText($visible->title)
        ->assertDontSeeText([$foreign->title, $otherDomain->title, '450 kg']);
    foreach ([$foreign, $otherDomain] as $goal) {
        expect(Gate::forUser($owner)->inspect('view', $goal)->status())->toBe(404);
        Livewire::test('pages::fitness.goals')->call('edit', $goal->id)->assertNotFound();
        Livewire::test('pages::fitness.goals')->call('showHistory', $goal->id)->assertNotFound();
        Livewire::test('pages::fitness.goals')->call('changeStatus', $goal->id, 'archived')->assertNotFound();
        expect($goal->fresh()->status)->toBe('active');
    }
    expect($target->refresh()->target_value)->toBe('450.00');
});

test('stale goal components cannot write after an account switch or loss of fitness eligibility', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $goal = Goal::factory()->for($owner)->create(['title' => 'Keep my title']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.goals')->call('edit', $goal->id)->set('title', 'Unauthorized edit');
    $openPage = Livewire::test('pages::fitness.goals');
    Livewire::actingAs($other);
    $page->call('save')->assertForbidden();

    Livewire::actingAs($owner);
    Gate::define('access-fitness', fn (User $user): bool => false);
    $openPage->call('changeStatus', $goal->id, 'completed')->assertForbidden();
    expect($goal->refresh()->title)->toBe('Keep my title')
        ->and($goal->status)->toBe('active');
});

test('account deletion cascades through goals and all their target revisions', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $goal = Goal::factory()->for($owner)->create(['kind' => 'body_weight']);
    $target = FitnessGoalTarget::factory()->for($goal)->create();
    $revision = FitnessGoalTarget::factory()->for($goal)->create(['target_value' => '70.00']);
    $otherGoal = Goal::factory()->for($other)->create();

    $owner->delete();

    $this->assertModelMissing($goal);
    $this->assertModelMissing($target);
    $this->assertModelMissing($revision);
    $this->assertModelExists($otherGoal);
});

test('goal lists are paginated and the status filter resets pagination', function () {
    $user = User::factory()->onboarded()->create();
    $first = Goal::factory()->for($user)->create(['title' => 'First of nine active goals']);
    $paused = Goal::factory()->for($user)->create(['title' => 'A paused goal', 'status' => 'paused']);
    Goal::factory()->for($user)->count(8)->create();

    Livewire::actingAs($user)->test('pages::fitness.goals')->assertDontSeeText($first->title)
        ->call('nextPage')->assertSeeText($first->title)
        ->call('filter', 'paused')->assertSeeText($paused->title)->assertDontSeeText($first->title);
});

test('workspace counts only the owners active goals and visibility never removes records or direct access', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    Goal::factory()->for($other)->count(3)->create();
    $goal = Goal::factory()->for($owner)->create(['title' => 'Visible active goal']);
    Goal::factory()->for($owner)->create(['status' => 'paused']);
    $link = 'href="'.route('fitness.goals').'"';
    $this->actingAs($owner)->get(route('fitness.index'))->assertOk()->assertSeeHtml($link)->assertSeeText('Active goals: 1');

    $modules = Livewire::test('pages::settings.modules')->assertSet('visibility.fitness_goals', true);
    $modules->call('saveVisibility', 'fitness_goals', false)->assertReturned(true);
    $this->get(route('fitness.index'))->assertOk()->assertDontSeeHtml($link)->assertDontSeeText('Active goals: 1');
    $this->get(route('fitness.goals'))->assertOk()->assertSeeText($goal->title);

    $modules->call('saveVisibility', 'health_fitness', false)->assertReturned(true)
        ->call('saveVisibility', 'fitness_goals', true)->assertReturned(true);
    $this->get(route('fitness.index'))->assertOk()->assertDontSeeHtml($link);
    $this->get(route('dashboard'))->assertOk()->assertDontSeeHtml($link);
    Livewire::test('pages::settings.modules')->assertSet('visibility.fitness_goals', true)
        ->call('saveVisibility', 'health_fitness', true)->assertReturned(true);
    $this->get(route('fitness.index'))->assertSeeHtml($link);
    $this->get(route('dashboard'))->assertSeeHtml($link);
    $this->assertModelExists($goal);
});

test('the Khmer goals page translates labels and validation without translating user content', function () {
    $user = User::factory()->onboarded()->create(['locale' => 'km']);
    UserPreference::factory()->for($user)->create(['measurement_system' => 'imperial']);
    $goal = Goal::factory()->for($user)->create(['title' => 'Keep my text', 'kind' => 'waist_circumference']);
    FitnessGoalTarget::factory()->for($goal)->create(['target_value' => '76.20']);
    $this->actingAs($user)->get(route('fitness.goals'))->assertOk()
        ->assertSeeHtml('<html lang="km"')->assertSeeText(['គោលដៅកាយសម្បទា', 'Keep my text', '30 អ៊ីញ'])
        ->assertSee(route('appearance.edit'));
    Livewire::test('pages::fitness.goals')->call('newGoal')->set('kind', 'waist_circumference')
        ->assertSeeText('តម្លៃគោលដៅ (អ៊ីញ)')
        ->call('save')->assertHasErrors(['title' => 'required'])
        ->assertSeeText('សូមបំពេញវាល ចំណងជើងគោលដៅ។');
});
