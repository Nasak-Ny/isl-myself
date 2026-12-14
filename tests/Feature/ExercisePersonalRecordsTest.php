<?php

use App\Actions\ManageWorkoutSession;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutProgramExercise;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use App\Support\ExercisePersonalRecords;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function recordWorkout(User $owner, Exercise $exercise, string $date, array $results, array $entry = [], array $session = []): WorkoutSession
{
    $completion = now()->setDateFrom($date)->setTime(10, 0);
    $workout = WorkoutSession::factory()->for($owner)->completed()->create([
        'workout_date' => $date, 'started_at' => $completion->subHour(), 'completed_at' => $completion, ...$session,
    ]);
    $occurrence = WorkoutSessionExercise::factory()->for($workout)->for($exercise)->create([
        ...$exercise->recordingConfiguration(), 'exercise_name' => $exercise->name, ...$entry,
    ]);
    foreach ($results as $offset => $values) {
        WorkoutSet::factory()->for($occurrence)->completed()->create([
            'position' => $offset + 1, 'completed_at' => $completion->subMinutes(30 - $offset), ...$values,
        ]);
    }

    return $workout;
}

function exerciseRecordFilters(Exercise $exercise): array
{
    return [...ExercisePersonalRecords::FILTERS, 'exercise' => (string) $exercise->id];
}

test('the lifetime weight record keeps the actual winning set and excludes incomplete, planned and ineligible results', function () {
    $owner = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create(['name' => 'Lifetime press']);
    $original = recordWorkout($owner, $exercise, '2020-05-01', [
        ['load_kg' => '75.00', 'reps' => 3], ['load_kg' => '45.00', 'reps' => 21],
    ], ['planned_load_kg' => '300.00'], ['name' => 'Old qualifying workout']);
    $winner = $original->sets()->where('workout_sets.position', 1)->sole();
    recordWorkout($owner, $exercise, '2026-11-30', [
        ['load_kg' => '70.00', 'reps' => 10],
        ['load_kg' => '100.00', 'set_type' => 'warmup'], ['load_kg' => '110.00', 'status' => 'skipped'], ['load_kg' => '120.00', 'status' => 'pending'],
        ['load_kg' => '125.00', 'reps' => null], ['load_kg' => '135.00', 'reps' => 0], ['load_kg' => '1001.00', 'reps' => 1],
    ]);
    recordWorkout($owner, $exercise, '2026-12-01', [['load_kg' => '150.00']], session: ['status' => 'cancelled', 'cancelled_at' => now()]);
    recordWorkout($owner, $exercise, '2026-12-02', [['load_kg' => '160.00']], session: ['status' => 'active', 'completed_at' => null]);
    recordWorkout(User::factory()->onboarded()->create(), $exercise, '2026-12-02', [['load_kg' => '170.00']]);

    $record = ExercisePersonalRecords::overview($owner, exerciseRecordFilters($exercise), null)->sole();
    expect($record->id)->toBe($winner->id)
        ->and($record->load_kg)->toBe('75.00')
        ->and($record->reps)->toBe(3)
        ->and($record->workoutSessionExercise->workout_session_id)->toBe($original->id);

    Livewire::actingAs($owner)->test('pages::fitness.personal-records')
        ->assertSee(['Lifetime press', 'Old qualifying workout', '01/05/2020', '75', '3 reps'])
        ->assertSee(route('fitness.workouts.show', $original).'#workout-set-'.$winner->id)
        ->assertDontSee(['21 reps', '300 kg']);
    $this->actingAs($owner)->get(route('fitness.workouts.show', $original))->assertSeeHtml('id="workout-set-'.$winner->id.'"');
});

test('equal weights and exact-load reps use the earliest civil date, completion timestamp and stable set identity', function () {
    $owner = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create();
    recordWorkout($owner, $exercise, '2023-07-02', [['load_kg' => '45.10', 'reps' => 10]], session: ['completed_at' => '2023-07-01 08:00:00']);
    recordWorkout($owner, $exercise, '2023-07-01', [['load_kg' => '45.10', 'reps' => 10]], session: ['completed_at' => '2023-07-01 12:00:00']);
    $early = recordWorkout($owner, $exercise, '2023-07-01', [
        ['load_kg' => '45.10', 'reps' => 10, 'completed_at' => '2023-07-01 09:45:00'],
        ['load_kg' => '45.10', 'reps' => 10, 'completed_at' => '2023-07-01 09:30:00'],
    ]);
    $original = $early->sets()->where('workout_sets.position', 2)->sole();
    $duplicate = WorkoutSessionExercise::factory()->for($early)->for($exercise)->create([
        ...$exercise->recordingConfiguration(), 'position' => 2,
    ]);
    WorkoutSet::factory()->for($duplicate)->completed()->create([
        'load_kg' => '45.10', 'reps' => 10, 'completed_at' => $original->completed_at,
    ]);
    recordWorkout($owner, $exercise, '2023-07-01', [['load_kg' => '45.10', 'reps' => 10]]);
    recordWorkout($owner, $exercise, '2023-07-03', [['load_kg' => '45.09', 'reps' => 25]]);
    $filters = exerciseRecordFilters($exercise);

    expect(ExercisePersonalRecords::overview($owner, $filters, null)->sole()->id)->toBe($original->id)
        ->and(ExercisePersonalRecords::exactLoad($owner, $filters, $exercise->recordingConfiguration(), '45.10')->id)->toBe($original->id)
        ->and(ExercisePersonalRecords::exactLoad($owner, $filters, $exercise->recordingConfiguration(), '45.09')->reps)->toBe(25)
        ->and(ExercisePersonalRecords::exactLoad($owner, $filters, $exercise->recordingConfiguration(), '45.00'))->toBeNull();

    $exercise->delete();
    expect(ExercisePersonalRecords::overview($owner, ExercisePersonalRecords::FILTERS, null)->total())->toBe(0);
    $this->actingAs($owner)->get(route('fitness.workouts.show', $early))->assertOk()->assertSeeHtml('id="workout-set-'.$original->id.'"');
    $this->get(route('fitness.workouts.records', ['exercise' => $exercise->id]))->assertNotFound();
});

test('repetition, duration and assisted records rank the applicable values', function (array $configuration, array $results, string $label, string $column, int|string $value, int $winnerPosition) {
    $owner = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create($configuration);
    $workout = recordWorkout($owner, $exercise, '2024-09-02', $results);
    $record = ExercisePersonalRecords::overview($owner, exerciseRecordFilters($exercise), null)->sole();

    expect($record->id)->toBe($workout->sets()->where('workout_sets.position', $winnerPosition)->sole()->id)
        ->and($record->{$column})->toBe($value);
    Livewire::actingAs($owner)->test('pages::fitness.personal-records')->set('filterInput.exercise', (string) $exercise->id)->assertSee($label);
})->with([
    'repetition only' => [
        ['tracking_mode' => 'reps', 'equipment_type' => 'bodyweight', 'load_convention' => 'bodyweight'],
        [['load_kg' => null, 'reps' => 24], ['load_kg' => null, 'reps' => 28], ['load_kg' => null, 'reps' => 1001]],
        'Most reps in one set', 'reps', 28, 2,
    ],
    'timed' => [
        ['tracking_mode' => 'duration', 'equipment_type' => 'bodyweight', 'load_convention' => null],
        [['load_kg' => null, 'reps' => null, 'duration_seconds' => 34], ['load_kg' => null, 'reps' => null, 'duration_seconds' => 56],
            ['load_kg' => null, 'reps' => null, 'duration_seconds' => 3601]],
        'Longest working set', 'duration_seconds', 56, 2,
    ],
    'assisted' => [
        ['equipment_type' => 'selectorized_machine', 'load_convention' => 'assisted_weight'],
        [['load_kg' => '20.00', 'reps' => 11], ['load_kg' => '0.00', 'reps' => 4], ['load_kg' => '0.00', 'reps' => 7]],
        'Lowest assistance', 'load_kg', '0.00', 2,
    ],
]);

test('exact assistance and exact zero weight retain their own repetition record', function () {
    $owner = User::factory()->onboarded()->create();
    $assisted = Exercise::factory()->shared()->create(['equipment_type' => 'selectorized_machine', 'load_convention' => 'assisted_weight']);
    recordWorkout($owner, $assisted, '2025-02-01', [
        ['load_kg' => '0.00', 'reps' => 5], ['load_kg' => '0.00', 'reps' => 8], ['load_kg' => '3.00', 'reps' => 10],
    ]);
    $weighted = Exercise::factory()->shared()->create();
    recordWorkout($owner, $weighted, '2025-02-01', [
        ['load_kg' => '0.00', 'reps' => 8], ['load_kg' => '5.00', 'reps' => 4], ['load_kg' => null, 'reps' => 22],
    ]);
    Livewire::actingAs($owner)->test('pages::fitness.personal-records')
        ->set('filterInput.exercise', (string) $assisted->id)->assertSee('Exact assistance (kg)')
        ->set('exactLoad', '0')->assertSet('canonicalLoad', '0.00')->assertSee('Most reps at selected assistance')
        ->assertSee('0 kg')->assertDontSee('10 reps')
        ->set('filterInput.exercise', (string) $weighted->id)->assertSet('canonicalLoad', null)
        ->set('exactLoad', '0')->assertSet('canonicalLoad', '0.00')->assertSee('Most reps at selected load')->assertDontSee('22 reps');
    $exact = ExercisePersonalRecords::exactLoad($owner, exerciseRecordFilters($weighted), $weighted->recordingConfiguration(), '0.00');
    expect($exact->reps)->toBe(8);
});

test('archived exercises retain distinct lifetime records for their saved historical configurations', function () {
    $owner = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create(['name' => 'Current press', 'name_km' => 'លំហាត់ចុច']);
    $older = recordWorkout($owner, $exercise, '2023-11-01', [['load_kg' => '22.00']], session: ['name' => 'Per dumbbell record']);
    $later = recordWorkout($owner, $exercise, '2024-11-01', [['load_kg' => '55.00']],
        ['equipment_type' => 'cable', 'load_convention' => 'machine_indicated'], ['name' => 'Cable record']);
    recordWorkout($owner, $exercise, '2024-11-02', [['load_kg' => '30.00']],
        ['equipment_type' => 'dumbbell', 'load_convention' => 'per_side'], ['name' => 'Per side record']);
    $other = Exercise::factory()->shared()->create(['name' => $exercise->name]);
    recordWorkout($owner, $other, '2026-11-30', [['load_kg' => '100.00']], session: ['name' => 'Different exercise record']);
    $exercise->forceFill(['equipment_type' => 'bodyweight', 'tracking_mode' => 'duration', 'load_convention' => null, 'archived_at' => now()])->save();
    expect(ExercisePersonalRecords::overview($owner, ExercisePersonalRecords::FILTERS, null)->total())->toBe(4);

    Livewire::actingAs($owner)->test('pages::fitness.personal-records')
        ->set('filterInput.search', 'លំហាត់ចុច')->assertSee([$older->name, $later->name])
        ->set('filterInput.exercise', (string) $exercise->id)->assertSee(['Per dumbbell', 'Per side', 'Machine-indicated resistance'])
        ->assertDontSee('Different exercise record')
        ->set('filterInput.configuration', 'dumbbell.weight_reps.per_dumbbell')
        ->assertSee($older->name)->assertDontSee([$later->name, 'Per side record'])
        ->set('filterInput.configuration', 'bodyweight.duration.none')->assertHasErrors('filterInput.configuration')
        ->assertSet('filters.configuration', 'dumbbell.weight_reps.per_dumbbell')
        ->set('filterInput.equipment', 'cable')->assertSet('filters.configuration', '')->assertSee($later->name)->assertDontSee($older->name);
    $this->actingAs($owner)->get(route('fitness.workouts.records', ['exercise' => $exercise->id, 'configuration' => 'cable.weight_reps.machine_indicated']))
        ->assertOk()->assertSee($later->name)->assertDontSee($older->name);
});

test('correction, reclassification, deletion and date changes recalculate records without changing canonical values for display', function () {
    $owner = User::factory()->onboarded()->create();
    $exercise = Exercise::factory()->shared()->create();
    $prescription = WorkoutProgramExercise::factory()->for($exercise)->create(['planned_load_kg' => '200.00']);
    $old = recordWorkout($owner, $exercise, '2020-05-05', [['load_kg' => '45.36', 'reps' => 12]],
        ['workout_program_exercise_id' => $prescription->id], ['name' => 'Older winner']);
    $recent = recordWorkout($owner, $exercise, '2023-03-01', [['load_kg' => '45.36', 'reps' => 10]], session: ['name' => 'Later equal result']);
    $fallback = recordWorkout($owner, $exercise, '2023-04-01', [['load_kg' => '35.00']], session: ['name' => 'Remaining result']);
    $oldSet = $old->sets()->sole();
    $recentSet = $recent->sets()->sole();
    $action = app(ManageWorkoutSession::class);
    $page = Livewire::actingAs($owner)->test('pages::fitness.personal-records')->set('filterInput.exercise', (string) $exercise->id)
        ->assertSee('Older winner')->assertDontSee('Later equal result');
    $prescription->forceFill(['planned_load_kg' => '300.00'])->save();
    $page->call('$refresh')->assertSee('45.36')->assertDontSee('300 kg');
    $action->correct($owner, $recent->id, 0, 'session', null, 'metric', ['name' => $recent->name, 'workout_date' => '2019-11-01']);
    $page->call('$refresh')->assertSee(['01/11/2019', 'Later equal result'])->assertDontSee('Older winner');
    $action->correct($owner, $recent->id, 1, 'set', $recentSet->id, 'metric', ['set_type' => 'working', 'load' => '40', 'reps' => 11]);
    $page->call('$refresh')->assertSee('Older winner')->assertDontSee('Later equal result');

    $page->set('exactLoad', '45.36')->assertSet('canonicalLoad', '45.36');
    $owner->preferences()->updateOrCreate([], ['measurement_system' => 'imperial']);
    $page->call('$refresh')->assertSet('exactLoad', '100.002')->assertSet('canonicalLoad', '45.36')->assertSee('100.002');
    expect($oldSet->fresh()->load_kg)->toBe('45.36');
    $action->correct($owner, $old->id, 0, 'set', $oldSet->id, 'imperial', ['set_type' => 'warmup', 'load' => '100.002', 'reps' => 12]);
    $page->call('$refresh')->assertSee('Later equal result')->assertDontSee('Older winner');
    $action->delete($owner, $recent->id, 2);
    $page->call('$refresh')->assertSee($fallback->name)->assertDontSee($recent->name);
});

test('imperial exact load entry matches canonical kilograms and rejects a stale unit input', function () {
    $owner = User::factory()->onboarded()->create();
    $pref = $owner->preferences()->updateOrCreate([], ['measurement_system' => 'imperial']);
    $exercise = Exercise::factory()->shared()->create();
    $workout = recordWorkout($owner, $exercise, '2024-11-01', [['load_kg' => '45.36', 'reps' => 16]]);
    $page = Livewire::actingAs($owner)->test('pages::fitness.personal-records')->set('filterInput.exercise', (string) $exercise->id)
        ->assertSee('Exact load (lb)')->set('exactLoad', '100')->assertSet('canonicalLoad', '45.36')->assertSee('Most reps at selected load');
    $pref->update(['measurement_system' => 'metric']);
    $page->set('exactLoad', '120')->assertHasErrors('exactLoad')->assertSet('exactLoad', '45.36')->assertSet('canonicalLoad', '45.36');
    expect($workout->sets()->sole()->load_kg)->toBe('45.36');
});

test('personal records are paginated with an eager-loaded source and the exercise selector stays bounded', function () {
    $owner = User::factory()->onboarded()->create();
    $exercises = collect(range(1, 21))->map(fn ($position) => Exercise::factory()->shared()->create(['name' => sprintf('Catalog record %02d', $position)]));
    foreach ($exercises as $exercise) {
        recordWorkout($owner, $exercise, '2024-11-01', [['load_kg' => '35.00']]);
    }
    DB::enableQueryLog();
    try {
        $records = ExercisePersonalRecords::overview($owner, ExercisePersonalRecords::FILTERS, null);
        foreach ($records as $record) {
            $record->workoutSessionExercise->exercise->displayName('en');
            $record->workoutSessionExercise->workoutSession->name;
        }
        expect(DB::getQueryLog())->toHaveCount(5);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    expect($records->count())->toBe(15)->and($records->total())->toBe(21);
    Livewire::actingAs($owner)->test('pages::fitness.personal-records')
        ->assertDontSee('Catalog record 21')->call('nextPage')->assertSee('Catalog record 21')
        ->set('filterInput.search', 'Catalog record 21')->assertSet('paginators.page', 1)->assertSee('Catalog record 21')->assertDontSee('Catalog record 20');
});

test('personal records and contextual selections respect account, onboarding and module access', function () {
    $owner = User::factory()->onboarded()->create();
    $foreign = User::factory()->onboarded()->create();
    $privateExercise = Exercise::factory()->for($foreign)->create(['name' => 'Foreign private name']);
    $shared = Exercise::factory()->shared()->create(['name' => 'Recorded shared exercise']);
    recordWorkout($owner, $shared, '2024-11-01', [['load_kg' => '35.00']], session: ['name' => 'Owner qualifying session']);
    recordWorkout($owner, $privateExercise, '2024-11-01', [['load_kg' => '100.00']], session: ['name' => 'Private exercise reference']);
    recordWorkout($foreign, $shared, '2024-11-01', [['load_kg' => '150.00']], session: ['name' => 'Foreign qualifying session']);
    $url = route('fitness.workouts.records');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertRedirect(route('onboarding.index'));
    $this->actingAs($owner)->get(route('fitness.workouts.records', ['exercise' => $privateExercise->id]))->assertNotFound();
    Livewire::actingAs($owner)->test('pages::fitness.personal-records')
        ->set('filterInput.exercise', (string) $privateExercise->id)->assertNotFound();
    $page = Livewire::actingAs($owner)->test('pages::fitness.personal-records')
        ->assertSee('Owner qualifying session')->assertDontSee(['Foreign private name', 'Private exercise reference', 'Foreign qualifying session']);
    $this->actingAs($foreign);
    $page->call('resetFilters')->assertForbidden();
    Livewire::actingAs($owner)->test('pages::settings.modules')->call('saveVisibility', 'workouts', false)->assertReturned(true);
    $this->actingAs($owner)->get(route('fitness.workouts.records', ['exercise' => $shared->id]))->assertOk()->assertSee('Owner qualifying session');
});
