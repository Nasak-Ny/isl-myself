<?php

use App\Actions\ManageWorkoutSession;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutProgramExercise;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use App\Support\ExerciseProgression;
use App\Support\MeasurementAnalytics;
use Livewire\Livewire;

function progressionWorkout(User $owner, Exercise $exercise, string $date, array $sets, array $entry = [], array $workout = []): WorkoutSession
{
    $dateTime = now()->setDateFrom($date)->setTime(10, 0);
    $record = WorkoutSession::factory()->for($owner)->completed()->create([
        'workout_date' => $date, 'started_at' => $dateTime->subHour(), 'completed_at' => $dateTime, ...$workout,
    ]);
    $occurrence = WorkoutSessionExercise::factory()->for($record)->for($exercise)
        ->create([...$exercise->recordingConfiguration(), ...$entry]);
    foreach ($sets as $index => $actual) {
        WorkoutSet::factory()->for($occurrence)->completed()->create(['position' => $index + 1, ...$actual]);
    }

    return $record;
}

function progressionPeriod(string $start = '2026-10-01', string $end = '2026-12-03'): array
{
    return ['start' => MeasurementAnalytics::civilDate($start), 'end' => MeasurementAnalytics::civilDate($end)];
}

test('progression uses saved completed working sets, exact loads and neutral changes between matched sets', function () {
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(12, 0));
    $owner = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create(['name' => 'Recorded press', 'equipment_type' => 'barbell', 'load_convention' => 'total_weight']);
    $older = progressionWorkout($owner, $exercise, '2026-11-01', [
        ['load_kg' => '0.00', 'reps' => 13], ['load_kg' => '48.00', 'reps' => 10],
        ['load_kg' => '98.00', 'set_type' => 'warmup'], ['load_kg' => '97.00', 'status' => 'pending'], ['load_kg' => '96.00', 'status' => 'skipped'],
    ], ['planned_load_kg' => '400.00'], ['name' => 'Earlier workout']);
    $newer = progressionWorkout($owner, $exercise, '2026-12-02', [
        ['load_kg' => '50.00', 'reps' => 8], ['load_kg' => null, 'status' => 'pending'], ['load_kg' => '50.00', 'reps' => 7],
    ], workout: ['name' => 'Latest workout fixture']);
    progressionWorkout($owner, $exercise, '2026-12-03', [['load_kg' => '95.00']], workout: ['status' => 'cancelled', 'cancelled_at' => now(), 'name' => 'Cancelled workout fixture']);
    progressionWorkout($owner, $exercise, '2026-12-03', [['load_kg' => '94.00']], workout: ['status' => 'active', 'completed_at' => null, 'name' => 'Active workout fixture']);
    progressionWorkout($owner, $exercise, '2026-12-03', [['load_kg' => '93.00', 'set_type' => 'warmup']], workout: ['name' => 'Warmups only fixture']);
    $different = Exercise::factory()->shared()->create(['name' => $exercise->name]);
    progressionWorkout($owner, $different, '2026-12-03', [['load_kg' => '92.00']], workout: ['name' => 'Different exercise fixture']);
    progressionWorkout(User::factory()->onboarded()->create(), $exercise, '2026-12-03', [['load_kg' => '91.00']], workout: ['name' => 'Foreign workout fixture']);

    $page = Livewire::actingAs($owner)->test('pages::fitness.workout-progression')
        ->set('exerciseInput', (string) $exercise->id)
        ->assertSet('metric', 'load')
        ->assertSee(['Heaviest working-set load', '48 kg', '50 kg', '+2 kg', '+4.17%', '+50 kg', '-5 reps'])
        ->assertSee(['Only in latest workout', 'Only in previous workout', '50 kg × 7 reps', '48 kg × 10 reps'])
        ->assertSee(route('fitness.workouts.show', $older))->assertSee(route('fitness.workouts.show', $newer))
        ->assertDontSee(['400 kg', '98 kg', '97 kg', '96 kg', 'Cancelled workout fixture', 'Active workout fixture', 'Warmups only fixture', 'Different exercise fixture', 'Foreign workout fixture'])
        ->set('metricInput', 'max_reps_at_load')->assertSee('Enter the exact recorded load')
        ->set('exactLoad', '50')->assertSet('canonicalLoad', '50.00')->assertSee('8 reps')
        ->set('metricInput', 'total_reps_at_load')->assertSee('15 reps')
        ->set('exactLoad', '0')->assertSet('canonicalLoad', '0.00')->assertSee('13 reps')
        ->set('exactLoad', '49')->assertSee('No values were recorded for this metric in the selected period.');

    $config = $exercise->recordingConfiguration();
    $count = ExerciseProgression::observations(ExerciseProgression::series($owner, $exercise, $config, progressionPeriod(), 'set_count', null));
    expect(collect($count->items())->pluck('value')->all())->toBe(['2', '2']);
    $page->set('exactLoad', '-1')->assertHasErrors('exactLoad')->assertSet('canonicalLoad', '49.00')
        ->set('rangeInput.preset', '30')->assertHasErrors('exactLoad')->assertSet('range.preset', '30');
});

test('recorded configurations remain separate after changes to the exercise catalog', function () {
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(12, 0));
    $owner = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create();
    progressionWorkout($owner, $exercise, '2026-11-10', [['load_kg' => '30.00']], workout: ['name' => 'Dumbbell recording']);
    progressionWorkout($owner, $exercise, '2026-11-11', [['load_kg' => '70.00']], ['equipment_type' => 'cable', 'load_convention' => 'machine_indicated'], ['name' => 'Cable recording']);
    $exercise->forceFill(['equipment_type' => 'barbell', 'load_convention' => 'total_weight'])->save();

    Livewire::actingAs($owner)->test('pages::fitness.workout-progression')
        ->set('exerciseInput', (string) $exercise->id)->assertSet('configurationKey', 'cable.weight_reps.machine_indicated')
        ->assertSee(['Cable recording', 'Machine-indicated resistance', '70 kg'])->assertDontSee('Dumbbell recording')
        ->set('configurationInput', 'dumbbell.weight_reps.per_dumbbell')
        ->assertSee(['Dumbbell recording', 'Per dumbbell', '30 kg'])->assertDontSee('Cable recording')
        ->set('configurationInput', 'barbell.weight_reps.total_weight')->assertHasErrors('configurationInput')
        ->assertSet('configurationKey', 'dumbbell.weight_reps.per_dumbbell')
        ->set('metricInput', 'total_duration')->assertHasErrors('metricInput')->assertSet('metric', 'load');
});

test('the appropriate metric aggregates only applicable actual values', function (array $configuration, array $sets, array $expected) {
    $exercise = Exercise::factory()->shared()->create($configuration);
    $owner = User::factory()->onboarded()->create();
    progressionWorkout($owner, $exercise, '2026-11-30', $sets);
    foreach ($expected as $metric => $value) {
        $series = ExerciseProgression::series($owner, $exercise, $exercise->recordingConfiguration(), progressionPeriod(), $metric, null);
        $observations = ExerciseProgression::observations($series);
        expect($observations->items()[0]['value'])->toBe($value);
        $stats = ExerciseProgression::summary($series, $observations->total());
        expect($stats['change'])->toBeNull()->and($stats['relative'])->toBeNull();
    }
})->with([
    'repetitions' => [
        ['tracking_mode' => 'reps', 'load_convention' => 'bodyweight', 'equipment_type' => 'bodyweight'],
        [['reps' => 12, 'load_kg' => null], ['reps' => 8, 'load_kg' => null]],
        ['max_reps' => '12', 'total_reps' => '20', 'set_count' => '2'],
    ],
    'duration' => [
        ['tracking_mode' => 'duration', 'load_convention' => null, 'equipment_type' => 'bodyweight'],
        [['duration_seconds' => 35, 'load_kg' => null, 'reps' => null], ['duration_seconds' => 45, 'load_kg' => null, 'reps' => null]],
        ['max_duration' => '45', 'total_duration' => '80', 'set_count' => '2'],
    ],
    'assistance' => [
        ['tracking_mode' => 'weight_reps', 'load_convention' => 'assisted_weight', 'equipment_type' => 'selectorized_machine'],
        [['load_kg' => '25.50'], ['load_kg' => '30.00']],
        ['load' => '25.5', 'set_count' => '2'],
    ],
]);

test('assistance and repetitions display independent changes without a strength label', function () {
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(12, 0));
    $exercise = Exercise::factory()->shared()->create(['load_convention' => 'assisted_weight', 'equipment_type' => 'selectorized_machine']);
    $owner = User::factory()->onboarded()->create();
    progressionWorkout($owner, $exercise, '2026-11-25', [['load_kg' => '35.00', 'reps' => 10]]);
    progressionWorkout($owner, $exercise, '2026-11-27', [['load_kg' => '30.00', 'reps' => 8]]);
    Livewire::actingAs($owner)->test('pages::fitness.workout-progression')
        ->set('exerciseInput', (string) $exercise->id)
        ->assertSee(['Lowest assistance', 'Assistance change', '-5 kg', '-2 reps', 'Assisted weight'])
        ->assertDontSee(['Heaviest working-set load', 'Load change']);
});

test('equal civil dates retain each observation and zero and null loads stay distinct', function () {
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(12, 0));
    $exercise = Exercise::factory()->shared()->create();
    $owner = User::factory()->onboarded()->create();
    $zero = progressionWorkout($owner, $exercise, '2026-12-01', [['load_kg' => '0.00']], workout: ['name' => 'Zero-load session']);
    $sameTime = progressionWorkout($owner, $exercise, '2026-12-01', [['load_kg' => '5.00']], workout: ['name' => 'Separate same-day session']);
    $missing = progressionWorkout($owner, $exercise, '2026-12-02', [['load_kg' => null]], workout: ['name' => 'Missing-load session']);
    $series = ExerciseProgression::series($owner, $exercise, $exercise->recordingConfiguration(), progressionPeriod(), 'load', null);
    $observations = ExerciseProgression::observations($series);
    expect(collect($observations->items())->pluck('id')->all())->toBe([$sameTime->id, $zero->id])
        ->and(collect($observations->items())->pluck('value')->all())->toBe(['5', '0'])
        ->and(ExerciseProgression::summary($series, $observations->total())['relative'])->toBeNull();

    Livewire::actingAs($owner)->test('pages::fitness.workout-progression')
        ->set('exerciseInput', (string) $exercise->id)
        ->assertSeeHtml('wire:key="workout-progression-chart-reading-'.$zero->id.'"')
        ->assertSeeHtml('wire:key="workout-progression-chart-reading-'.$sameTime->id.'"')
        ->assertDontSeeHtml('wire:key="workout-progression-chart-reading-'.$missing->id.'"');
});

test('legacy duplicate occurrences contribute to aggregates and show separate sets without guessed pairings', function () {
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(12, 0));
    $exercise = Exercise::factory()->shared()->create();
    $owner = User::factory()->onboarded()->create();
    progressionWorkout($owner, $exercise, '2026-11-04', [['load_kg' => '42.00']]);
    $duplicate = progressionWorkout($owner, $exercise, '2026-11-15', [['load_kg' => '44.00', 'reps' => 8]]);
    $entry = WorkoutSessionExercise::factory()->for($duplicate)->for($exercise)->create([
        ...$exercise->recordingConfiguration(), 'position' => 2, 'exercise_name' => 'Second original occurrence',
    ]);
    WorkoutSet::factory()->for($entry)->completed()->create(['load_kg' => '46.00', 'reps' => 6]);
    Livewire::actingAs($owner)->test('pages::fitness.workout-progression')
        ->set('exerciseInput', (string) $exercise->id)
        ->assertSee(['44 kg × 8 reps', '46 kg × 6 reps', '42 kg × 10 reps', 'Second original occurrence', 'make set matching ambiguous'])
        ->assertDontSee(['Load change', 'Repetition change']);
    $series = ExerciseProgression::series($owner, $exercise, $exercise->recordingConfiguration(), progressionPeriod(), 'set_count', null);
    expect(ExerciseProgression::observations($series)->items()[0]['value'])->toBe('2');

    $exercise->delete();
    expect($entry->fresh()->exercise_id)->toBeNull();
    $this->actingAs($owner)->get(route('fitness.workouts.show', $duplicate))->assertSee('Second original occurrence');
    $this->get(route('fitness.workouts.progression', ['exercise' => $exercise->id]))->assertNotFound();
});

test('record corrections, civil date changes, deletion and unit display use current saved performance', function () {
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(12, 0));
    $exercise = Exercise::factory()->shared()->create();
    $owner = User::factory()->onboarded()->create();
    $prescription = WorkoutProgramExercise::factory()->for($exercise)->create(['planned_load_kg' => '80.00']);
    $older = progressionWorkout($owner, $exercise, '2026-11-10', [['load_kg' => '40.00']], ['workout_program_exercise_id' => $prescription->id], ['name' => 'Older workout']);
    $newer = progressionWorkout($owner, $exercise, '2026-11-20', [['load_kg' => '50.00']], workout: ['name' => 'Newer workout']);
    $set = $older->sets()->sole();
    $action = app(ManageWorkoutSession::class);
    $page = Livewire::actingAs($owner)->test('pages::fitness.workout-progression')
        ->set('exerciseInput', (string) $exercise->id)->assertSee('40 kg');
    $prescription->forceFill(['planned_load_kg' => '99.00'])->save();
    $page->call('$refresh')->assertSee('40 kg')->assertDontSee('99 kg');
    $action->correct($owner, $older->id, 0, 'set', $set->id, 'metric', ['load' => '44', 'reps' => 11, 'set_type' => 'working']);
    $action->correct($owner, $older->id, 1, 'session', null, 'metric', ['name' => 'Older workout', 'workout_date' => '2026-11-25']);
    $page->call('$refresh')->assertSee(['44 kg × 11 reps', '-6 kg', '-12%']);
    $page->set('metricInput', 'max_reps_at_load')->set('exactLoad', '44')->assertSee('11 reps');
    $owner->preferences()->updateOrCreate([], ['measurement_system' => 'imperial']);
    $page->set('exactLoad', '50')->assertHasErrors('exactLoad')->assertSet('canonicalLoad', '44.00')
        ->assertSee('Weight and reps')
        ->set('metricInput', 'load')->assertSee('97.003 lb');
    expect($set->fresh()->load_kg)->toBe('44.00');
    $action->correct($owner, $older->id, 2, 'set', $set->id, 'imperial', ['load' => '97.003', 'reps' => 11, 'set_type' => 'warmup']);
    $page->call('$refresh')->assertDontSee('Older workout')->assertSee('A second recorded value is needed');
    $action->delete($owner, $newer->id, 0);
    $page->call('$refresh')->assertDontSee('Newer workout')->assertSee('No recorded performance');
});

test('custom ranges are inclusive, bounded and keep the last valid query while incomplete or invalid', function () {
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(1, 15));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $exercise = Exercise::factory()->shared()->create();
    progressionWorkout($owner, $exercise, '2026-12-02', [['load_kg' => '44.00']], workout: ['name' => 'Local current date']);
    progressionWorkout($owner, $exercise, '2026-12-03', [['load_kg' => '45.00']], workout: ['name' => 'Later civil date']);
    Livewire::actingAs($owner)->test('pages::fitness.workout-progression')
        ->set('exerciseInput', (string) $exercise->id)->assertSee('Local current date')->assertDontSee('Later civil date')
        ->set('rangeInput.preset', 'custom')->assertSee(['Enter both dates to apply the range.', 'Showing results for the last valid filters.'])
        ->set('rangeInput.start', '2026-12-03')->set('rangeInput.end', '2026-12-03')
        ->assertSee('Later civil date')->assertDontSee('Local current date')
        ->set('rangeInput.end', '2027-12-05')->assertHasErrors('rangeInput.end')
        ->assertSet('range.end', '2026-12-03')->assertSee('Later civil date')
        ->set('rangeInput.end', '2026-12-01')->assertHasErrors('rangeInput.end')
        ->call('resetFilters')->assertSet('range.preset', '90')->assertHasNoErrors();
});

test('exercise lookup is bounded and history routes and component actions isolate accounts', function () {
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(12, 0));
    $owner = User::factory()->onboarded()->create();
    $foreign = User::factory()->onboarded()->create();
    $foreignExercise = Exercise::factory()->for($foreign)->create(['name' => 'Foreign private row']);
    $workout = WorkoutSession::factory()->for($owner)->completed()->create();
    foreach (range(1, 21) as $position) {
        $exercise = Exercise::factory()->shared()->create(['name' => sprintf('Catalog option %02d', $position)]);
        $entry = WorkoutSessionExercise::factory()->for($workout)->for($exercise)->create(['position' => $position]);
        WorkoutSet::factory()->for($entry)->completed()->create();
    }
    $last = $workout->exercises()->where('position', 21)->sole()->exercise;
    $url = route('fitness.workouts.progression');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertRedirect(route('onboarding.index'));
    $this->actingAs($owner)->get(route('fitness.workouts.progression', ['exercise' => $foreignExercise->id]))->assertNotFound();
    Livewire::actingAs($owner)->test('pages::fitness.workout-progression')
        ->set('exerciseInput', (string) $foreignExercise->id)->assertNotFound();
    $page = Livewire::actingAs($owner)->test('pages::fitness.workout-progression')
        ->assertSee('Catalog option 20')->assertDontSee($last->name)
        ->set('exerciseSearch', $last->name)->assertSee($last->name)
        ->set('exerciseInput', (string) $last->id)->set('exerciseSearch', 'Catalog option 01')
        ->assertSee([$last->name, 'Catalog option 01'])->assertDontSee('Foreign private row');
    $this->actingAs($foreign);
    $page->call('resetFilters')->assertForbidden();
    Livewire::actingAs($owner)->test('pages::settings.modules')->call('saveVisibility', 'workouts', false)->assertReturned(true);
    $this->actingAs($owner)->get(route('fitness.workouts.progression', ['exercise' => $last->id]))->assertOk()->assertSee($last->name);
});

test('the chart pages observations while summary statistics span the whole period', function () {
    $owner = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create();
    $count = ExerciseProgression::PAGE_SIZE + 1;
    $workouts = WorkoutSession::factory()->for($owner)->completed()->count($count)->create(['workout_date' => '2026-11-10']);
    foreach ($workouts as $index => $workout) {
        $entry = WorkoutSessionExercise::factory()->for($workout)->for($exercise)->create($exercise->recordingConfiguration());
        WorkoutSet::factory()->for($entry)->completed()->create(['load_kg' => $index]);
    }
    $series = ExerciseProgression::series($owner, $exercise, $exercise->recordingConfiguration(), progressionPeriod(), 'load', null);
    $observations = ExerciseProgression::observations($series);
    expect($observations->count())->toBe(ExerciseProgression::PAGE_SIZE)->and($observations->lastPage())->toBe(2);
    $stats = ExerciseProgression::summary($series, $observations->total());
    expect($stats['count'])->toBe($count)->and($stats['first']['value'])->toBe('0')->and($stats['latest']['value'])->toBe((string) ($count - 1));
});
