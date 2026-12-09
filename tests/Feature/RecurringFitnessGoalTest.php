<?php

use App\Models\Goal;
use App\Models\User;
use App\Support\RecurringGoalCalendar;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

function createRecurringFitnessGoal(User $user, string $frequency = 'daily'): Goal
{
    Livewire::actingAs($user)->test('pages::fitness.goals')
        ->call('newGoal')->assertSet('frequency', 'once')
        ->set('title', 'Take an evening walk')->set('frequency', $frequency)
        ->call('save')->assertHasNoErrors();

    return $user->goals()->latest('id')->firstOrFail();
}

test('custom goals preview the partial first week and period completion leaves the goal active', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-04 10:00:00'));
    $owner = User::factory()->onboarded()->create();
    $goal = createRecurringFitnessGoal($owner, 'weekly');

    expect($goal->start_date->toDateString())->toBe('2026-03-04')
        ->and($goal->recurrence_timezone)->toBe('Asia/Phnom_Penh')
        ->and($goal->scheduleWindows()->sole()->frequency)->toBe('weekly')
        ->and($goal->targets()->count())->toBe(0);

    $page = Livewire::test('pages::fitness.goals')->assertSee('04/03/2026 – 08/03/2026');
    $window = $goal->scheduleWindows()->sole();
    $page->call('checkIn', $goal->id, $window->id, '2026-03-02', 0, true)
        ->assertHasNoErrors()->assertSeeText('Undo completion');

    $page->call('showHistory', $goal->id)->assertSee('Completion history')
        ->assertSee('04/03/2026 – 08/03/2026');
    expect(RecurringGoalCalendar::history($goal)->items()[0]['state'])->toBe('Completed')
        ->and($goal->fresh()->status)->toBe('active')
        ->and($goal->fresh()->completed_at)->toBeNull()
        ->and($goal->periodCompletions()->sole()->period_end->toDateString())->toBe('2026-03-09');
    $this->actingAs($owner)->get(route('fitness.index'))->assertOk()->assertSeeText($goal->title);

    $page->call('changeStatus', $goal->id, 'completed')->assertHasErrors('lifecycle');
});

test('repeat schedules are limited to supported custom goals and the mode cannot be changed', function () {
    $owner = User::factory()->onboarded()->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.goals')
        ->call('newGoal')->set('title', 'Weekly goal')->set('frequency', 'monthly')
        ->call('save')->assertHasErrors('frequency');
    $page->set('kind', 'body_weight')->set('frequency', 'weekly')
        ->call('save')->assertHasErrors('frequency');
    expect($owner->goals()->count())->toBe(0);

    $once = Goal::factory()->for($owner)->create(['kind' => 'custom']);
    $page->call('edit', $once->id)->set('frequency', 'daily')
        ->call('save')->assertHasErrors('frequency');

    $recurring = createRecurringFitnessGoal($owner);
    $page->call('edit', $recurring->id)->set('frequency', 'once')
        ->call('save')->assertHasErrors('frequency');
    expect($once->fresh()->recurrence_timezone)->toBeNull()
        ->and($recurring->scheduleWindows()->count())->toBe(1);
});

test('the Khmer form tracks recurrence as part of the protected draft and translates the history', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $this->actingAs($owner)->get(route('fitness.goals'))->assertOk();
    $page = Livewire::test('pages::fitness.goals')->call('newGoal')
        ->assertSeeText('ធ្វើឡើងវិញ')->assertSet('editorBaseline.values.frequency', 'once')
        ->set('title', 'Walk after lunch')->set('frequency', 'weekly')
        ->assertSeeText('រយៈពេលដំបូង')->call('save')->assertHasNoErrors()
        ->assertSet('editorBaseline', null);

    $page->call('showHistory', $owner->goals()->sole()->id)
        ->assertSeeText('ប្រវត្តិនៃការបញ្ចប់')->assertSeeText('មិនទាន់មានប្រវត្តិនៃការបញ្ចប់ទេ។');
});

test('a stored timezone governs daily rollover across daylight saving and preference changes', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-08 00:00:00', 'America/New_York'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->create(['timezone' => 'America/New_York']);
    $goal = createRecurringFitnessGoal($owner);
    $window = $goal->scheduleWindows()->sole();
    $owner->preferences()->update(['timezone' => 'Asia/Phnom_Penh']);

    $page = Livewire::test('pages::fitness.goals')->assertSeeText('America/New_York');
    $this->travelTo(CarbonImmutable::parse('2026-03-08 23:59:59', 'America/New_York'));
    $page->call('checkIn', $goal->id, $window->id, '2026-03-08', 0, true)->assertHasNoErrors();

    $this->travelTo(CarbonImmutable::parse('2026-03-09 00:00:00', 'America/New_York'));
    $page->call('checkIn', $goal->id, $window->id, '2026-03-08', 1, false)->assertHasErrors('checkIn')
        ->call('checkIn', $goal->id, $window->id, '2026-03-09', 0, true)->assertHasNoErrors();
    expect($goal->periodCompletions()->orderBy('period_start')->get()->map(fn ($record) => $record->period_start->toDateString())->all())
        ->toBe(['2026-03-08', '2026-03-09']);
});

test('undo preserves a revision that rejects duplicate and replayed check-ins', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-04 10:00:00'));
    $goal = createRecurringFitnessGoal(User::factory()->onboarded()->create());
    $args = [$goal->id, $goal->scheduleWindows()->sole()->id, '2026-03-04'];
    $page = Livewire::test('pages::fitness.goals');

    $page->call('checkIn', ...[...$args, 0, false])->assertHasErrors('checkIn')
        ->call('checkIn', ...[...$args, 0, true])->assertHasNoErrors()
        ->call('checkIn', ...[...$args, 0, true])->assertHasErrors('checkIn')
        ->call('checkIn', ...[...$args, 1, false])->assertHasNoErrors()
        ->call('checkIn', ...[...$args, 0, true])->assertHasErrors('checkIn')
        ->call('checkIn', ...[...$args, 1, false])->assertHasErrors('checkIn');
    expect($goal->periodCompletions()->sole()->completed_at)->toBeNull()
        ->and(RecurringGoalCalendar::history($goal)->items())->toBe([]);

    $page->call('checkIn', ...[...$args, 2, true])->assertHasNoErrors();
    expect($goal->periodCompletions()->sole()->revision)->toBe(3);
});

test('frequency changes take effect at local Monday without rewriting completed or missed history', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-04 10:00:00', 'America/New_York'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->create(['timezone' => 'America/New_York']);
    $goal = createRecurringFitnessGoal($owner);
    $original = $goal->scheduleWindows()->sole();
    $page = Livewire::test('pages::fitness.goals')->call('checkIn', $goal->id, $original->id, '2026-03-04', 0, true)
        ->assertHasNoErrors()->call('edit', $goal->id);
    $stale = Livewire::test('pages::fitness.goals')->call('edit', $goal->id);

    $page->set('frequency', 'weekly')->call('save')->assertHasNoErrors();
    $stale->set('title', 'Stale edit')->call('save')->assertHasErrors('frequency');
    expect($goal->fresh()->title)->toBe('Take an evening walk');
    $pending = $goal->scheduleWindows()->latest('starts_at')->firstOrFail();
    expect($pending->starts_at->toDateTimeString())->toBe('2026-03-09 11:00:00')
        ->and($original->fresh()->ends_at->equalTo($pending->starts_at))->toBeTrue();

    $this->travelTo(CarbonImmutable::parse('2026-03-08 23:59:59', 'America/New_York'));
    $page->call('checkIn', $goal->id, $original->id, '2026-03-08', 0, true)->assertHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2026-03-09 00:00:00', 'America/New_York'));
    $page->call('checkIn', $goal->id, $original->id, '2026-03-08', 1, false)->assertHasErrors('checkIn')
        ->call('checkIn', $goal->id, $pending->id, '2026-03-09', 0, true)->assertHasNoErrors();
    $history = RecurringGoalCalendar::history($goal)->items();
    expect(array_column($history, 'state'))->toBe(['Completed', 'Completed', 'Not recorded', 'Not recorded', 'Not recorded', 'Completed'])
        ->and($history[0]['end']->toDateString())->toBe('2026-03-16')
        ->and($history[1]['end']->toDateString())->toBe('2026-03-09');
});

test('pause and immediate resume keep one weekly completion and skip elapsed paused periods', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-04 10:00:00'));
    $goal = createRecurringFitnessGoal(User::factory()->onboarded()->create(), 'weekly');
    $first = $goal->scheduleWindows()->sole();
    $page = Livewire::test('pages::fitness.goals')
        ->call('checkIn', $goal->id, $first->id, '2026-03-02', 0, true)->assertHasNoErrors();

    $this->travelTo(CarbonImmutable::parse('2026-03-05 15:00:00'));
    $page->call('changeStatus', $goal->id, 'paused')->assertHasNoErrors()
        ->call('checkIn', $goal->id, $first->id, '2026-03-02', 1, false)->assertHasErrors('checkIn')
        ->call('changeStatus', $goal->id, 'active')->assertHasNoErrors()->assertSeeText('Undo completion');
    $resumed = $goal->scheduleWindows()->latest('id')->firstOrFail();
    $page->call('checkIn', $goal->id, $resumed->id, '2026-03-02', 0, true)->assertHasErrors('checkIn');
    expect($goal->periodCompletions()->count())->toBe(1);

    $this->travelTo(CarbonImmutable::parse('2026-03-07 15:00:00'));
    $page->call('changeStatus', $goal->id, 'paused')->assertHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2026-03-18 15:00:00'));
    $page->call('changeStatus', $goal->id, 'active')->assertHasNoErrors()->assertSeeText('Mark done');
    $latest = $goal->scheduleWindows()->latest('id')->firstOrFail();
    $page->call('checkIn', $goal->id, $latest->id, '2026-03-16', 0, true)->assertHasNoErrors();

    $this->travelTo(CarbonImmutable::parse('2026-03-25 15:00:00'));
    $page->call('edit', $goal->id)->set('frequency', 'daily')->call('save')->assertHasNoErrors()
        ->call('changeStatus', $goal->id, 'archived')->assertHasNoErrors()
        ->call('filter', 'archived')->call('showHistory', $goal->id)->assertSeeText('Skipped');
    expect(array_column(RecurringGoalCalendar::history($goal->fresh())->items(), 'state'))
        ->toBe(['Skipped', 'Completed', 'Skipped', 'Completed'])
        ->and($goal->scheduleWindows()->where('starts_at', '>', now())->count())->toBe(0)
        ->and($goal->fresh()->completed_at)->toBeNull();
});

test('completion history is paginated and its goal and check-ins are owner scoped', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-01 10:00:00'));
    $owner = User::factory()->onboarded()->create();
    $goal = createRecurringFitnessGoal($owner);
    $this->travelTo(CarbonImmutable::parse('2026-03-20 10:00:00'));
    $page = Livewire::test('pages::fitness.goals')->call('showHistory', $goal->id)
        ->assertSee('19/03/2026')->assertDontSee('11/03/2026');
    $page->call('setPage', 2, 'historyPage')->assertSee('11/03/2026')->assertDontSee('19/03/2026');

    $other = User::factory()->onboarded()->create();
    Livewire::actingAs($other)->test('pages::fitness.goals')->call('showHistory', $goal->id)->assertNotFound();
    $window = $goal->scheduleWindows()->sole();
    Livewire::test('pages::fitness.goals')
        ->call('checkIn', $goal->id, $window->id, '2026-03-20', 0, true)->assertNotFound();
    $page->call('checkIn', $goal->id, $window->id, '2026-03-20', 0, true)->assertForbidden();
    expect($goal->periodCompletions()->count())->toBe(0);
});

test('a queued frequency change stays paused and can be edited after it takes effect', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-04 10:00:00'));
    $goal = createRecurringFitnessGoal(User::factory()->onboarded()->create());
    $page = Livewire::test('pages::fitness.goals')->call('edit', $goal->id)
        ->set('frequency', 'weekly')->call('save')->assertHasNoErrors()
        ->call('changeStatus', $goal->id, 'paused')->assertHasNoErrors();

    $this->travelTo(CarbonImmutable::parse('2026-03-10 10:00:00'));
    $page->call('filter', 'paused')->assertDontSeeText('Mark done')
        ->call('edit', $goal->id)->assertSet('frequency', 'weekly')
        ->set('frequency', 'daily')->call('save')->assertHasNoErrors()
        ->call('changeStatus', $goal->id, 'active')->assertHasNoErrors()
        ->call('filter', 'active')->assertSeeText('Mark done');
    $current = $goal->scheduleWindows()->effectiveAt(RecurringGoalCalendar::now())->sole();
    $page->call('checkIn', $goal->id, $current->id, '2026-03-09', 0, true)->assertHasNoErrors();
    expect($current->frequency)->toBe('weekly')
        ->and($goal->scheduleWindows()->latest('starts_at')->firstOrFail()->frequency)->toBe('daily');
});

test('archive keeps a completion made in the same second as creation or rollover', function (string $completionTime, array $expected) {
    $this->travelTo(CarbonImmutable::parse('2026-03-04 10:00:00'));
    $goal = createRecurringFitnessGoal(User::factory()->onboarded()->create());
    $window = $goal->scheduleWindows()->sole();
    $completedOn = CarbonImmutable::parse($completionTime);
    $this->travelTo($completedOn);
    Livewire::test('pages::fitness.goals')
        ->call('checkIn', $goal->id, $window->id, $completedOn->toDateString(), 0, true)->assertHasNoErrors()
        ->call('changeStatus', $goal->id, 'archived')->assertHasNoErrors();

    expect(array_column(RecurringGoalCalendar::history($goal->fresh())->items(), 'state'))->toBe($expected);
})->with([
    'creation' => ['2026-03-04 10:00:00', ['Completed']],
    'rollover' => ['2026-03-05 00:00:00', ['Completed', 'Not recorded']],
]);

test('account export includes archived recurring schedules and civil periods and live deletion cascades', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-04 10:00:00'));
    $other = User::factory()->onboarded()->create();
    $foreign = createRecurringFitnessGoal($other, 'weekly');
    Livewire::test('pages::fitness.goals')->call('checkIn', $foreign->id, $foreign->scheduleWindows()->sole()->id, '2026-03-02', 0, true)
        ->assertHasNoErrors();
    $owner = User::factory()->onboarded()->create();
    $goal = createRecurringFitnessGoal($owner);
    $window = $goal->scheduleWindows()->sole();
    Livewire::test('pages::fitness.goals')->call('checkIn', $goal->id, $window->id, '2026-03-04', 0, true)
        ->assertHasNoErrors()->call('changeStatus', $goal->id, 'archived')->assertHasNoErrors();

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $payload = $this->post(route('account-data.export'))->assertDownload()->streamedContent();
    $data = json_decode($payload, true, flags: JSON_THROW_ON_ERROR)['sections']['goals_and_body_progress'];
    expect(array_column($data['schedule_windows'], 'goal_id'))->toBe([$goal->id])
        ->and(array_column($data['period_completions'], 'goal_id'))->toBe([$goal->id])
        ->and($data['goals'][0]['recurrence_timezone'])->toBe('Asia/Phnom_Penh')
        ->and($data['period_completions'][0])->toMatchArray([
            'goal_id' => $goal->id, 'period_start' => '2026-03-04', 'period_end' => '2026-03-05',
            'completed_at' => '2026-03-04T03:00:00Z',
        ])->not->toHaveKey('revision');

    $this->post(route('account-data.delete'), ['password' => 'password', 'acknowledge' => '1'])->assertStatus(303);
    $this->assertDatabaseMissing('goal_schedule_windows', ['goal_id' => $goal->id]);
    $this->assertDatabaseMissing('goal_period_completions', ['goal_id' => $goal->id]);
    $this->assertDatabaseHas('goal_schedule_windows', ['goal_id' => $foreign->id]);
    $this->assertDatabaseHas('goal_period_completions', ['goal_id' => $foreign->id]);
});
