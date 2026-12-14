<?php

use App\Actions\ManageWorkoutSession;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use App\Support\MeasurementAnalytics;
use App\Support\WorkoutAnalytics;
use Livewire\Livewire;

function analyticsPeriod(string $start, string $end): array
{
    return ['start' => MeasurementAnalytics::civilDate($start), 'end' => MeasurementAnalytics::civilDate($end)];
}

function analyticsWorkout(User $owner, string $day, int $seconds = 1800, array $attributes = []): WorkoutSession
{
    $end = now()->setDateFrom($day)->setTime(10, 0);

    return WorkoutSession::factory()->for($owner)->completed()->create([
        'workout_date' => $day, 'started_at' => $end->subSeconds($seconds), 'completed_at' => $end, ...$attributes,
    ]);
}

function analyticsOccurrence(WorkoutSession $workout, Exercise $exercise, array $sets, array $attributes = []): WorkoutSessionExercise
{
    $entry = WorkoutSessionExercise::factory()->for($workout)->for($exercise)
        ->create([...$exercise->recordingConfiguration(), ...$attributes]);
    foreach ($sets as $index => $set) {
        WorkoutSet::factory()->for($entry)->completed()->create(['position' => $index + 1, ...$set]);
    }

    return $entry;
}

test('activity counts completed owner sessions and sets after catalog deletion, independently of same-day workouts', function () {
    $owner = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create();
    $deleted = Exercise::factory()->shared()->create();
    $first = analyticsWorkout($owner, '2026-11-24', 1200);
    $sameDay = analyticsWorkout($owner, '2026-11-24', 2400);
    $last = analyticsWorkout($owner, '2026-12-08', -45);
    analyticsOccurrence($first, $exercise, [[], ['set_type' => 'warmup'], ['status' => 'pending'], ['status' => 'skipped']]);
    analyticsOccurrence($first, $exercise, [[]], ['position' => 2]);
    analyticsOccurrence($sameDay, $deleted, [[]]);
    $deleted->delete();
    $cancelled = analyticsWorkout($owner, '2026-12-01', attributes: ['status' => 'cancelled', 'cancelled_at' => now()]);
    $active = analyticsWorkout($owner, '2026-12-01', attributes: ['status' => 'active', 'completed_at' => null]);
    $foreign = analyticsWorkout(User::factory()->onboarded()->create(), '2026-12-01');
    foreach ([$cancelled, $active, $foreign, analyticsWorkout($owner, '2026-12-09'), analyticsWorkout($owner, '2026-11-23')] as $excluded) {
        analyticsOccurrence($excluded, $exercise, [[]]);
    }
    $period = analyticsPeriod('2026-11-24', '2026-12-08');
    $result = WorkoutAnalytics::activity($owner, $period);
    $summary = $result['summary'];
    expect($summary['workouts'])->toBe(3)
        ->and($summary['trainingDays'])->toBe(2)
        ->and($summary['elapsed'])->toBe(3600)
        ->and($summary['averageElapsed'])->toBe(1200)
        ->and($summary['working'])->toBe(3)
        ->and($summary['warmup'])->toBe(1)
        ->and((string) $summary['workoutsPerWeek'])->toBe('1.40')
        ->and((string) $summary['workingPerWorkout'])->toBe('1.00')
        ->and($last->elapsedSeconds())->toBe(0);
    $weeks = $result['weeks'];
    expect(array_keys($weeks))->toBe(['2026-11-23', '2026-11-30', '2026-12-07'])
        ->and(array_column($weeks, 'workouts'))->toBe([2, 0, 1])
        ->and(array_column($weeks, 'working'))->toBe([3, 0, 0])
        ->and(array_column($weeks, 'partial'))->toBe([true, false, true])
        ->and($weeks['2026-11-23']['start']->toDateString())->toBe('2026-11-24')
        ->and($weeks['2026-12-07']['end']->toDateString())->toBe('2026-12-08');
    $frequency = WorkoutAnalytics::exerciseFrequency($owner, $period)->sole();
    expect($frequency->id)->toBe($exercise->id)
        ->and((int) $frequency->workouts)->toBe(1)->and((int) $frequency->working_sets)->toBe(2);
});

test('empty activity and an equal-length prior period have defined totals and changes', function () {
    $owner = User::factory()->onboarded()->create();
    $period = analyticsPeriod('2026-11-01', '2026-11-07');
    $previous = WorkoutAnalytics::preceding($period);
    expect(array_map(fn ($date) => $date->toDateString(), $previous))->toBe(['start' => '2026-10-25', 'end' => '2026-10-31']);
    $empty = WorkoutAnalytics::activity($owner, $period)['summary'];
    expect($empty['workouts'])->toBe(0)->and($empty['averageElapsed'])->toBeNull()->and($empty['workingPerWorkout'])->toBeNull();
    expect(WorkoutAnalytics::change(2, 0)['percent'])->toBeNull()
        ->and((string) WorkoutAnalytics::change(1, 2)['percent'])->toBe('-50.00')
        ->and((string) WorkoutAnalytics::change(0, 2)['difference'])->toBe('-2');
});

test('workload adds exact hundredths for one saved configuration and keeps duplicates and zero-load reps', function () {
    $owner = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create(['equipment_type' => 'plate_loaded_machine', 'load_convention' => 'per_side']);
    $config = $exercise->recordingConfiguration();
    $one = analyticsWorkout($owner, '2026-11-24', attributes: ['name' => 'Paired entries']);
    analyticsOccurrence($one, $exercise, [
        ['load_kg' => '0.29', 'reps' => 3], ['load_kg' => '1.01', 'reps' => 7],
        ['load_kg' => '0.00', 'reps' => 5], ['load_kg' => null, 'reps' => 6], ['load_kg' => '10.00', 'reps' => 0],
        ['load_kg' => '15.00', 'set_type' => 'warmup'], ['load_kg' => '20.00', 'status' => 'skipped'],
    ], ['planned_load_kg' => '999.00']);
    analyticsOccurrence($one, $exercise, [['load_kg' => '2.34', 'reps' => 10]], ['position' => 2]);
    analyticsOccurrence($one, $exercise, [['load_kg' => '25.00', 'reps' => 3]], ['position' => 3, 'load_convention' => 'machine_indicated']);
    $zero = analyticsWorkout($owner, '2026-12-08', attributes: ['name' => 'Zero-load workout']);
    analyticsOccurrence($zero, $exercise, [['load_kg' => '0.00', 'reps' => 8]]);
    $exercise->forceFill(['equipment_type' => 'cable', 'load_convention' => 'machine_indicated'])->save();
    $period = analyticsPeriod('2026-11-24', '2026-12-08');
    $workload = WorkoutAnalytics::workload($owner, $exercise, $config, $period);
    expect($workload['summary'])->toBe(['volume_cents' => 3134, 'reps' => 33, 'seconds' => 0, 'sets' => 5])
        ->and(array_column($workload['weeks'], 'volume_cents'))->toBe([3134, 0, 0])
        ->and((string) WorkoutAnalytics::volume(3134))->toBe('31.34');
    $workouts = WorkoutAnalytics::workloadWorkouts($owner, $exercise, $config, $period);
    expect($workouts->total())->toBe(2)
        ->and($workouts->items()[0]->id)->toBe($zero->id)->and((int) $workouts->items()[0]->volume_cents)->toBe(0)
        ->and((int) $workouts->items()[1]->volume_cents)->toBe(3134);
    expect(WorkoutAnalytics::workload($owner, $exercise, [...$config, 'load_convention' => 'machine_indicated'], $period)['summary']['volume_cents'])->toBe(7500);
});

test('assisted exercise analytics link to progression while timed and bodyweight sets use their recorded measures', function () {
    $this->travelTo(now()->setDate(2026, 12, 4)->setTime(12, 0));
    $owner = User::factory()->onboarded()->create();
    $assisted = Exercise::factory()->shared()->create(['equipment_type' => 'selectorized_machine', 'load_convention' => 'assisted_weight']);
    $bodyweight = Exercise::factory()->shared()->create(['equipment_type' => 'bodyweight', 'tracking_mode' => 'reps', 'load_convention' => 'bodyweight']);
    $timed = Exercise::factory()->shared()->create(['equipment_type' => 'bodyweight', 'tracking_mode' => 'duration', 'load_convention' => null]);
    $workout = analyticsWorkout($owner, '2026-12-03');
    analyticsOccurrence($workout, $assisted, [['load_kg' => '8.00', 'reps' => 9]]);
    analyticsOccurrence($workout, $bodyweight, [['load_kg' => null, 'reps' => 14]], ['position' => 2]);
    analyticsOccurrence($workout, $timed, [['load_kg' => null, 'reps' => null, 'duration_seconds' => 43]], ['position' => 3]);

    Livewire::actingAs($owner)->test('pages::fitness.workout-analytics')
        ->set('exerciseInput', (string) $assisted->id)->assertSee('Review recorded assistance in Workout Progression.')
        ->assertDontSee('Load-volume period comparison')
        ->set('exerciseInput', (string) $bodyweight->id)->assertSee(['Total working reps', '14 reps'])
        ->set('exerciseInput', (string) $timed->id)->assertSee(['Total working duration', '43 s']);
});

test('historical corrections and deletion change analytics on the next read', function () {
    $owner = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create();
    $session = analyticsWorkout($owner, '2026-11-26');
    $entry = analyticsOccurrence($session, $exercise, [['load_kg' => '4.00', 'reps' => 10]]);
    $set = $entry->sets()->sole();
    $period = analyticsPeriod('2026-11-25', '2026-11-30');
    $config = $exercise->recordingConfiguration();
    $action = app(ManageWorkoutSession::class);
    expect(WorkoutAnalytics::workload($owner, $exercise, $config, $period)['summary']['volume_cents'])->toBe(4000);
    $action->correct($owner, $session->id, 0, 'set', $set->id, 'metric', ['load' => '6.00', 'reps' => 11, 'set_type' => 'working']);
    expect(WorkoutAnalytics::workload($owner, $exercise, $config, $period)['summary']['volume_cents'])->toBe(6600);
    $action->correct($owner, $session->id, 1, 'set', $set->id, 'metric', ['load' => '6.00', 'reps' => 11, 'set_type' => 'warmup']);
    expect(WorkoutAnalytics::activity($owner, $period)['summary']['warmup'])->toBe(1)
        ->and(WorkoutAnalytics::workload($owner, $exercise, $config, $period)['summary']['sets'])->toBe(0);
    $action->correct($owner, $session->id, 2, 'session', null, 'metric', ['name' => $session->name, 'workout_date' => '2026-11-24']);
    expect(WorkoutAnalytics::activity($owner, $period)['summary']['workouts'])->toBe(0)
        ->and(WorkoutAnalytics::activity($owner, analyticsPeriod('2026-11-24', '2026-11-24'))['summary']['workouts'])->toBe(1);
    $action->delete($owner, $session->id, 3);
    expect(WorkoutAnalytics::activity($owner, analyticsPeriod('2026-11-24', '2026-11-24'))['summary']['workouts'])->toBe(0);
});

test('date presets use the local day and invalid custom filters retain the last valid analytics', function () {
    $this->travelTo(now()->setDate(2026, 12, 4)->setTime(1, 15));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    analyticsWorkout($owner, '2026-12-03');
    $page = Livewire::actingAs($owner)->test('pages::fitness.workout-analytics')
        ->assertSet('range.preset', '30')->assertSee('04/11/2026 – 03/12/2026')
        ->set('rangeInput.preset', '7')->assertSee('27/11/2026 – 03/12/2026')
        ->set('comparePeriod', true)->assertSee(['Training period comparison', '20/11/2026 – 26/11/2026'])
        ->set('rangeInput.preset', 'custom')->assertSee('Enter both dates to apply the range.')
        ->set('rangeInput.start', '2025-01-01')->set('rangeInput.end', '2026-12-03')->assertHasErrors('rangeInput.end')
        ->assertSee('27/11/2026 – 03/12/2026')->assertSet('range.preset', '7')
        ->set('rangeInput.start', '2026-11-30')->assertHasNoErrors()->assertSee('30/11/2026 – 03/12/2026')
        ->set('rangeInput.end', '2026-12-04')->assertHasErrors('rangeInput.end')
        ->set('rangeInput.end', '2026-11-29')->assertHasErrors('rangeInput.end');
    $page->call('resetRange')->assertHasNoErrors()->assertSet('range.preset', '30')
        ->set('monthInput', '2019-01')->assertHasErrors('monthInput')->assertSet('month', '2026-12')
        ->set('monthInput', '2026-11')->assertHasNoErrors()->assertSet('month', '2026-11')
        ->set('rangeInput.preset', '365')->assertSet('month', '2026-12');
});

test('workload selects authorized historical configurations and compares canonical volume in preferred units', function () {
    $this->travelTo(now()->setDate(2026, 12, 4)->setTime(12, 0));
    $owner = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create(['name' => 'Volume press']);
    analyticsOccurrence(analyticsWorkout($owner, '2026-11-26', attributes: ['name' => 'Current volume source']), $exercise, [['load_kg' => '5.00', 'reps' => 10]]);
    analyticsOccurrence(analyticsWorkout($owner, '2026-10-26'), $exercise, [['load_kg' => '2.50', 'reps' => 10]]);
    analyticsOccurrence(analyticsWorkout($owner, '2026-11-20', attributes: ['name' => 'Different volume source']), $exercise,
        [['load_kg' => '8.00', 'reps' => 10]], ['equipment_type' => 'cable', 'load_convention' => 'machine_indicated']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.workout-analytics')
        ->set('exerciseInput', (string) $exercise->id)
        ->assertSee(['Per-dumbbell recorded load-volume', '50 kg × reps', 'Current volume source'])
        ->assertDontSee('Different volume source')
        ->set('comparePeriod', true)->assertSee(['Load-volume period comparison', '(+100%)'])
        ->set('configurationInput', 'barbell.weight_reps.total_weight')->assertHasErrors('configurationInput')
        ->assertSet('configurationKey', 'dumbbell.weight_reps.per_dumbbell');
    $owner->preferences()->updateOrCreate([], ['measurement_system' => 'imperial']);
    $page->call('$refresh')->assertSee('110.231 lb × reps')
        ->set('configurationInput', 'cable.weight_reps.machine_indicated')->assertHasNoErrors()
        ->assertSee(['Indicated resistance-volume', 'Different volume source'])->assertDontSee('Current volume source');
});

test('exercise rankings and workload details paginate, and analytics remains private when hidden', function () {
    $this->travelTo(now()->setDate(2026, 12, 4)->setTime(12, 0));
    $owner = User::factory()->onboarded()->create();
    $foreign = User::factory()->onboarded()->create();
    $catalog = Exercise::factory()->shared()->create(['name' => 'Repeated exercise']);
    $other = Exercise::factory()->for($foreign)->create();
    foreach (range(1, 11) as $position) {
        $session = analyticsWorkout($owner, '2026-12-03');
        analyticsOccurrence($session, $catalog, [[]]);
        analyticsOccurrence($session, Exercise::factory()->shared()->create(), [[]], ['position' => 2]);
    }
    $period = analyticsPeriod('2026-12-03', '2026-12-03');
    expect(WorkoutAnalytics::exerciseFrequency($owner, $period)->count())->toBe(10)
        ->and(WorkoutAnalytics::exerciseFrequency($owner, $period)->total())->toBe(12)
        ->and(WorkoutAnalytics::workloadWorkouts($owner, $catalog, $catalog->recordingConfiguration(), $period)->lastPage())->toBe(2);
    $url = route('fitness.workouts.analytics');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertRedirect(route('onboarding.index'));
    Livewire::actingAs($owner)->test('pages::fitness.workout-analytics')->set('exerciseInput', (string) $other->id)->assertNotFound();
    $page = Livewire::actingAs($owner)->test('pages::fitness.workout-analytics')
        ->set('exerciseInput', (string) $catalog->id)->call('nextPage', 'volumePage')->assertSet('paginators.volumePage', 2)
        ->set('rangeInput.preset', '7')->assertSet('paginators.volumePage', 1);
    $this->actingAs($foreign);
    $page->call('resetRange')->assertForbidden();
    Livewire::actingAs($owner)->test('pages::settings.modules')->call('saveVisibility', 'workouts', false)->assertReturned(true);
    $this->actingAs($owner)->get($url)->assertOk()->assertSee('Repeated exercise');
});
