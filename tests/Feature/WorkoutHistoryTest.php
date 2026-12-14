<?php

use App\Actions\ManageWorkoutSession;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutProgramExercise;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use App\Support\PreviousWorkoutSets;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('history is private, defaults to completed sessions and sorts newest date, terminal time and ID first', function () {
    $owner = User::factory()->onboarded()->create();
    $history = WorkoutSession::factory()->for($owner)->completed();
    $history->count(13)->create(['workout_date' => '2026-10-01']);
    $history->create(['name' => 'Earlier terminal time', 'workout_date' => '2026-10-02', 'completed_at' => '2026-10-06 08:00:00']);
    $recent = $history->create(['name' => 'First identical finish', 'workout_date' => '2026-10-02', 'completed_at' => '2026-10-06 09:00:00']);
    $latest = $history->create(['name' => 'Second identical finish', 'workout_date' => '2026-10-02', 'completed_at' => '2026-10-06 09:00:00']);
    $entry = WorkoutSessionExercise::factory()->for($latest)->create();
    WorkoutSet::factory()->for($entry)->completed()->create();
    WorkoutSet::factory()->for($entry)->create(['position' => 2, 'status' => 'skipped']);
    WorkoutSet::factory()->for($entry)->create(['position' => 3]);
    WorkoutSession::factory()->for($owner)->create(['name' => 'Active private workout']);
    WorkoutSession::factory()->for($owner)->create(['name' => 'Cancelled private workout', 'status' => 'cancelled', 'cancelled_at' => now()]);
    WorkoutSession::factory()->completed()->create(['name' => 'Foreign private workout']);

    $page = Livewire::actingAs($owner)->test('pages::fitness.workout-history')
        ->assertSeeInOrder([$latest->name, $recent->name, 'Earlier terminal time'])
        ->assertSee(['16 workouts', '1 completed exercise', '1 completed set'])
        ->assertDontSee(['Cancelled private workout', 'Active private workout', 'Foreign private workout']);
    expect(substr_count($page->html(), 'wire:key="history-workout-'))->toBe(15);
    $page->call('nextPage')->assertDontSee($latest->name)
        ->set('filterInput.status', 'all')->assertSet('paginators.page', 1)->assertSee('Cancelled private workout')
        ->set('filterInput.status', 'cancelled')->assertSee('Cancelled private workout')->assertDontSee($latest->name);
});

test('history combines inclusive dates, program categories, catalog identity and search over preserved names', function () {
    $owner = User::factory()->onboarded()->create();
    $program = WorkoutProgram::factory()->for($owner)->create(['name' => 'Renamed routine']);
    $deleted = WorkoutProgram::factory()->for($owner)->create(['name' => 'Deleted routine']);
    $otherProgram = WorkoutProgram::factory()->create(['name' => 'Foreign program option']);
    $exercise = Exercise::factory()->shared()->create(['name' => 'Cable row']);
    $differentExercise = Exercise::factory()->shared()->create(['name' => 'Cable row']);
    $otherExercise = Exercise::factory()->create(['name' => 'Foreign exercise option']);
    $factory = WorkoutSession::factory()->for($owner)->completed();
    $current = $factory->create([
        'name' => 'Program workout', 'workout_date' => '2026-10-02', 'workout_program_id' => $program->id,
        'program_name' => 'Original program', 'day_name' => 'Upper 100% day',
    ]);
    $adHoc = $factory->create(['name' => 'Independent workout', 'workout_date' => '2026-10-03']);
    $removed = $factory->create([
        'name' => 'Retained workout', 'workout_date' => '2026-10-01',
        'workout_program_id' => $deleted->id, 'program_name' => 'Deleted routine', 'day_name' => 'Saved day',
    ]);
    $deleted->delete();
    WorkoutSessionExercise::factory()->for($current)->for($exercise)->create();
    WorkoutSessionExercise::factory()->for($adHoc)->for($differentExercise)->create();

    $page = Livewire::actingAs($owner)->test('pages::fitness.workout-history')
        ->set('filterInput.program', 'deleted')->assertSee([$removed->name, 'Saved day'])
        ->assertDontSee([$adHoc->name, $current->name])
        ->set('filterInput.program', 'ad_hoc')->assertSee($adHoc->name)->assertDontSee($removed->name)
        ->set('filterInput.program', (string) $program->id)
        ->set('filterInput.search', '100%')->assertSee($current->name)
        ->set('filterInput.from', '2026-10-02')->set('filterInput.to', '2026-10-02')->assertSee($current->name)
        ->set('filterInput.exercise', (string) $differentExercise->id)->assertSee('No workouts found')
        ->set('filterInput.exercise', (string) $exercise->id)->assertSee($current->name)
        ->set('filterInput.to', '2026-10-01')->assertHasErrors('filterInput.to')
        ->assertSee(['Showing results for the last valid filters.', $current->name])
        ->call('resetFilters')->assertHasNoErrors()->set('filterInput.to', '2026-10-01')
        ->assertSee($removed->name)->assertDontSee([$current->name, $adHoc->name])
        ->call('resetFilters')->set('filterInput.search', 'Original program')->assertSee($current->name);
    $page->set('filterInput.program', (string) $otherProgram->id)->assertHasErrors('filterInput.program')
        ->call('resetFilters')->set('filterInput.exercise', (string) $otherExercise->id)->assertHasErrors('filterInput.exercise')
        ->assertDontSee(['Foreign program option', 'Foreign exercise option']);
});

test('bounded filter options can be narrowed on the server without dropping a selected option', function () {
    $owner = User::factory()->onboarded()->create();
    $workout = WorkoutSession::factory()->for($owner)->completed()->create();
    foreach (range(1, 21) as $position) {
        $exercise = Exercise::factory()->shared()->create(['name' => sprintf('Catalog row %02d', $position)]);
        WorkoutSessionExercise::factory()->for($workout)->for($exercise)->create(['position' => $position]);
    }
    $last = $workout->exercises()->where('position', 21)->sole()->exercise;
    Livewire::actingAs($owner)->test('pages::fitness.workout-history')
        ->assertSee('Catalog row 20')->assertDontSee($last->name)
        ->set('optionSearch', $last->name)->assertSee($last->name)
        ->set('filterInput.exercise', (string) $last->id)->set('optionSearch', 'Catalog row 01')
        ->assertSee([$last->name, 'Catalog row 01', $workout->name])->assertDontSee('Catalog row 20');
});

test('exercise history shows each matching completed occurrence with its own recording context', function () {
    $owner = User::factory()->onboarded()->create();
    $catalog = Exercise::factory()->shared()->create(['name' => 'Current catalog name']);
    $workout = WorkoutSession::factory()->for($owner)->completed()->create(['name' => 'Recorded workout', 'workout_date' => '2026-10-02']);
    $first = WorkoutSessionExercise::factory()->for($workout)->for($catalog)->create(['exercise_name' => 'Original barbell press']);
    $second = WorkoutSessionExercise::factory()->for($workout)->for($catalog)->create([
        'position' => 2, 'exercise_name' => 'Original machine press', 'equipment_type' => 'plate_loaded_machine', 'load_convention' => 'per_side',
    ]);
    WorkoutSet::factory()->for($first)->completed()->create(['reps' => 8]);
    WorkoutSet::factory()->for($second)->completed()->create(['load_kg' => '20.00', 'reps' => 5, 'set_type' => 'warmup']);
    WorkoutSet::factory()->for($second)->create(['position' => 2, 'status' => 'skipped']);
    $wrong = WorkoutSession::factory()->for($owner)->completed()->create(['name' => 'Same label, different ID']);
    WorkoutSet::factory()->for(WorkoutSessionExercise::factory()->for($wrong)->create(['exercise_name' => $catalog->name]))->completed()->create();
    $cancelled = WorkoutSession::factory()->for($owner)->create(['name' => 'Cancelled results', 'status' => 'cancelled', 'cancelled_at' => now()]);
    WorkoutSet::factory()->for(WorkoutSessionExercise::factory()->for($cancelled)->for($catalog))->completed()->create();
    $foreign = WorkoutSession::factory()->completed()->create(['name' => 'Foreign results']);
    WorkoutSet::factory()->for(WorkoutSessionExercise::factory()->for($foreign)->for($catalog))->completed()->create();

    $page = Livewire::actingAs($owner)->test('pages::fitness.exercise-history', ['exercise' => $catalog->id])
        ->assertSee([
            $workout->name, 'Original barbell press', 'Original machine press', 'Working set', 'Warm-up',
            'Total weight', 'Per side', '44 kg × 8 reps', '20 kg × 5 reps',
        ])->assertDontSee(['Same label, different ID', 'Cancelled results', 'Foreign results', 'Set 2'])
        ->assertSee(route('fitness.workouts.show', $workout))
        ->set('filterInput.from', '2026-10-03')->assertSee('No recorded performance')
        ->call('resetFilters')->set('filterInput.to', '2026-10-02')->assertSee($workout->name);

    $catalog->delete();
    $page->call('$refresh')->assertNotFound();
    $this->actingAs($owner)->get(route('fitness.workouts.show', $workout))
        ->assertOk()->assertSee(['Original barbell press', 'Original machine press', 'Catalog instructions are unavailable.']);
});

test('civil date and note corrections preserve workout durations, original timestamps and prescription snapshots', function () {
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(1, 15));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $workout = WorkoutSession::factory()->for($owner)->completed()->create(['workout_date' => '2026-12-03']);
    $entry = WorkoutSessionExercise::factory()->for($workout)->create(['planned_load_kg' => '48.00', 'prescription_notes' => 'Original plan']);
    $set = WorkoutSet::factory()->for($entry)->completed()->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.workout-session', ['session' => $workout->id])
        ->assertSet('serverClock', 0)->assertDontSee('Add set')
        ->call('openCorrection')->set('details.name', 'Corrected workout')->set('details.notes', 'Session correction')
        ->call('saveWorkoutDetails')->assertHasErrors('details.workout_date')
        ->assertSet('details.name', 'Corrected workout')
        ->set('details.workout_date', '2026-12-02')->call('saveWorkoutDetails')->assertHasNoErrors()
        ->assertSee(['Corrected workout', '02/12/2026', '1:00:00'])
        ->call('openCorrection', 'exercise', $entry->id)->set('details.notes', 'Exercise correction')
        ->call('saveWorkoutDetails')->assertHasNoErrors();

    $saved = $workout->fresh();
    expect($saved->workout_date->toDateString())->toBe('2026-12-02')
        ->and($saved->only(['status', 'started_at', 'completed_at', 'cancelled_at', 'rest_ends_at', 'timezone']))->toEqual($workout->only(['status', 'started_at', 'completed_at', 'cancelled_at', 'rest_ends_at', 'timezone']))
        ->and($saved->notes)->toBe('Session correction')->and($saved->revision)->toBe(2)
        ->and($entry->fresh()->only(['planned_load_kg', 'prescription_notes', 'notes']))
        ->toBe(['planned_load_kg' => '48.00', 'prescription_notes' => 'Original plan', 'notes' => 'Exercise correction']);
    $this->assertModelExists($set);
    $page->call('openCorrection')->call('saveWorkoutDetails')->assertHasNoErrors();
    expect($workout->fresh()->revision)->toBe(2);
});

test('completed set corrections reuse unit validation, preserve completion and reach previous performance', function () {
    $owner = User::factory()->onboarded()->create();
    $preference = $owner->preferences()->updateOrCreate([], ['measurement_system' => 'imperial']);
    $workout = WorkoutSession::factory()->for($owner)->completed()->create();
    $entry = WorkoutSessionExercise::factory()->for($workout)->create();
    $set = WorkoutSet::factory()->for($entry)->completed()->create(['set_type' => 'warmup']);
    $active = WorkoutSession::factory()->for($owner)->create();
    $next = WorkoutSessionExercise::factory()->for($active)->create(['exercise_id' => $entry->exercise_id]);
    $page = Livewire::actingAs($owner)->test('pages::fitness.workout-session', ['session' => $workout->id])
        ->call('openCorrection', 'set', $set->id)->assertSee('Weight (lb)')
        ->call('saveWorkoutDetails')->assertHasNoErrors()->assertSet('revision', 0)
        ->call('openCorrection', 'set', $set->id)->set('details.load', '100.0009')
        ->call('saveWorkoutDetails')->assertHasErrors('details.load')->set('details.load', '100');
    $preference->update(['measurement_system' => 'metric']);
    $page->call('saveWorkoutDetails')->assertHasErrors('workout');
    expect($set->fresh()->load_kg)->toBe('44.00');
    $preference->update(['measurement_system' => 'imperial']);
    $page->set('details.reps', '11')->set('details.set_type', 'working')->set('details.notes', 'Updated actual and type')
        ->call('saveWorkoutDetails')->assertHasNoErrors()->assertSet('revision', 1);

    expect($set->fresh()->only(['load_kg', 'reps', 'set_type', 'status', 'notes', 'completed_at']))
        ->toEqual([
            'load_kg' => '45.36', 'reps' => 11, 'set_type' => 'working', 'status' => 'completed',
            'notes' => 'Updated actual and type', 'completed_at' => $set->completed_at,
        ]);
    expect(PreviousWorkoutSets::forSession($active)[$next->id]['1:working']->reps)->toBe(11);
});

test('historical actuals support timed and reps-only sets and cannot complete pending or skipped sets', function () {
    $workout = WorkoutSession::factory()->completed()->create();
    $timed = WorkoutSessionExercise::factory()->for($workout)->create(['tracking_mode' => 'duration', 'load_convention' => null]);
    $bodyweight = WorkoutSessionExercise::factory()->for($workout)->create(['position' => 2, 'tracking_mode' => 'reps', 'load_convention' => 'bodyweight']);
    $timer = WorkoutSet::factory()->for($timed)->completed()->create(['load_kg' => null, 'reps' => null, 'duration_seconds' => 32]);
    $reps = WorkoutSet::factory()->for($bodyweight)->completed()->create(['load_kg' => null]);
    $skipped = WorkoutSet::factory()->for($bodyweight)->create(['position' => 2, 'status' => 'skipped']);
    $action = app(ManageWorkoutSession::class);
    $save = fn (int $revision, WorkoutSet $set, array $draft) => $action->correct($workout->user, $workout->id, $revision, 'set', $set->id, 'metric', ['set_type' => 'working', ...$draft]);
    expect($save(0, $timer, ['duration' => 45]))->toBe(1)
        ->and($save(1, $reps, ['reps' => 13]))->toBe(2);
    expect(fn () => $save(2, $skipped, ['reps' => 12]))->toThrow(ValidationException::class);
    expect($save(2, $skipped, ['notes' => 'Skipped for time']))->toBe(3);
    expect($timer->fresh()->duration_seconds)->toBe(45)
        ->and($reps->fresh()->reps)->toBe(13)
        ->and($skipped->fresh()->only(['status', 'reps', 'notes']))->toBe(['status' => 'skipped', 'reps' => null, 'notes' => 'Skipped for time']);
});

test('stale historical edits and confirmations fail before deletion can cascade', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $prescription = WorkoutProgramExercise::factory()->for($day)->create();
    $owner = $program->user;
    $record = WorkoutSession::factory()->for($owner)->completed()->create(['name' => 'Original name', 'workout_program_id' => $program->id]);
    $other = WorkoutSession::factory()->for($owner)->completed()->create();
    $entry = WorkoutSessionExercise::factory()->for($record)->create(['exercise_id' => $prescription->exercise_id, 'workout_program_exercise_id' => $prescription->id]);
    $set = WorkoutSet::factory()->for($entry)->completed()->create();
    $active = WorkoutSession::factory()->for($owner)->create();
    $current = WorkoutSessionExercise::factory()->for($active)->create(['exercise_id' => $entry->exercise_id]);
    $logger = fn () => Livewire::actingAs($owner)->test('pages::fitness.workout-session', ['session' => $record->id]);
    $stale = $logger()->call('openCorrection');
    $history = Livewire::actingAs($owner)->test('pages::fitness.workout-history')->call('confirmDeletion', $record->id);
    $logger()->call('openCorrection')->set('details.name', 'New name')->call('saveWorkoutDetails')->assertHasNoErrors();
    $stale->set('details.name', 'Stale name')->call('saveWorkoutDetails')->assertHasErrors('workout');
    $history->call('deleteWorkout')->assertHasErrors('workout')->assertSee('Original name');
    expect(PreviousWorkoutSets::forSession($active)[$current->id]['1:working']->id)->toBe($set->id);

    $history->call('closeDeletion')->call('confirmDeletion', $record->id)->assertSee('New name')
        ->call('deleteWorkout')->assertHasNoErrors()->assertDontSee('New name');
    foreach ([$record, $entry, $set] as $deleted) {
        $this->assertModelMissing($deleted);
    }
    foreach ([$other, $program, $prescription, $prescription->exercise] as $untouched) {
        $this->assertModelExists($untouched);
    }
    expect(PreviousWorkoutSets::forSession($active))->toBe([]);
});

test('deleting the only cancelled workout on the last page returns to the last populated page', function () {
    $owner = User::factory()->onboarded()->create();
    WorkoutSession::factory()->for($owner)->count(15)->create(['status' => 'cancelled', 'cancelled_at' => now()]);
    $cancelled = WorkoutSession::factory()->for($owner)->create([
        'name' => 'Delete this cancellation', 'status' => 'cancelled', 'cancelled_at' => now(), 'workout_date' => '2026-01-01',
    ]);
    $entry = WorkoutSessionExercise::factory()->for($cancelled)->create();
    $set = WorkoutSet::factory()->for($entry)->completed()->create();
    Livewire::actingAs($owner)->test('pages::fitness.workout-history')
        ->set('filterInput.status', 'cancelled')->call('nextPage')->assertSee($cancelled->name)
        ->call('confirmDeletion', $cancelled->id)->assertSee('01/01/2026')
        ->call('deleteWorkout')->assertHasNoErrors()->assertSet('paginators.page', 1)
        ->assertSee('15 workouts')->assertDontSee($cancelled->name);
    $this->assertModelMissing($set);
});

test('history requires the mounted account and respects the completed, cancelled and active mutation boundaries', function () {
    $active = WorkoutSession::factory()->create();
    $owner = $active->user;
    $cancelled = WorkoutSession::factory()->for($owner)->create(['status' => 'cancelled', 'cancelled_at' => now()]);
    $completed = WorkoutSession::factory()->for($owner)->completed()->create();
    $foreign = WorkoutSession::factory()->completed()->create();
    $foreignExercise = Exercise::factory()->for($foreign->user)->create();
    $foreignSet = WorkoutSet::factory()->for(WorkoutSessionExercise::factory()->for($foreign))->completed()->create();
    $history = route('fitness.workouts.history');
    $this->get($history)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($history)->assertRedirect(route('onboarding.index'));
    $this->actingAs($owner)->get(route('fitness.workouts.exercises.history', $foreignExercise))->assertNotFound();

    $historyPage = fn () => Livewire::actingAs($owner)->test('pages::fitness.workout-history');
    $historyPage()->call('confirmDeletion', $foreign->id)->assertNotFound();
    $historyPage()->call('confirmDeletion', $active->id)->assertForbidden();
    $historyPage()->call('deleteWorkout')->assertNotFound();
    $pending = $historyPage()->call('confirmDeletion', $completed->id);
    Livewire::actingAs($owner)->test('pages::fitness.workout-session', ['session' => $cancelled->id])
        ->assertDontSee('Correct workout')->call('openCorrection')->assertForbidden();
    Livewire::actingAs($owner)->test('pages::fitness.workout-session', ['session' => $active->id])
        ->call('openCorrection')->assertForbidden();
    Livewire::actingAs($owner)->test('pages::fitness.workout-session', ['session' => $completed->id])
        ->call('openCorrection', 'set', $foreignSet->id)->assertNotFound();
    $action = app(ManageWorkoutSession::class);
    expect(fn () => $action->delete($owner, $active->id, 0))->toThrow(AuthorizationException::class);
    expect(fn () => $action->delete($owner, $foreign->id, 0))->toThrow(ModelNotFoundException::class);
    $this->actingAs($foreign->user);
    $pending->call('deleteWorkout')->assertForbidden();
    $this->assertModelExists($completed);

    Livewire::actingAs($owner)->test('pages::settings.modules')->call('saveVisibility', 'workouts', false)->assertReturned(true);
    $this->actingAs($owner)->get($history)->assertOk()->assertSee('Workout history');
});
