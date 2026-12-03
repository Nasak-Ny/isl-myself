<?php

use App\Actions\ManageWorkoutProgram;
use App\Models\Exercise;
use App\Models\UserPreference;
use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutProgramExercise;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function plannedWorkoutDraft(array $values = []): array
{
    return array_replace([
        'planned_sets' => 3, 'planned_reps_min' => 8, 'planned_reps_max' => 10,
        'planned_duration_seconds' => null, 'planned_load' => null, 'rest_seconds' => 0,
        'notes' => 'Set the bench first.', 'confirm_review' => false,
    ], $values);
}

test('owners can add edit move and remove workout days with optional and repeated weekdays', function () {
    $program = WorkoutProgram::factory()->create();
    $page = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('editDay')->set('dayDraft.name', 'Push')->set('dayDraft.weekday', '1');
    $this->assertDatabaseEmpty('workout_program_days');
    $page->call('saveDay')->assertHasNoErrors()->assertSee(['Push', 'Monday', '0 planned sets']);
    $first = $program->days()->sole();
    $page->call('editDay')->set('dayDraft', ['name' => 'Push', 'weekday' => '1', 'notes' => 'Optional volume'])
        ->call('saveDay')->assertHasNoErrors();
    $next = $program->days()->whereKeyNot($first->id)->sole();
    expect($program->days()->pluck('weekday')->all())->toBe([1, 1]);
    $page->call('editDay', $next->id)->set('dayDraft.name', 'Upper')->set('dayDraft.weekday', '')
        ->call('saveDay')->assertHasNoErrors()->call('moveDay', $next->id, 'up')->assertHasNoErrors();
    expect($program->days()->pluck('id')->all())->toBe([$next->id, $first->id]);
    expect($next->refresh()->weekday)->toBeNull();
    expect($next->notes)->toBe('Optional volume');

    $entry = WorkoutProgramExercise::factory()->for($next)->create();
    $page->call('removeDay', $next->id)->assertHasNoErrors()->assertDontSee('Optional volume');
    expect($first->refresh()->position)->toBe(1);
    $this->assertModelMissing($next);
    $this->assertModelMissing($entry);
});

test('workout days enforce their technical limit and validate input before creating a row', function () {
    $program = WorkoutProgram::factory()->create();
    $action = app(ManageWorkoutProgram::class);
    expect(fn () => $action->saveDay($program->user, $program->id, 0, null, ['name' => 'Day', 'weekday' => '8']))
        ->toThrow(ValidationException::class);
    expect(fn () => $action->saveDay($program->user, $program->id, 0, null, ['name' => 'Day', 'notes' => str_repeat('a', 2001)]))
        ->toThrow(ValidationException::class);
    expect($program->days()->count())->toBe(0);
    foreach (range(1, WorkoutProgram::MAX_DAYS) as $position) {
        WorkoutProgramDay::factory()->for($program)->create(['position' => $position]);
    }
    expect(fn () => $action->saveDay($program->user, $program->id, 0, null, ['name' => 'Overflow day']))
        ->toThrow(ValidationException::class, 'A program can contain up to 14 workout days.');
    expect($program->refresh()->revision)->toBe(0);
});

test('owners save distinct exercises with independent prescriptions then reorder and remove entries', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $exercise = Exercise::factory()->shared()->create([
        'name' => 'Incline press', 'equipment_type' => 'plate_loaded_machine', 'load_convention' => 'per_side',
    ]);
    $variation = Exercise::factory()->shared()->create(['name' => $exercise->name, 'equipment_type' => 'dumbbell', 'load_convention' => 'per_dumbbell']);
    $page = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('addExercise', $day->id)->call('chooseExercise', $exercise->id)->assertSee('Record the load on one side.')
        ->set('prescription', plannedWorkoutDraft(['planned_load' => '15']));
    $this->assertDatabaseEmpty('workout_program_exercises');
    $page->call('savePrescription')->assertHasNoErrors()->assertSee(['15 kg', 'Per side', '3 planned sets']);
    $first = $day->exercises()->sole();
    $page->call('addExercise', $day->id)->call('chooseExercise', $variation->id)
        ->set('prescription', plannedWorkoutDraft(['planned_load' => '0', 'planned_sets' => 2]))
        ->call('savePrescription')->assertHasNoErrors()->assertSee('0 kg');
    $next = $day->exercises()->whereKeyNot($first->id)->sole();
    expect($first->planned_load_kg)->toBe('15.00');
    expect($next->planned_load_kg)->toBe('0.00');
    expect($first->exercise_id)->not->toBe($next->exercise_id);

    $page->call('moveExercise', $day->id, $next->id, 'up')->assertHasNoErrors();
    expect($day->exercises()->pluck('id')->all())->toBe([$next->id, $first->id]);
    $page->call('editExercise', $day->id, $next->id)->set('prescription.planned_load', '')
        ->call('savePrescription')->assertHasNoErrors();
    expect($next->refresh()->planned_load_kg)->toBeNull();
    $page->call('removeExercise', $day->id, $next->id)->assertHasNoErrors();
    expect($first->refresh()->position)->toBe(1);
    $this->assertModelMissing($next);
    $this->assertModelExists($exercise);
});

test('the picker and locked program writes prevent duplicate additions and replacements within a day', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $otherDay = WorkoutProgramDay::factory()->for($program)->create(['position' => 2]);
    $exercise = Exercise::factory()->shared()->create();
    $first = WorkoutProgramExercise::factory()->for($day)->for($exercise)->create($exercise->recordingConfiguration());
    $second = WorkoutProgramExercise::factory()->for($day)->create(['position' => 2]);
    $action = app(ManageWorkoutProgram::class);
    foreach ([null, $second->id] as $entryId) {
        expect(fn () => $action->saveExercise(
            $program->user, $program->id, 0, $day->id, $entryId, $exercise->id,
            $exercise->recordingConfiguration(), 'metric', plannedWorkoutDraft(),
        ))->toThrow(ValidationException::class, 'already on this day');
    }
    $page = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('addExercise', $day->id)->assertSee('Already added')->assertDontSeeHtml('wire:click="chooseExercise('.$exercise->id.')"')
        ->call('showCatalogDetails', $exercise->id)->assertSee('Already added')
        ->call('chooseExercise', $exercise->id)->assertHasErrors('program')
        ->call('closeEditor')->call('replaceExercise', $day->id, $second->id)
        ->call('chooseExercise', $exercise->id)->assertHasErrors('program');
    expect($program->fresh()->revision)->toBe(0);
    expect($day->exercises()->pluck('exercise_id')->all())->toBe([$first->exercise_id, $second->exercise_id]);
    $page->call('closeEditor')->call('addExercise', $otherDay->id)
        ->call('chooseExercise', $exercise->id)->set('prescription', plannedWorkoutDraft())
        ->call('savePrescription')->assertHasNoErrors();
    expect($otherDay->exercises()->sole()->exercise_id)->toBe($exercise->id);
});

test('reps-only and timed entries save only their applicable prescription fields', function (string $mode, ?string $convention, array $draft) {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $exercise = Exercise::factory()->shared()->create(['tracking_mode' => $mode, 'load_convention' => $convention, 'equipment_type' => 'bodyweight']);
    $page = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('addExercise', $day->id)->call('chooseExercise', $exercise->id)
        ->assertDontSeeHtml('wire:model="prescription.planned_load"');
    $page->set('prescription', plannedWorkoutDraft($draft))->call('savePrescription')->assertHasNoErrors();

    $entry = $day->exercises()->sole();
    expect($entry->load_convention)->toBe($convention);
    expect($entry->planned_load_kg)->toBeNull();
    expect($entry->planned_reps_min)->toBe($draft['planned_reps_min'] ?? null);
    expect($entry->planned_reps_max)->toBe($draft['planned_reps_max'] ?? null);
    expect($entry->planned_duration_seconds)->toBe($draft['planned_duration_seconds'] ?? null);
})->with([
    ['reps', 'bodyweight', ['planned_reps_min' => 10, 'planned_reps_max' => 10]],
    ['duration', null, ['planned_reps_min' => null, 'planned_reps_max' => null, 'planned_duration_seconds' => 3600]],
]);

test('numeric conventions retain the specified load and its meaning without equipment arithmetic', function (string $convention) {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $exercise = Exercise::factory()->shared()->create(['load_convention' => $convention]);

    app(ManageWorkoutProgram::class)->saveExercise(
        $program->user, $program->id, 0, $day->id, null, $exercise->id,
        $exercise->recordingConfiguration(), 'metric', plannedWorkoutDraft(['planned_load' => '12.75']),
    );

    $entry = $day->exercises()->sole();
    expect($entry->load_convention)->toBe($convention);
    expect($entry->planned_load_kg)->toBe('12.75');
})->with(['total_weight', 'per_side', 'per_dumbbell', 'machine_indicated', 'added_weight', 'assisted_weight']);

test('prescriptions enforce field compatibility technical bounds and reject injected metadata', function (string $mode, array $invalid, string $field) {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $exercise = Exercise::factory()->shared()->create([
        'tracking_mode' => $mode, 'load_convention' => $mode === 'weight_reps' ? 'per_dumbbell' : null,
    ]);
    $base = $mode === 'duration' ? ['planned_reps_min' => null, 'planned_reps_max' => null, 'planned_duration_seconds' => 30] : [];
    Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('addExercise', $day->id)->call('chooseExercise', $exercise->id)
        ->set('prescription', plannedWorkoutDraft(array_replace($base, $invalid)))
        ->call('savePrescription')->assertHasErrors($field);

    $this->assertDatabaseEmpty('workout_program_exercises');
    expect($program->refresh()->revision)->toBe(0);
})->with([
    ['weight_reps', ['planned_sets' => null], 'prescription.planned_sets'],
    ['weight_reps', ['planned_sets' => 21], 'prescription.planned_sets'],
    ['weight_reps', ['planned_reps_min' => 0], 'prescription.planned_reps_min'],
    ['weight_reps', ['planned_reps_max' => 1001], 'prescription.planned_reps_max'],
    ['weight_reps', ['planned_reps_max' => 7], 'prescription.planned_reps_max'],
    ['weight_reps', ['planned_duration_seconds' => 10], 'prescription.planned_duration_seconds'],
    ['weight_reps', ['planned_load' => '1000.01'], 'prescription.planned_load'],
    ['weight_reps', ['planned_load' => '10.001'], 'prescription.planned_load'],
    ['weight_reps', ['rest_seconds' => -1], 'prescription.rest_seconds'],
    ['weight_reps', ['rest_seconds' => 3601], 'prescription.rest_seconds'],
    ['weight_reps', ['notes' => str_repeat('a', 2001)], 'prescription.notes'],
    ['weight_reps', ['equipment_type' => 'barbell'], 'prescription'],
    ['weight_reps', ['exercise_id' => 2], 'prescription'],
    ['reps', ['planned_load' => '0'], 'prescription.planned_load'],
    ['duration', ['planned_duration_seconds' => 3601], 'prescription.planned_duration_seconds'],
    ['duration', ['planned_reps_min' => 1], 'prescription.planned_reps_min'],
    ['duration', ['planned_load' => '10'], 'prescription.planned_load'],
]);

test('entry limits preserve the complete existing day', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $exercise = Exercise::factory()->shared()->create();
    foreach (range(1, WorkoutProgramDay::MAX_EXERCISES) as $position) {
        WorkoutProgramExercise::factory()->for($day)->for($exercise)->create(['position' => $position]);
    }
    $extra = Exercise::factory()->shared()->create();
    expect(fn () => app(ManageWorkoutProgram::class)->saveExercise(
        $program->user, $program->id, 0, $day->id, null, $extra->id,
        $extra->recordingConfiguration(), 'metric', plannedWorkoutDraft(),
    ))->toThrow(ValidationException::class, 'A workout day can contain up to 30 exercises.');
    expect($program->refresh()->revision)->toBe(0);
    expect($day->exercises()->count())->toBe(30);
});

test('imperial load conversion uses exact bounds, preserves prefilled values and rejects stale units', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $preference = UserPreference::factory()->for($program->user)->create(['measurement_system' => 'imperial']);
    $exercise = Exercise::factory()->shared()->create(['load_convention' => 'per_dumbbell']);
    $page = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('addExercise', $day->id)->call('chooseExercise', $exercise->id)->assertSee('Planned load (lb)')
        ->set('prescription', plannedWorkoutDraft(['planned_load' => '2204.623']))
        ->call('savePrescription')->assertHasErrors('prescription.planned_load');
    $page->set('prescription.planned_load', '100.1234')->call('savePrescription')->assertHasErrors('prescription.planned_load')
        ->set('prescription.planned_load', '100.123')->call('savePrescription')->assertHasNoErrors();
    $entry = $day->exercises()->sole();
    expect($entry->planned_load_kg)->toBe('45.42');
    expect($entry->load_convention)->toBe('per_dumbbell');
    $page->call('editExercise', $day->id, $entry->id)->assertSet('prescription.planned_load', '100.134')
        ->set('prescription.notes', 'Keep the saved load')->call('savePrescription')->assertHasNoErrors();
    expect($entry->refresh()->planned_load_kg)->toBe('45.42');
    $page->call('editExercise', $day->id, $entry->id);
    $preference->update(['measurement_system' => 'metric']);
    $page->set('prescription.planned_load', '200')->call('savePrescription')->assertHasErrors('prescription.planned_load')
        ->assertSee('Your measurement units changed. Reopen the prescription before saving the load.');
    expect($entry->refresh()->planned_load_kg)->toBe('45.42');
    $page->call('closeEditor')->call('editExercise', $day->id, $entry->id)
        ->assertSee('Planned load (kg)')->assertSet('prescription.planned_load', '45.42');
});

test('catalog changes preserve saved recording semantics until an explicit confirmed review', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $exercise = Exercise::factory()->for($program->user)->create([
        'name' => 'Machine press', 'equipment_type' => 'plate_loaded_machine', 'load_convention' => 'per_side',
    ]);
    $entry = WorkoutProgramExercise::factory()->for($day)->for($exercise)->create([
        'equipment_type' => 'plate_loaded_machine', 'load_convention' => 'per_side', 'planned_load_kg' => '15',
    ]);
    $exercise->update(['load_convention' => 'total_weight']);
    $page = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->assertSee('Recording configuration needs review')->assertSee('Per side')
        ->call('editExercise', $day->id, $entry->id)->assertSet('prescription.planned_load', '15')
        ->set('prescription.notes', 'Preserve saved settings')->call('savePrescription')->assertHasNoErrors();
    expect($entry->refresh()->load_convention)->toBe('per_side');
    expect($entry->planned_load_kg)->toBe('15.00');

    $page->call('refreshExercise', $day->id, $entry->id)->assertSet('prescription.planned_load', null)
        ->assertSee('Record the total external load')->set('prescription.planned_load', '30')
        ->call('savePrescription')->assertHasErrors('prescription.confirm_review');
    expect($entry->refresh()->planned_load_kg)->toBe('15.00');
    $page->set('prescription.confirm_review', true)->call('savePrescription')->assertHasNoErrors()
        ->assertDontSee('Recording configuration needs review');
    expect($entry->refresh()->load_convention)->toBe('total_weight');
    expect($entry->planned_load_kg)->toBe('30.00');
    expect($entry->exercise_id)->toBe($exercise->id);

    $exercise->forceFill(['archived_at' => now()])->save();
    $replacement = Exercise::factory()->shared()->create(['name' => 'Bodyweight plank', 'tracking_mode' => 'duration', 'load_convention' => null]);
    $page->call('$refresh')->assertSee('Unavailable for new selection')
        ->call('replaceExercise', $day->id, $entry->id)->call('chooseExercise', $replacement->id)
        ->assertSee('Change exercise?')->call('confirmExerciseChange')
        ->assertSet('prescription.planned_reps_min', null)->assertSet('prescription.planned_load', null)
        ->set('prescription.planned_duration_seconds', 45)->set('prescription.confirm_review', true)->call('savePrescription')
        ->assertHasNoErrors()->assertSee('45 s per set');
    expect($entry->refresh()->exercise_id)->toBe($replacement->id);
    expect($entry->planned_load_kg)->toBeNull();
    expect($entry->planned_reps_min)->toBeNull();
});

test('a catalog change or retirement between selection and save prevents attachment', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $exercise = Exercise::factory()->shared()->create();
    $page = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('addExercise', $day->id)->call('chooseExercise', $exercise->id)->set('prescription', plannedWorkoutDraft());
    $exercise->update(['equipment_type' => 'barbell']);
    $page->call('savePrescription')->assertHasErrors('program')->assertSee('This exercise changed in the catalog.')
        ->call('chooseExercise', $exercise->id);
    $exercise->forceFill(['archived_at' => now()])->save();
    $page->call('savePrescription')->assertNotFound();
    $this->assertDatabaseEmpty('workout_program_exercises');
});

test('the picker uses reactive authorized filters and preserves unsaved prescriptions without writes', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $owner = $program->user;
    $shared = Exercise::factory()->shared()->create([
        'name' => 'Incline 100%', 'name_km' => 'ចុចទ្រូងផ្អៀងសាកល្បង', 'demonstration_file' => 'program-media-missing.webp',
        'demonstration_reviewed_at' => now(),
    ]);
    Exercise::factory()->shared()->count(16)->create(['name' => 'Incline 1000']);
    Exercise::factory()->for($owner)->create(['name' => 'My incline', 'equipment_type' => 'cable']);
    Exercise::factory()->create(['name' => 'Foreign incline', 'name_km' => 'ចុចទ្រូងផ្អៀងសាកល្បង']);
    Exercise::factory()->shared()->archived()->create(['name' => 'Retired incline']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('addExercise', $day->id)->assertSee('18 exercises')->assertDontSee(['Foreign incline', 'Retired incline'])
        ->assertSet('editorBaseline.exerciseId', null)
        ->assertSeeHtml('data-pagination="pickerPage"')->assertSeeText('Showing 1–15 of 18')
        ->call('nextPage', 'pickerPage')->assertSet('paginators.pickerPage', 2)->assertSeeText('Showing 16–18 of 18')
        ->set('filterInput.search', '100%')->assertSet('paginators.pickerPage', 1)->assertSee('1 exercise')->assertSee('Incline 100%')
        ->set('filterInput.search', 'ចុចទ្រូងផ្អៀង')->assertSee('1 exercise')->assertDontSee('Foreign incline')
        ->call('showCatalogDetails', $shared->id)->assertSee('The demonstration is temporarily unavailable.')
        ->call('closeDetails')->call('chooseExercise', $shared->id)
        ->assertSet('pickedId', $shared->id)->assertSet('editorBaseline.exerciseId', null)
        ->set('prescription', plannedWorkoutDraft(['planned_load' => '12.5']))->call('openPicker')
        ->set('filterInput', ['search' => 'incline', 'source' => 'personal', 'equipment' => 'cable', 'muscle' => 'chest', 'role' => 'primary'])
        ->assertSee('My incline')->assertDontSee('Foreign incline')
        ->set('filterInput.role', 'secondary')->assertSee('No exercises found')
        ->set('filterInput.source', 'archived')->assertHasErrors('filterInput.source')->assertSee('Showing results for the last valid filters.')
        ->call('resetFilters')->assertHasNoErrors()->assertSee('18 exercises')
        ->assertSet('prescription.planned_load', '12.5')->assertSet('pickedId', $shared->id)->call('closePicker');
    $this->assertDatabaseEmpty('workout_program_exercises');
    expect($program->refresh()->revision)->toBe(0);
    $page->call('savePrescription')->assertHasNoErrors()->assertSet('editorBaseline', null);
    expect($day->exercises()->sole()->planned_load_kg)->toBe('12.50');
});

test('the add exercise dialog identifies its day and stays open on validation before resetting on cancel', function () {
    $day = WorkoutProgramDay::factory()->create(['name' => 'Push day']);
    $program = $day->workoutProgram;
    $otherDay = WorkoutProgramDay::factory()->for($program)->create(['name' => 'Pull day', 'position' => 2]);
    $exercise = Exercise::factory()->shared()->create(['name' => 'Machine press']);
    $page = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('addExercise', $day->id)->assertDispatched('modal-show', name: 'program-exercise-editor')
        ->assertSee('Workout day · Push day')->set('filterInput.search', 'Machine')
        ->call('chooseExercise', $exercise->id)->assertSee('Configure prescription')
        ->assertDontSeeHtml('wire:model.live.debounce.400ms="filterInput.search"')
        ->set('prescription', plannedWorkoutDraft(['planned_reps_max' => 7]))->call('savePrescription')
        ->assertHasErrors('prescription.planned_reps_max')->assertSet('editor', 'exercise')->assertNotDispatched('modal-close')
        ->assertSet('prescription.planned_reps_max', 7)->assertSet('editorBaseline.values.planned_reps_max', null);

    $page->call('closeEditor')->assertDispatched('modal-close', name: 'program-exercise-editor')->assertSet('editor', null);
    $this->assertDatabaseEmpty('workout_program_exercises');
    $page->call('addExercise', $otherDay->id)->assertHasNoErrors()->assertSee('Workout day · Pull day')
        ->assertSet('filterInput.search', '')->assertSet('prescription.planned_reps_min', null)
        ->call('chooseExercise', $exercise->id)->set('prescription', plannedWorkoutDraft())
        ->call('savePrescription')->assertHasNoErrors()->assertDispatched('modal-close', name: 'program-exercise-editor');

    expect($day->exercises()->count())->toBe(0);
    expect($otherDay->exercises()->sole()->exercise_id)->toBe($exercise->id);
});

test('picker details and back navigation keep the draft and incompatible changes require confirmation', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $weighted = Exercise::factory()->shared()->create(['name' => 'Machine press']);
    $timed = Exercise::factory()->shared()->create(['name' => 'Timed plank', 'tracking_mode' => 'duration', 'load_convention' => null]);
    $page = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('addExercise', $day->id)->call('chooseExercise', $weighted->id)
        ->set('prescription', plannedWorkoutDraft(['planned_load' => '15', 'notes' => 'Keep these notes']))
        ->call('openPicker')->set('filterInput.search', 'plank')->call('showCatalogDetails', $timed->id)
        ->assertNotDispatched('modal-show')->assertSee('Exercise details')
        ->assertDontSeeHtml('wire:model.live.debounce.400ms="filterInput.search"')
        ->call('closeDetails')->assertSet('filterInput.search', 'plank')
        ->call('chooseExercise', $timed->id)->assertSee('Change exercise?')->assertSet('pickedId', $weighted->id)
        ->assertSet('prescription.planned_load', '15')->call('cancelExerciseChange')
        ->assertSet('pickerOpen', false)->assertSet('prescription.planned_reps_min', 8)
        ->call('openPicker')->assertSet('filterInput.search', 'plank')->call('chooseExercise', $timed->id)
        ->call('confirmExerciseChange')->assertSet('pickedId', $timed->id)->assertSet('prescription.planned_load', null)
        ->assertSet('prescription.planned_reps_min', null)->assertSet('prescription.planned_sets', 3)
        ->assertSet('prescription.notes', 'Keep these notes');
    $this->assertDatabaseEmpty('workout_program_exercises');
    $page->set('prescription.planned_duration_seconds', 30)->call('savePrescription')
        ->assertHasNoErrors()->assertDispatched('modal-close', name: 'program-exercise-editor');
    expect($day->exercises()->sole()->planned_duration_seconds)->toBe(30);
});

test('day editor closes only on explicit completion and discards edits when canceled', function () {
    $day = WorkoutProgramDay::factory()->create(['name' => 'Original day']);
    $program = $day->workoutProgram;
    $page = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('editDay', $day->id)->assertDispatched('modal-show', name: 'workout-day-editor')
        ->set('dayDraft.name', '')->call('saveDay')->assertHasErrors('dayDraft.name')->assertSet('editor', 'day')
        ->call('closeEditor')->assertDispatched('modal-close', name: 'workout-day-editor');
    expect($day->refresh()->name)->toBe('Original day');
    $page->call('editDay', $day->id)->assertHasNoErrors()->assertSet('dayDraft.name', 'Original day')
        ->set('dayDraft.name', 'Updated day')->call('saveDay')->assertDispatched('modal-close', name: 'workout-day-editor');
    expect($day->refresh()->name)->toBe('Updated day');
});

test('nested records and exercises are scoped to the current program and account', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $elsewhere = WorkoutProgramDay::factory()->create();
    $wrongDay = WorkoutProgramDay::factory()->for($program)->create(['position' => 2]);
    $foreignEntry = WorkoutProgramExercise::factory()->for($wrongDay)->create();
    $private = Exercise::factory()->create(['name' => 'Foreign private label']);
    $retired = Exercise::factory()->shared()->archived()->create();
    $own = Exercise::factory()->for($program->user)->create();
    $corrupt = WorkoutProgramExercise::factory()->for($day)->for($private)->create();
    $test = fn () => Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id]);
    $test()->assertSee('Unavailable exercise')->assertDontSee('Foreign private label')
        ->call('showEntryDetails', $day->id, $corrupt->id)->assertNotFound();
    $test()->call('editDay', $elsewhere->id)->assertNotFound();
    $test()->call('editExercise', $day->id, $foreignEntry->id)->assertNotFound();
    $test()->call('removeDay', $elsewhere->id)->assertNotFound();
    $test()->call('removeExercise', $day->id, $foreignEntry->id)->assertNotFound();
    foreach ([$private, $retired] as $exercise) {
        $test()->call('addExercise', $day->id)->call('chooseExercise', $exercise->id)->assertNotFound();
    }
    $test()->call('addExercise', $day->id)->call('chooseExercise', $own->id)->assertSet('pickedId', $own->id);
    $this->assertModelExists($corrupt);
    $this->assertDatabaseCount('workout_program_exercises', 2);
});

test('stale and repeated mutations cannot reorder twice or overwrite intervening edits', function () {
    $program = WorkoutProgram::factory()->create();
    $first = WorkoutProgramDay::factory()->for($program)->create();
    $second = WorkoutProgramDay::factory()->for($program)->create(['position' => 2]);
    $editor = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('editDay', $first->id)->set('dayDraft.name', 'Stale day');
    $action = app(ManageWorkoutProgram::class);
    $action->moveDay($program->user, $program->id, 0, $second->id, 'up');
    expect(fn () => $action->moveDay($program->user, $program->id, 0, $first->id, 'up'))->toThrow(ValidationException::class);
    $editor->call('saveDay')->assertHasErrors('program')->assertSee('Reload program');
    expect($first->refresh()->name)->not->toBe('Stale day');
    expect($program->days()->pluck('id')->all())->toBe([$second->id, $first->id]);
    $editor->call('reloadProgram')->call('editDay', $first->id)->set('dayDraft.name', 'Current day')
        ->call('saveDay')->assertHasNoErrors();
    expect($first->refresh()->name)->toBe('Current day');
});

test('direct day reorders preserve weekdays and exercise associations and only meaningful moves advance the revision', function () {
    $program = WorkoutProgram::factory()->create();
    $days = collect(range(1, 5))->map(fn (int $position) => WorkoutProgramDay::factory()->for($program)->create([
        'position' => $position, 'weekday' => 6 - $position,
    ]));
    $first = $days->first();
    $last = $days->last();
    $entry = WorkoutProgramExercise::factory()->for($last)->create();
    $originalDays = $days->mapWithKeys(fn (WorkoutProgramDay $day) => [$day->id => Arr::except($day->fresh()->getRawOriginal(), ['position'])])->all();
    $originalEntry = $entry->fresh()->getRawOriginal();
    $page = Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->assertSeeHtml('wire:sort.ghost="sortDay"')->assertSeeHtml('data-workout-day-grip')
        ->call('sortDay', (string) $last->id, 0)->assertHasNoErrors()->assertSet('revision', 1);
    expect($program->days()->pluck('id')->all())->toBe([$last->id, ...$days->take(4)->pluck('id')]);

    $page->call('sortDay', $first->id, 4)->assertHasNoErrors()->assertSet('revision', 2)
        ->call('sortDay', $first->id, 4)->assertHasNoErrors()->assertSet('revision', 2)
        ->call('moveDay', $first->id, 'down')->assertHasNoErrors()->assertSet('revision', 2);

    expect($program->days()->pluck('id')->all())->toBe([$last->id, ...$days->slice(1, 3)->pluck('id'), $first->id])
        ->and($program->days()->pluck('position')->all())->toBe([1, 2, 3, 4, 5])
        ->and($days->mapWithKeys(fn (WorkoutProgramDay $day) => [$day->id => Arr::except($day->fresh()->getRawOriginal(), ['position'])])->all())->toBe($originalDays)
        ->and($entry->fresh()->getRawOriginal())->toBe($originalEntry)
        ->and($program->refresh()->revision)->toBe(2);
});

test('direct prescription reorders use entry IDs and keep repeated exercises and each prescription intact', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $catalog = Exercise::factory()->shared()->create();
    $entries = collect(range(1, 4))->map(fn (int $position) => WorkoutProgramExercise::factory()->for($day)->for($catalog)->create([
        'position' => $position, 'planned_load_kg' => 10 * $position, 'notes' => "Prescription {$position}",
    ]));
    $original = $entries->mapWithKeys(fn (WorkoutProgramExercise $entry) => [$entry->id => Arr::except($entry->fresh()->getRawOriginal(), ['position'])])->all();
    [$first, $second, $third, $last] = $entries;

    Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->assertSeeHtml('wire:sort:group-id="'.$day->id.'"')->assertSeeHtml('data-workout-exercise-grip')
        ->call('sortExercise', (string) $first->id, 3, (string) $day->id)->assertHasNoErrors()->assertSet('revision', 1)
        ->call('sortExercise', $first->id, 3, $day->id)->assertHasNoErrors()->assertSet('revision', 1)
        ->call('sortExercise', $last->id, 0, $day->id)->assertHasNoErrors()->assertSet('revision', 2)
        ->call('moveExercise', $day->id, $first->id, 'up')->assertHasNoErrors()->assertSet('revision', 3);

    expect($day->exercises()->pluck('id')->all())->toBe([$last->id, $second->id, $first->id, $third->id])
        ->and($day->exercises()->pluck('position')->all())->toBe([1, 2, 3, 4])
        ->and($entries->mapWithKeys(fn (WorkoutProgramExercise $entry) => [$entry->id => Arr::except($entry->fresh()->getRawOriginal(), ['position'])])->all())->toBe($original);
});

test('sort callbacks reject invalid indices without changing positions or revision', function (mixed $index) {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $entry = WorkoutProgramExercise::factory()->for($day)->create();

    Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id])
        ->call('sortDay', $day->id, $index)->assertHasErrors('program')
        ->call('sortExercise', $entry->id, $index, $day->id)->assertHasErrors('program');

    expect($day->refresh()->position)->toBe(1)
        ->and($entry->refresh()->position)->toBe(1)
        ->and($program->refresh()->revision)->toBe(0);
})->with([-1, 1, 0.5, 'first']);

test('sort callbacks reject foreign day IDs, cross-day exercise IDs, malformed IDs, and archived programs', function () {
    $day = WorkoutProgramDay::factory()->create();
    $program = $day->workoutProgram;
    $otherDay = WorkoutProgramDay::factory()->for($program)->create(['position' => 2]);
    $foreignDay = WorkoutProgramDay::factory()->create();
    $entry = WorkoutProgramExercise::factory()->for($day)->create();
    $test = fn () => Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id]);
    $test()->call('sortDay', $foreignDay->id, 0)->assertNotFound();
    $test()->call('sortDay', [], 0)->assertNotFound();
    $test()->call('sortExercise', $entry->id, 0, $otherDay->id)->assertNotFound();
    $test()->call('sortExercise', $entry->id, 0, $foreignDay->id)->assertNotFound();
    $program->forceFill(['archived_at' => now()])->save();
    $test()->assertDontSeeHtml('data-workout-day-grip')->call('sortDay', $day->id, 1)->assertForbidden();
    $test()->call('sortExercise', $entry->id, 0, $day->id)->assertForbidden();

    expect($program->refresh()->revision)->toBe(0)
        ->and($day->refresh()->position)->toBe(1)
        ->and($entry->refresh()->position)->toBe(1);
});

test('competing sort callbacks display the saved order and require reloading the stale revision', function () {
    $program = WorkoutProgram::factory()->create();
    $first = WorkoutProgramDay::factory()->for($program)->create(['name' => 'Push A']);
    $second = WorkoutProgramDay::factory()->for($program)->create(['name' => 'Pull B', 'position' => 2]);
    $test = fn () => Livewire::actingAs($program->user)->test('pages::fitness.program-builder', ['program' => $program->id]);
    $winner = $test();
    $stale = $test();
    $winner->call('sortDay', $first->id, 1)->assertHasNoErrors()->assertSet('revision', 1);
    $stale->call('sortDay', $second->id, 1)->assertHasErrors('program')->assertSee('Reload program')
        ->assertSeeInOrder(['Pull B', 'Push A'])->assertDontSeeHtml('wire:sort:handle')->assertSet('revision', 0);
    expect($program->days()->pluck('id')->all())->toBe([$second->id, $first->id])
        ->and($program->refresh()->revision)->toBe(1);
    $stale->call('reloadProgram')->assertSet('revision', 1)->assertSeeHtml('data-workout-day-grip');
});

test('failed position updates roll back all shifted siblings and the revision', function () {
    $program = WorkoutProgram::factory()->create();
    $first = WorkoutProgramDay::factory()->for($program)->create();
    $second = WorkoutProgramDay::factory()->for($program)->create(['position' => 2]);
    $third = WorkoutProgramDay::factory()->for($program)->create(['position' => 3]);
    DB::unprepared("CREATE TRIGGER fail_program_order BEFORE UPDATE OF position ON workout_program_days WHEN OLD.position = 0 BEGIN SELECT RAISE(ABORT, 'Fail final swap'); END");

    expect(fn () => app(ManageWorkoutProgram::class)->moveDay($program->user, $program->id, 0, $first->id, 2))
        ->toThrow(QueryException::class, 'Fail final swap');
    expect($program->days()->pluck('id')->all())->toBe([$first->id, $second->id, $third->id]);
    expect($program->days()->pluck('position')->all())->toBe([1, 2, 3]);
    expect($program->refresh()->revision)->toBe(0);
});
