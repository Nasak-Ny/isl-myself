<?php

use App\Actions\ManageWorkoutProgram;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutProgramExercise;
use App\Support\FeatureRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Livewire\Livewire;

test('an owner can create multiple independent empty programs and explicitly edit their details', function () {
    $owner = User::factory()->onboarded()->create();
    $list = Livewire::actingAs($owner)->test('pages::fitness.programs')->assertSee('No programs found')
        ->call('newProgram')->set('programDraft.name', 'Push Pull Legs');

    $this->assertDatabaseEmpty('workout_programs');
    $list->call('createProgram')->assertHasNoErrors()->assertSet('editorBaseline', null);
    $first = $owner->workoutPrograms()->sole();
    $list->assertRedirect(route('fitness.programs.show', $first));
    expect($first->days()->count())->toBe(0);
    $token = (string) Str::uuid();
    $action = app(ManageWorkoutProgram::class);
    $second = $action->create($owner, ['name' => 'Upper Lower'], $token);
    expect($action->create($owner, ['name' => 'Retry'], $token)->id)->toBe($second->id);
    $this->assertDatabaseCount('workout_programs', 2);

    $builder = Livewire::test('pages::fitness.program-builder', ['program' => $first->id])
        ->assertSee('No workout days yet')->call('editProgram')
        ->assertDispatched('modal-show', name: 'edit-workout-program')
        ->assertSet('editorBaseline.values.name', 'Push Pull Legs')
        ->set('programDraft.name', 'Full body')->set('programDraft.description', 'Flexible days');
    expect($first->refresh()->name)->toBe('Push Pull Legs');
    $builder->call('saveProgram')->assertHasNoErrors()->assertDispatched('modal-close', name: 'edit-workout-program')
        ->assertSet('editorBaseline', null)->assertSee('Full body')->assertSee('Flexible days');
    expect($second->refresh()->name)->toBe('Upper Lower');
});

test('canceling program creation clears both the draft and validation before reopening', function () {
    Livewire::actingAs(User::factory()->onboarded()->create())->test('pages::fitness.programs')
        ->call('newProgram')->assertDispatched('modal-show', name: 'new-program')
        ->assertSet('editorBaseline.values', ['name' => '', 'description' => null])
        ->set('programDraft.description', 'Unsaved idea')->call('createProgram')->assertHasErrors('programDraft.name')
        ->assertNotDispatched('modal-close')->assertSet('programDraft.description', 'Unsaved idea')
        ->assertSet('editorBaseline.values.description', null)
        ->call('closeCreation')->assertDispatched('modal-close', name: 'new-program')->assertSet('creationToken', null)
        ->assertSet('editorBaseline', null)
        ->call('newProgram')->assertHasNoErrors()->assertSet('programDraft.description', null);
    $this->assertDatabaseEmpty('workout_programs');
});

test('program details validate names, descriptions and protected attributes on the server', function (array $attributes, string $error) {
    Livewire::actingAs(User::factory()->onboarded()->create())->test('pages::fitness.programs')
        ->call('newProgram')->set('programDraft', array_replace(['name' => 'Push', 'description' => null], $attributes))
        ->call('createProgram')->assertHasErrors($error);
    $this->assertDatabaseEmpty('workout_programs');
})->with([
    [['name' => '  '], 'programDraft.name'],
    [['name' => str_repeat('a', 121)], 'programDraft.name'],
    [['description' => str_repeat('a', 2001)], 'programDraft.description'],
    [['user_id' => 5], 'programDraft'],
    [['revision' => 9], 'programDraft'],
]);

test('program list filters reactively while keeping results private and pagination stable', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    WorkoutProgram::factory()->for($owner)->count(16)->create(['name' => 'Routine']);
    WorkoutProgram::factory()->for($owner)->create(['name' => 'សាកល្បង 100%']);
    WorkoutProgram::factory()->for($owner)->archived()->create(['name' => 'Routine archive']);
    WorkoutProgram::factory()->for($other)->create(['name' => 'Routine private 100%']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.programs')
        ->assertSee('17 programs')->assertDontSee('Routine private 100%')
        ->set('filterInput.search', 'Routine')->assertSee('16 programs')
        ->assertSeeHtml('data-pagination="page"')->assertSeeText('Showing 1–15 of 16')->call('nextPage', 'page')
        ->assertSeeText('Showing 16–16 of 16')->assertSeeHtml('aria-current="page" aria-label="Page 2"')
        ->assertSet('paginators.page', 2)->set('filterInput.search', 'Routine ')->assertSet('paginators.page', 2);
    $page->set('filterInput.search', '100%')->assertSet('paginators.page', 1)
        ->assertSee('1 program')->assertSee('សាកល្បង 100%')->assertDontSee('Routine private 100%')
        ->set('filterInput.search', 'សាកល្បង')->assertSee('សាកល្បង 100%')
        ->set('filterInput.status', 'invalid')->assertHasErrors('filterInput.status')
        ->assertSee('Showing results for the last valid filters.')
        ->call('resetFilters')->assertHasNoErrors()->assertSee('17 programs')
        ->set('filterInput.status', 'archived')->assertSee('1 program')->assertSee('Routine archive')
        ->set('filterInput.search', 'unmatched')->assertSee('There are no archived programs matching these filters.');
    $this->assertDatabaseCount('workout_programs', 19);
});

test('archive confirmation preserves the template, read-only archived programs can be restored', function () {
    $program = WorkoutProgram::factory()->create(['name' => 'PPLUL']);
    $day = WorkoutProgramDay::factory()->for($program)->create(['name' => 'Push']);
    $entry = WorkoutProgramExercise::factory()->for($day)->create();
    $list = Livewire::actingAs($program->user)->test('pages::fitness.programs')
        ->call('confirmLifecycle', $program->id, 'archive')->assertSee('Archive program?')
        ->call('runLifecycle')->assertHasNoErrors()->assertDontSee('PPLUL');
    expect($program->refresh()->archived_at)->not->toBeNull();

    Livewire::test('pages::fitness.program-builder', ['program' => $program->id])
        ->assertSee('Restore this program from Workout Programs to edit it.')->assertSee('Push')->call('editProgram')->assertForbidden();
    expect(fn () => app(ManageWorkoutProgram::class)->removeDay($program->user, $program->id, $program->revision, $day->id))
        ->toThrow(AuthorizationException::class);
    $list->set('filterInput.status', 'archived')->assertSee('PPLUL')
        ->call('restoreProgram', $program->id, $program->revision)->assertHasNoErrors()->assertDontSee('PPLUL')
        ->set('filterInput.status', 'active')->assertSee('PPLUL');
    expect($program->refresh()->archived_at)->toBeNull();
    $this->assertModelExists($day);
    $this->assertModelExists($entry);
});

test('duplicates copy ordered prescriptions and retired references into independent records and retries return the same copy', function () {
    $source = WorkoutProgram::factory()->archived()->create(['name' => 'Original', 'description' => 'A description']);
    $first = WorkoutProgramDay::factory()->for($source)->create(['weekday' => 2, 'notes' => 'Day notes']);
    $second = WorkoutProgramDay::factory()->for($source)->create(['position' => 2]);
    $retired = Exercise::factory()->shared()->archived()->create();
    $original = WorkoutProgramExercise::factory()->for($first)->for($retired)->create(['planned_load_kg' => '15.00', 'notes' => 'Entry notes']);
    WorkoutProgramExercise::factory()->for($first)->create(['position' => 2]);
    WorkoutProgramExercise::factory()->for($second)->create();

    $list = Livewire::actingAs($source->user)->test('pages::fitness.programs')
        ->set('filterInput.status', 'archived')
        ->call('confirmLifecycle', $source->id, 'duplicate')->assertSee('Duplicate program?');
    $pending = $list->get('pending');
    $list->call('runLifecycle')->assertHasNoErrors();
    $copy = $source->user->workoutPrograms()->whereKeyNot($source->id)->sole();
    $list->assertRedirect(route('fitness.programs.show', $copy));
    expect(app(ManageWorkoutProgram::class)->duplicate($source->user, $source->id, $source->revision, $pending['token'])->id)->toBe($copy->id);
    expect($copy->archived_at)->toBeNull();
    expect($copy->name)->toBe('Copy of Original');
    expect($copy->description)->toBe('A description');
    expect($copy->days->pluck('position')->all())->toBe([1, 2]);
    $copiedDay = $copy->days->first();
    $copiedEntry = $copiedDay->exercises->first();
    expect($copiedDay->id)->not->toBe($first->id);
    expect($copiedDay->weekday)->toBe(2);
    expect($copiedDay->notes)->toBe('Day notes');
    expect($copiedDay->exercises->pluck('position')->all())->toBe([1, 2]);
    expect($copiedEntry->id)->not->toBe($original->id);
    expect($copiedEntry->exercise_id)->toBe($retired->id);
    expect($copiedEntry->planned_load_kg)->toBe('15.00');
    expect($copiedEntry->notes)->toBe('Entry notes');

    app(ManageWorkoutProgram::class)->saveDay($copy->user, $copy->id, $copy->revision, $copiedDay->id, ['name' => 'Edit the copy']);
    expect($first->refresh()->name)->not->toBe('Edit the copy');
    Livewire::test('pages::fitness.program-builder', ['program' => $copy->id])->assertSee('Unavailable for new selection');
});

test('stale archive confirmation rejects intervening program edits', function () {
    $program = WorkoutProgram::factory()->create(['name' => 'Stale routine']);
    $list = Livewire::actingAs($program->user)->test('pages::fitness.programs')->call('confirmLifecycle', $program->id, 'archive');
    app(ManageWorkoutProgram::class)->edit($program->user, $program->id, $program->revision, ['name' => 'Changed']);
    $list->call('runLifecycle')->assertHasErrors('program');
    expect($program->refresh()->archived_at)->toBeNull();
    expect($program->name)->toBe('Changed');
});

test('program URLs enforce authentication onboarding and the environment verification policy', function (string $environment) {
    $url = route('fitness.programs');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertRedirect(route('onboarding.index'));
    $owner = User::factory()->onboarded()->unverified()->create();
    $program = WorkoutProgram::factory()->for($owner)->create();
    $this->actingAs($owner);
    app()->detectEnvironment(fn (): string => $environment);

    if ($environment === 'local') {
        $this->get($url)->assertOk();
        $this->get(route('fitness.programs.show', $program))->assertOk();
        Livewire::test('pages::fitness.programs')->call('newProgram')->assertHasNoErrors();
        expect($owner->refresh()->email_verified_at)->toBeNull();
    } else {
        $this->get($url)->assertRedirect(route('verification.notice'));
        $this->get(route('fitness.programs.show', $program))->assertRedirect(route('verification.notice'));
        Livewire::test('pages::fitness.programs')->assertForbidden();
    }
})->with(['local', 'production', 'staging']);

test('private program discovery and lifecycle actions reject foreign owners and stale accounts', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $record = WorkoutProgram::factory()->for($owner)->create(['name' => 'Private program']);
    $stale = Livewire::actingAs($owner)->test('pages::fitness.program-builder', ['program' => $record->id])->call('editProgram')
        ->set('programDraft.name', 'Blocked update');
    $this->actingAs($other)->get(route('fitness.programs.show', $record))->assertNotFound();
    Livewire::test('pages::fitness.programs')->assertDontSee('Private program')
        ->call('confirmLifecycle', $record->id, 'duplicate')->assertNotFound();
    $stale->call('saveProgram')->assertForbidden();
    expect($record->refresh()->name)->toBe('Private program');
});

test('module visibility controls links independently of exercise catalog selection and direct access', function () {
    $user = User::factory()->onboarded()->create(['locale' => 'km']);
    $program = WorkoutProgram::factory()->for($user)->create();
    $day = WorkoutProgramDay::factory()->for($program)->create();
    $exercise = Exercise::factory()->shared()->create(['name_km' => 'លំហាត់សាកល្បង']);
    $this->actingAs($user)->get(route('fitness.index'))->assertSee(route('fitness.programs'));
    $settings = Livewire::test('pages::settings.modules')->assertSet('visibility.workout_programs', true)
        ->call('saveVisibility', 'workout_programs', false)->assertReturned(true)
        ->call('saveVisibility', 'exercise_library', false)->assertReturned(true);
    $this->get(route('fitness.index'))->assertDontSee(route('fitness.programs'))->assertDontSee(route('fitness.exercises'));
    $this->get(route('fitness.programs'))->assertOk()->assertSeeHtml('<html lang="km"')->assertSeeText('កម្មវិធីហាត់ប្រាណ');
    Livewire::test('pages::fitness.program-builder', ['program' => $program->id])->call('addExercise', $day->id)
        ->assertSee('លំហាត់សាកល្បង')->call('chooseExercise', $exercise->id)->assertSet('pickedId', $exercise->id);
    $settings->call('saveVisibility', 'workout_programs', true)->assertReturned(true);
    expect(app(FeatureRegistry::class)->visibleTo($user))->toHaveKey(FeatureRegistry::WORKOUT_PROGRAMS);
    $this->get(route('fitness.index'))->assertSee(route('fitness.programs'))->assertDontSee(route('fitness.exercises'));
    $this->assertModelExists($program);
});

test('unique positions and account deletion preserve shared exercises and other programs', function () {
    $program = WorkoutProgram::factory()->create();
    $day = WorkoutProgramDay::factory()->for($program)->create();
    $private = Exercise::factory()->for($program->user)->create();
    $personalEntry = WorkoutProgramExercise::factory()->for($day)->for($private)->create();
    $sharedEntry = WorkoutProgramExercise::factory()->for($day)->create(['position' => 2]);
    $other = WorkoutProgram::factory()->create();

    expect(fn () => WorkoutProgramDay::factory()->for($program)->create())->toThrow(UniqueConstraintViolationException::class);
    expect(fn () => WorkoutProgramExercise::factory()->for($day)->create())->toThrow(UniqueConstraintViolationException::class);
    $shared = $sharedEntry->exercise;
    $program->user->delete();
    $this->assertModelMissing($program);
    $this->assertModelMissing($day);
    $this->assertModelMissing($personalEntry);
    $this->assertModelMissing($sharedEntry);
    $this->assertModelMissing($private);
    $this->assertModelExists($shared);
    $this->assertModelExists($other);
});
