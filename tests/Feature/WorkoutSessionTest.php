<?php

use App\Actions\ManageWorkoutSession;
use App\Actions\StartWorkoutSession;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutProgramExercise;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use App\Support\FeatureRegistry;
use App\Support\PreviousWorkoutSets;
use App\Support\WorkoutSetValues;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function workoutTestToken(): string
{
    return (string) Str::uuid();
}

test('starting from a program day copies ordered prescriptions, creates pending sets, and launches from the builder', function () {
    $day = WorkoutProgramDay::factory()->create(['weekday' => 7]);
    $program = $day->workoutProgram;
    $catalog = Exercise::factory()->shared()->create(['name' => 'Flat press', 'name_km' => 'ចុចទ្រូង']);
    $first = WorkoutProgramExercise::factory()->for($day)->for($catalog)->create([
        ...$catalog->recordingConfiguration(), 'planned_load_kg' => '44.00', 'rest_seconds' => 90, 'notes' => 'First-plan notes.',
    ]);
    $secondExercise = Exercise::factory()->shared()->create();
    WorkoutProgramExercise::factory()->for($day)->for($secondExercise)->create([
        ...$secondExercise->recordingConfiguration(), 'position' => 2, 'planned_sets' => 2, 'planned_load_kg' => null,
    ]);

    $page = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->assertSee('Start workout')->call('startWorkout', $day->id)->assertHasNoErrors();
    $workout = $program->user->workoutSessions()->sole();
    $page->assertRedirect(route('fitness.workouts.show', $workout));
    $copies = $workout->exercises;

    expect($workout->only(['program_name', 'day_name', 'workout_program_id', 'workout_program_day_id']))->toBe([
        'program_name' => $program->name, 'day_name' => $day->name, 'workout_program_id' => $program->id, 'workout_program_day_id' => $day->id,
    ])->and($copies->pluck('position')->all())->toBe([1, 2])
        ->and($copies->first()->only(['exercise_name', 'exercise_name_km', 'prescription_notes', 'planned_load_kg', 'rest_seconds', 'load_convention']))->toBe([
            'exercise_name' => 'Flat press', 'exercise_name_km' => 'ចុចទ្រូង', 'prescription_notes' => 'First-plan notes.',
            'planned_load_kg' => '44.00', 'rest_seconds' => 90, 'load_convention' => $catalog->load_convention,
        ])
        ->and($copies->first()->sets()->pluck('status')->all())->toBe(array_fill(0, $first->planned_sets, 'pending'))
        ->and($copies->last()->sets()->pluck('position')->all())->toBe([1, 2])
        ->and($workout->sets()->whereNotNull('load_kg')->exists())->toBeFalse();
});

test('active starts resume, terminal token retries are idempotent, and the database rejects a second active session', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $start = app(StartWorkoutSession::class);
    $manage = app(ManageWorkoutSession::class);
    $token = workoutTestToken();
    $first = $start($owner, $token);

    expect($first->exercises()->count())->toBe(0)
        ->and($start($owner, workoutTestToken())->id)->toBe($first->id)
        ->and($start($other, $token)->id)->not->toBe($first->id);
    expect(fn () => WorkoutSession::factory()->for($owner)->create())->toThrow(UniqueConstraintViolationException::class);
    $manage->cancel($owner, $first->id, 0);

    expect($start($owner, $token)->status)->toBe('cancelled')
        ->and($start($owner, workoutTestToken())->id)->not->toBe($first->id);
    Livewire::actingAs($owner)->test('pages::fitness.workouts')->assertSee('Resume workout')->assertDontSee('Start empty workout');
});

test('program starts reject stale and inaccessible sources as well as empty, retired, and incompatible days', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $owner = $program->user;
    $start = app(StartWorkoutSession::class);
    $foreign = WorkoutProgramDay::factory()->create();
    $launch = fn (int $revision = 0) => $start($owner, workoutTestToken(), $program->id, $day->id, $revision);
    expect($launch)->toThrow(ValidationException::class, 'Add at least one exercise');
    expect(fn () => $launch(1))->toThrow(ValidationException::class, 'changed elsewhere');
    expect(fn () => $start($owner, workoutTestToken(), $program->id, $foreign->id, 0))->toThrow(ModelNotFoundException::class);

    $exercise = Exercise::factory()->shared()->create();
    $entry = WorkoutProgramExercise::factory()->for($day)->for($exercise)->create([...$exercise->recordingConfiguration(), 'equipment_type' => 'cable']);
    expect($launch)->toThrow(ValidationException::class, 'Review unavailable exercises');
    $entry->forceFill($exercise->recordingConfiguration())->save();
    $exercise->forceFill(['archived_at' => now()])->save();
    expect($launch)->toThrow(ValidationException::class, 'Review unavailable exercises');
    $exercise->delete();
    expect($launch)->toThrow(ValidationException::class, 'Review unavailable exercises');
    $program->forceFill(['archived_at' => now()])->save();
    expect($launch)->toThrow(AuthorizationException::class);
    $this->assertDatabaseEmpty('workout_sessions');
});

test('starting a legacy program day with duplicate catalog references requires reviewing the program', function () {
    $day = WorkoutProgramDay::factory()->create();
    $exercise = Exercise::factory()->shared()->create();
    foreach ([1, 2] as $position) {
        WorkoutProgramExercise::factory()->for($day)->for($exercise)->create([
            ...$exercise->recordingConfiguration(), 'position' => $position,
        ]);
    }
    $program = $day->workoutProgram;

    Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('startWorkout', $day->id)->assertHasErrors('startWorkout')
        ->assertSee('Review the day in Workout Programs before starting.');
    expect($day->exercises()->count())->toBe(2);
    $this->assertDatabaseEmpty('workout_sessions');
});

test('confirmed actuals, original names and prescriptions survive source edits and deletion', function () {
    $day = WorkoutProgramDay::factory()->create(['name' => 'Original day']);
    $program = $day->workoutProgram;
    $catalog = Exercise::factory()->shared()->create(['name' => 'Snapshot exercise']);
    $prescription = WorkoutProgramExercise::factory()->for($day)->for($catalog)->create([
        ...$catalog->recordingConfiguration(), 'planned_load_kg' => '44.00',
    ]);

    $workout = app(StartWorkoutSession::class)($program->user, workoutTestToken(), $program->id, $day->id, 0);
    $manage = app(ManageWorkoutSession::class);
    $entry = $workout->exercises()->sole();
    [$first, $second, $third] = $entry->sets;
    foreach ([['44', 12], ['44', 10], ['46', 8]] as $index => [$load, $reps]) {
        $manage->saveSet($program->user, $workout->id, $index, [$first, $second, $third][$index]->id, 'metric', ['load' => $load, 'reps' => $reps]);
    }
    $manage->finish($program->user, $workout->id, 3, false);

    $prescription->fill(['planned_load_kg' => '50.00'])->save();
    $catalog->forceFill(['name' => 'Renamed exercise'])->save();
    $day->update(['name' => 'Renamed day']);
    expect($entry->fresh()->planned_load_kg)->toBe('44.00');
    $program->delete();
    $catalog->delete();

    expect($workout->fresh()->only(['workout_program_id', 'workout_program_day_id', 'day_name', 'status']))->toBe([
        'workout_program_id' => null, 'workout_program_day_id' => null, 'day_name' => 'Original day', 'status' => 'completed',
    ])->and($entry->fresh()->only(['exercise_id', 'workout_program_exercise_id', 'exercise_name', 'planned_load_kg']))->toBe([
        'exercise_id' => null, 'workout_program_exercise_id' => null, 'exercise_name' => 'Snapshot exercise', 'planned_load_kg' => '44.00',
    ])->and($entry->sets()->get()->pluck('load_kg')->all())->toBe(['44.00', '44.00', '46.00'])
        ->and($entry->sets()->pluck('reps')->all())->toBe([12, 10, 8]);
});

test('valid sets record only the applicable actual values for each recording convention', function (string $mode, ?string $convention, array $draft, array $actual) {
    $entry = WorkoutSessionExercise::factory()->create(['tracking_mode' => $mode, 'load_convention' => $convention]);
    $set = WorkoutSet::factory()->for($entry)->create();
    $workout = $entry->workoutSession;
    $manage = app(ManageWorkoutSession::class);
    expect($manage->saveSet($workout->user, $workout->id, 0, $set->id, 'metric', $draft))->toBe(1);
    $saved = $set->fresh();
    expect($saved->only(['load_kg', 'reps', 'duration_seconds']))->toBe($actual)
        ->and($saved->status)->toBe('completed')
        ->and($saved->completed_at)->not->toBeNull();
    expect($manage->saveSet($workout->user, $workout->id, 1, $set->id, 'metric', $draft))->toBe(1)
        ->and($set->fresh()->completed_at->toIso8601String())->toBe($saved->completed_at->toIso8601String());
})->with([
    ...collect(['total_weight', 'per_side', 'per_dumbbell', 'machine_indicated', 'added_weight', 'assisted_weight'])->map(
        fn (string $convention) => ['weight_reps', $convention, ['load' => '0', 'reps' => 12], ['load_kg' => '0.00', 'reps' => 12, 'duration_seconds' => null]],
    )->all(),
    ['reps', 'bodyweight', ['reps' => 12], ['load_kg' => null, 'reps' => 12, 'duration_seconds' => null]],
    ['duration', null, ['duration' => 45], ['load_kg' => null, 'reps' => null, 'duration_seconds' => 45]],
]);

test('actual values reject malformed and incompatible measurements atomically', function (string $mode, array $draft, string $field) {
    $entry = WorkoutSessionExercise::factory()->create(['tracking_mode' => $mode]);
    $set = WorkoutSet::factory()->for($entry)->create();
    $workout = $entry->workoutSession;
    $page = Livewire::actingAs($workout->user)->test('pages::fitness.workout-session', ['session' => $workout->id])
        ->set('setDrafts.'.$set->id, $draft)->call('saveSet', $set->id, false)
        ->assertHasErrors('setDrafts.'.$set->id.'.'.$field)->assertSet('setDrafts.'.$set->id, $draft);
    expect($set->fresh()->status)->toBe('pending')->and($workout->fresh()->revision)->toBe(0);
})->with([
    ['weight_reps', ['load' => '1000.01', 'reps' => 8], 'load'],
    ['weight_reps', ['load' => '1.234', 'reps' => 8], 'load'],
    ['weight_reps', ['load' => 'invalid', 'reps' => 8], 'load'],
    ['weight_reps', ['load' => null, 'reps' => 8], 'load'],
    ['reps', ['load' => 0, 'reps' => 8], 'load'],
    ['reps', ['reps' => 1001], 'reps'],
    ['duration', ['duration' => 3601], 'duration'],
    ['duration', ['duration' => 30, 'reps' => 5], 'reps'],
]);

test('weight prefills round trip canonically and changed units reject stale weight drafts', function () {
    $entry = WorkoutSessionExercise::factory()->create(['planned_load_kg' => '44.13']);
    $set = WorkoutSet::factory()->for($entry)->create();
    $workout = $entry->workoutSession;
    $owner = $workout->user;
    $owner->preferences()->updateOrCreate([], ['measurement_system' => 'imperial']);
    $manage = app(ManageWorkoutSession::class);
    $shown = WorkoutSetValues::draft($set, $entry, 'imperial')['load'];
    $manage->saveSet($owner, $workout->id, 0, $set->id, 'imperial', ['load' => $shown, 'reps' => 10]);
    expect($set->fresh()->load_kg)->toBe('44.13');
    $owner->preferences()->update(['measurement_system' => 'metric']);
    expect(fn () => $manage->saveSet($owner, $workout->id, 1, $set->id, 'imperial', ['load' => '100.125', 'reps' => 9], true))
        ->toThrow(ValidationException::class, 'measurement units changed');
    expect($set->fresh()->load_kg)->toBe('44.13')->and($workout->fresh()->revision)->toBe(1);
});

test('single-set saves retain other drafts while corrections, reopening, skip and removal remain explicit', function () {
    $entry = WorkoutSessionExercise::factory()->create();
    [$one, $two] = [WorkoutSet::factory()->for($entry)->create(), WorkoutSet::factory()->for($entry)->create(['position' => 2])];
    $workout = $entry->workoutSession;
    $page = Livewire::actingAs($workout->user)->test('pages::fitness.workout-session', ['session' => $workout->id])
        ->assertSeeHtml('wire:click="saveSet('.$one->id.', false)"')
        ->set('setDrafts.'.$one->id, ['load' => '44', 'reps' => '12'])
        ->set('setDrafts.'.$two->id.'.reps', '9')
        ->call('saveSet', $one->id, false)->assertHasNoErrors()->assertSet('setDrafts.'.$two->id.'.reps', '9')
        ->assertSeeHtml('wire:click="saveSet('.$one->id.', true)"')
        ->set('setDrafts.'.$one->id.'.load', '46')->call('saveSet', $one->id, true)->assertHasNoErrors();
    expect($one->fresh()->load_kg)->toBe('46.00');
    $action = app(ManageWorkoutSession::class);
    expect(fn () => $action->removeSet($workout->user, $workout->id, 2, $one->id, false))->toThrow(ValidationException::class);
    $page->call('updateSet', $one->id, 'reopen')->assertHasNoErrors();
    expect($one->fresh()->only(['status', 'load_kg', 'completed_at']))->toBe(['status' => 'pending', 'load_kg' => null, 'completed_at' => null]);
    $page->call('updateSet', $two->id, 'skip')->call('updateSet', $one->id, 'warmup')
        ->call('requestRemoveSet', $one->id)->call('removeConfirmedSet')->assertHasNoErrors();
    expect($entry->sets()->sole()->only(['id', 'status', 'position', 'reps']))->toBe(['id' => $two->id, 'status' => 'skipped', 'position' => 1, 'reps' => null]);
});

test('the picker and save reject repeat catalog IDs but allow distinct exercises and previously removed choices', function () {
    $workout = WorkoutSession::factory()->create();
    $exercise = Exercise::factory()->shared()->create(['name' => 'Incline press']);
    $variation = Exercise::factory()->shared()->create(['name' => $exercise->name, 'equipment_type' => 'dumbbell']);
    $manage = app(ManageWorkoutSession::class);
    $page = Livewire::actingAs($workout->user)->test('pages::fitness.workout-session', ['session' => $workout->id])
        ->call('openPicker')->call('chooseExercise', $exercise->id)->assertHasNoErrors();
    $first = $workout->exercises()->sole();
    $page->call('openPicker')->assertSee('Already added')->assertDontSeeHtml('wire:click="chooseExercise('.$exercise->id.')"')
        ->call('showCatalogDetails', $exercise->id)->assertSee('Already added')
        ->call('chooseExercise', $exercise->id)->assertHasErrors('workout')
        ->assertSee('Add a set to the existing entry.');
    expect(fn () => $manage->addExercise($workout->user, $workout->id, 1, $exercise->id))
        ->toThrow(ValidationException::class, 'already in this workout');
    expect($workout->fresh()->revision)->toBe(1);

    $page->call('closeExerciseDetails')->call('chooseExercise', $variation->id)->assertHasNoErrors()
        ->call('requestRemoveExercise', $first->id, false)->assertHasNoErrors()
        ->call('openPicker')->assertSeeHtml('wire:click="chooseExercise('.$exercise->id.')"')
        ->call('chooseExercise', $exercise->id)->assertHasNoErrors();
    expect($workout->exercises()->pluck('exercise_id')->all())->toBe([$variation->id, $exercise->id]);
});

test('legacy duplicate entries remain readable and independently manageable with their sets and notes intact', function () {
    $workout = WorkoutSession::factory()->create();
    $exercise = Exercise::factory()->shared()->create();
    foreach (range(1, 3) as $position) {
        $entry = WorkoutSessionExercise::factory()->for($workout)->for($exercise)->create([
            'exercise_name' => $exercise->name, 'position' => $position,
        ]);
        WorkoutSet::factory()->for($entry)->create();
    }
    [$first, $middle, $last] = $workout->exercises;
    $page = Livewire::actingAs($workout->user)->test('pages::fitness.workout-session', ['session' => $workout->id]);
    $page->assertSee($exercise->name)->call('openWorkoutDetails', 'exercise', $last->id)->set('details.notes', 'Same exercise, separate entry.')
        ->set('details.rest_seconds', 90)->call('saveWorkoutDetails')->call('addSet', $last->id)
        ->call('sortExercise', (string) $last->id, 0)->assertHasNoErrors();
    expect($workout->exercises()->pluck('id')->all())->toBe([$last->id, $first->id, $middle->id])
        ->and($last->fresh()->notes)->toBe('Same exercise, separate entry.')
        ->and($last->sets()->pluck('position')->all())->toBe([1, 2])
        ->and($last->fresh()->rest_seconds)->toBe(90);
    $page->call('requestRemoveExercise', $first->id, false)->call('openPicker')->assertSee('Already added');
    expect($workout->exercises()->pluck('id')->all())->toBe([$last->id, $middle->id]);
});

test('exercise removal confirms recorded results or selected drafts and preserves sources, other drafts and order', function () {
    $day = WorkoutProgramDay::factory()->create();
    $prescription = WorkoutProgramExercise::factory()->for($day)->create();
    $workout = WorkoutSession::factory()->for($day->workoutProgram->user)->create();
    $first = WorkoutSessionExercise::factory()->for($workout)->create([
        'exercise_id' => $prescription->exercise_id, 'workout_program_exercise_id' => $prescription->id,
    ]);
    $second = WorkoutSessionExercise::factory()->for($workout)->create(['position' => 2]);
    $third = WorkoutSessionExercise::factory()->for($workout)->create(['position' => 3]);
    $completed = WorkoutSet::factory()->for($first)->completed()->create();
    $pending = WorkoutSet::factory()->for($first)->create(['position' => 2]);
    $untouched = WorkoutSet::factory()->for($second)->create();
    $draft = WorkoutSet::factory()->for($third)->create();
    $manage = app(ManageWorkoutSession::class);
    expect(fn () => $manage->removeExercise($workout->user, $workout->id, 0, $first->id))
        ->toThrow(ValidationException::class, 'recorded sets');
    expect($workout->fresh()->revision)->toBe(0);

    $page = Livewire::actingAs($workout->user)->test('pages::fitness.workout-session', ['session' => $workout->id])
        ->set('setDrafts.'.$draft->id.'.reps', '14')
        ->call('requestRemoveExercise', $third->id, true)->assertSet('review', 'remove-exercise')
        ->assertSee('Unsaved set inputs for this exercise will be discarded.')->call('closeReview')
        ->call('requestRemoveExercise', $second->id, false)->assertSet('review', null)
        ->call('requestRemoveExercise', $first->id, false)->assertSet('review', 'remove-exercise')
        ->assertSee('Recorded results for this exercise will be permanently deleted.');
    $this->assertModelExists($completed);
    $page->call('removeConfirmedExercise')->assertHasNoErrors()
        ->assertSet('setDrafts.'.$draft->id.'.reps', '14')
        ->assertSet('removeExerciseId', null)->assertSet('setBaselines', [$draft->id => ['load' => null, 'reps' => null, 'duration' => null]])
        ->call('reviewWorkout', 'finish')->assertSee('Complete at least one set before finishing.');

    foreach ([$first, $second, $completed, $pending, $untouched] as $removed) {
        $this->assertModelMissing($removed);
    }
    $this->assertModelExists($prescription);
    $this->assertModelExists($prescription->exercise);
    $this->assertModelExists($draft);
    expect($third->fresh()->position)->toBe(1)
        ->and($workout->fresh()->revision)->toBe(2);
});

test('exercise removal rejects foreign IDs, unrequested confirmation, stale revisions and terminal workouts', function () {
    $entry = WorkoutSessionExercise::factory()->create();
    $foreign = WorkoutSessionExercise::factory()->create();
    $workout = $entry->workoutSession;
    $owner = $workout->user;
    $action = app(ManageWorkoutSession::class);
    $logger = fn () => Livewire::actingAs($owner)->test('pages::fitness.workout-session', ['session' => $workout->id]);
    $logger()->call('removeConfirmedExercise')->assertNotFound();
    $logger()->call('requestRemoveExercise', $foreign->id, false)->assertNotFound();
    expect(fn () => $action->removeExercise($foreign->workoutSession->user, $workout->id, 0, $entry->id, true))->toThrow(ModelNotFoundException::class);
    expect(fn () => $action->removeExercise($owner, $workout->id, 1, $entry->id))->toThrow(ValidationException::class, 'changed elsewhere');
    $action->cancel($owner, $workout->id, 0);
    $logger()->call('requestRemoveExercise', $entry->id, false)->assertForbidden();
    expect(fn () => $action->removeExercise($owner, $workout->id, 1, $entry->id, true))->toThrow(AuthorizationException::class);
    $this->assertModelExists($entry);
    $this->assertModelExists($foreign);
});

test('the active header and finish review receive the same clock anchored to server time', function () {
    $this->freezeSecond();
    $workout = WorkoutSession::factory()->create(['started_at' => now()->subSeconds(32)]);
    WorkoutSessionExercise::factory()->for($workout)->create();
    $timer = 'x-text="elapsed()"';
    $page = Livewire::actingAs($workout->user)->test('pages::fitness.workout-session', ['session' => $workout->id])
        ->assertSet('startedAt', $workout->started_at->getTimestamp())
        ->assertSet('serverClock', now()->getTimestampMs())->assertSeeHtml($timer)->assertSee('0:00:32');
    $finishAction = 'wire:click="reviewWorkout(\'finish\')"';
    expect(substr_count($page->html(), $finishAction))->toBe(2);
    $this->travel(6)->seconds();
    $page->call('reviewWorkout', 'finish')->assertSet('serverClock', now()->getTimestampMs())->assertSee('0:00:38');
    expect(substr_count($page->html(), $timer))->toBe(2);
    $page->call('reviewWorkout', 'cancel')->call('confirmEnd')->assertDontSeeHtml($timer)
        ->assertDontSeeHtml($finishAction)->assertSee('0:00:38');
    $this->travel(1)->minutes();
    expect($workout->fresh()->elapsedSeconds())->toBe(38);
});

test('workout dates use the start timezone and elapsed time freezes on finish', function () {
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(1, 15));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $start = app(StartWorkoutSession::class);
    $workout = $start($owner, workoutTestToken());
    $entry = WorkoutSessionExercise::factory()->for($workout)->create();
    $set = WorkoutSet::factory()->for($entry)->completed()->create();
    WorkoutSet::factory()->for($entry)->create(['position' => 2]);
    $manage = app(ManageWorkoutSession::class);
    expect(fn () => $manage->finish($owner, $workout->id, 0, false))->toThrow(ValidationException::class, 'unfinished sets');
    $owner->preferences()->update(['timezone' => 'Asia/Phnom_Penh']);
    $this->travel(3)->hours();
    $manage->finish($owner, $workout->id, 0, true, 'Morning notes');
    $saved = $workout->fresh();
    $this->travel(2)->hours();
    $manage->finish($owner, $workout->id, 0, true, 'Retry notes');

    expect($saved->workout_date->toDateString())->toBe('2026-12-02')
        ->and($saved->timezone)->toBe('America/Los_Angeles')
        ->and($workout->fresh()->elapsedSeconds())->toBe(10800)
        ->and($workout->fresh()->notes)->toBe('Morning notes')
        ->and($workout->fresh()->completed_at->toIso8601String())->toBe($saved->completed_at->toIso8601String())
        ->and($workout->sets()->where('status', 'skipped')->count())->toBe(1)
        ->and($set->fresh()->status)->toBe('completed');
    expect(fn () => $manage->addSet($owner, $workout->id, 1, $entry->id))->toThrow(AuthorizationException::class);
});

test('termination requires completed performance for finish and cancel is read-only and idempotent', function () {
    $workout = WorkoutSession::factory()->create();
    $page = Livewire::actingAs($workout->user)->test('pages::fitness.workout-session', ['session' => $workout->id])
        ->call('reviewWorkout', 'finish')->call('confirmEnd')->assertHasErrors('workout')
        ->call('reviewWorkout', 'cancel')->call('confirmEnd')->assertSee('Workout summary')->assertSee('Cancelled');
    $canceled = $workout->fresh();
    $this->travel(15)->minutes();
    $manage = app(ManageWorkoutSession::class);
    $manage->cancel($workout->user, $workout->id, 0);
    expect($workout->fresh()->cancelled_at->toIso8601String())->toBe($canceled->cancelled_at->toIso8601String());
    $page->call('reviewWorkout', 'finish')->assertForbidden();
});

test('rest starts for working sets, can be adjusted or skipped, and clears at finish', function () {
    $entry = WorkoutSessionExercise::factory()->create(['rest_seconds' => 60]);
    $workout = $entry->workoutSession;
    $working = WorkoutSet::factory()->for($entry)->create();
    $warmup = WorkoutSet::factory()->for($entry)->create(['position' => 2, 'set_type' => 'warmup']);
    $manage = app(ManageWorkoutSession::class);
    $this->freezeTime(function () use ($workout, $working, $warmup, $manage): void {
        $manage->saveSet($workout->user, $workout->id, 0, $warmup->id, 'metric', ['load' => 0, 'reps' => 5]);
        expect($workout->fresh()->rest_ends_at)->toBeNull();
        $manage->saveSet($workout->user, $workout->id, 1, $working->id, 'metric', ['load' => 44, 'reps' => 8]);
        expect($workout->fresh()->rest_ends_at->getTimestamp())->toBe(now()->addSeconds(60)->getTimestamp());
        $manage->adjustRest($workout->user, $workout->id, 2, 15);
        expect($workout->fresh()->rest_ends_at->getTimestamp())->toBe(now()->addSeconds(75)->getTimestamp());
        $manage->adjustRest($workout->user, $workout->id, 3, -15);
        $manage->adjustRest($workout->user, $workout->id, 4, 0);
        expect($workout->fresh()->rest_ends_at)->toBeNull();
        $workout->forceFill(['rest_ends_at' => now()->addSeconds(3600)])->save();
        expect($manage->adjustRest($workout->user, $workout->id, 5, 15))->toBe(5);
        $manage->finish($workout->user, $workout->id, 5, false);
        expect($workout->fresh()->rest_ends_at)->toBeNull();
    });
});

test('previous sets use comparable completed owner sessions and skip ambiguous duplicate entries', function () {
    $current = WorkoutSessionExercise::factory()->create();
    $workout = $current->workoutSession;
    $old = WorkoutSession::factory()->for($workout->user)->completed()->create(['completed_at' => now()->subDay()]);
    $comparable = WorkoutSessionExercise::factory()->for($old)->create(['exercise_id' => $current->exercise_id]);
    $saved = WorkoutSet::factory()->for($comparable)->completed()->create();
    $later = WorkoutSession::factory()->for($workout->user)->completed()->create();
    $wrong = WorkoutSessionExercise::factory()->for($later)->create(['exercise_id' => $current->exercise_id, 'equipment_type' => 'smith_machine']);
    WorkoutSet::factory()->for($wrong)->completed()->create(['load_kg' => 70]);
    $foreign = WorkoutSessionExercise::factory()->for(WorkoutSession::factory()->completed())->create(['exercise_id' => $current->exercise_id]);
    WorkoutSet::factory()->for($foreign)->completed()->create(['load_kg' => 80]);
    $cancelled = WorkoutSession::factory()->for($workout->user)->create(['status' => 'cancelled', 'cancelled_at' => now()]);
    $fromCancelled = WorkoutSessionExercise::factory()->for($cancelled)->create(['exercise_id' => $current->exercise_id]);
    WorkoutSet::factory()->for($fromCancelled)->completed()->create(['load_kg' => 90]);

    expect(PreviousWorkoutSets::forSession($workout)[$current->id]['1:working']->id)->toBe($saved->id);
    WorkoutSessionExercise::factory()->for($old)->create(['exercise_id' => $current->exercise_id, 'position' => 2]);
    expect(PreviousWorkoutSets::forSession($workout))->toBe([]);
});

test('ownership and revision checks prevent foreign and stale set mutations and account deletion cascades', function () {
    $entry = WorkoutSessionExercise::factory()->create();
    $set = WorkoutSet::factory()->for($entry)->create();
    $foreignSet = WorkoutSet::factory()->create();
    $workout = $entry->workoutSession;
    $owner = $workout->user;
    $logger = fn () => Livewire::actingAs($owner)->test('pages::fitness.workout-session', ['session' => $workout->id]);
    $stale = $logger();

    $this->actingAs($foreignSet->workoutSessionExercise->workoutSession->user)->get(route('fitness.workouts.show', $workout))->assertNotFound();
    $logger()->call('saveSet', $foreignSet->id, false)->assertNotFound();
    $logger()->call('addSet', $foreignSet->workout_session_exercise_id)->assertNotFound();
    $logger()->set('setDrafts.'.$set->id, ['load' => 44, 'reps' => 10])->call('saveSet', $set->id, false)->assertHasNoErrors();

    $stale->call('addSet', $entry->id)->assertHasErrors('workout');
    $this->actingAs($foreignSet->workoutSessionExercise->workoutSession->user);
    $stale->call('reloadWorkout')->assertForbidden();
    expect($entry->sets()->count())->toBe(1);
    $owner->delete();
    $this->assertModelMissing($workout);
    $this->assertModelMissing($entry);
    $this->assertModelMissing($set);
    $this->assertModelExists($foreignSet);
});

test('workouts are visible by default and hidden workspaces preserve authorized access', function () {
    $owner = User::factory()->onboarded()->create();
    $url = route('fitness.workouts');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($owner)->get(route('fitness.index'))->assertSee($url);
    expect(app(FeatureRegistry::class)->all()[FeatureRegistry::WORKOUTS]['route'])->toBe('fitness.workouts');
    Livewire::test('pages::settings.modules')->assertSet('visibility.workouts', true)->call('saveVisibility', 'workouts', false)->assertReturned(true)
        ->call('saveVisibility', 'exercise_library', false)->assertReturned(true)
        ->call('saveVisibility', 'workout_programs', false)->assertReturned(true);
    $this->get(route('fitness.index'))->assertDontSee($url);
    Livewire::test('pages::fitness.workouts')->call('startEmpty')->assertHasNoErrors();
    $record = $owner->workoutSessions()->sole();
    $this->actingAs($owner)->get(route('fitness.workouts.show', $record))->assertOk()->assertSee('Add an exercise');
    $option = Exercise::factory()->shared()->create(['name' => 'Shared press']);
    Livewire::test('pages::fitness.workout-session', ['session' => $record->id])
        ->call('openPicker')->assertSee('Shared press')->call('chooseExercise', $option->id)->assertHasNoErrors();
    expect($record->exercises()->sole()->exercise_id)->toBe($option->id);
});
