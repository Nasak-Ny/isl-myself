<?php

use App\Actions\ManageExercise;
use App\Models\Exercise;
use App\Models\User;
use App\Support\ExerciseClassification;
use Database\Seeders\ExerciseCatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function exerciseDraft(array $attributes = []): array
{
    return array_replace([
        'name' => 'My machine press',
        'equipment_type' => 'plate_loaded_machine',
        'tracking_mode' => 'weight_reps',
        'load_convention' => 'per_side',
        'instructions' => 'Use a comfortable grip.',
        'common_mistakes' => 'Changing the seat position between sets.',
        'primary' => ['chest', 'shoulders'],
        'secondary' => ['triceps'],
    ], $attributes);
}

test('shared exercise seeding is idempotent and preserves personal records and catalog retirement', function () {
    $personal = Exercise::factory()->create(['name' => 'Incline barbell bench press']);
    $this->seed(ExerciseCatalogSeeder::class);
    $shared = Exercise::query()->whereNull('user_id')->with('muscles')->get()->keyBy('catalog_key');
    expect($shared->count())->toBeGreaterThanOrEqual(50)->toBeLessThanOrEqual(70);
    expect($shared->pluck('equipment_type')->unique()->all())->toContain('barbell', 'dumbbell', 'cable', 'plate_loaded_machine', 'selectorized_machine', 'bodyweight');
    expect($shared->flatMap->muscles->pluck('muscle_key')->unique()->all())->toContain(...array_keys(ExerciseClassification::MUSCLES));
    expect($shared->whereNotNull('name_km')->count())->toBeGreaterThan(20);
    foreach ($shared as $exercise) {
        expect($exercise->muscles->where('role', 'primary'))->not->toBeEmpty();
        expect(ExerciseClassification::acceptsLoad($exercise->tracking_mode, $exercise->load_convention))->toBeTrue();
    }
    expect($shared->pluck('name')->all())->toContain(
        'Incline barbell bench press', 'Incline plate-loaded machine chest press', 'Incline dumbbell press',
        'Cable triceps pushdown', 'Rope triceps pushdown', 'Dumbbell shoulder press', 'Machine shoulder press',
        'Dumbbell lateral raise', 'Lat pulldown', 'Pull-up', 'Barbell squat', 'Leg press (plate-loaded)', 'Leg extension', 'Leg curl (seated)', 'Romanian deadlift (barbell)', 'Plank',
    );

    $retired = $shared->first();
    $muscle = $retired->muscles->first();
    $retired->forceFill(['archived_at' => now(), 'instructions_km' => 'សេចក្តីណែនាំ'])->save();
    $this->seed(ExerciseCatalogSeeder::class);

    expect(Exercise::query()->whereNull('user_id')->pluck('id', 'catalog_key')->all())->toEqual($shared->pluck('id', 'catalog_key')->all());
    expect($retired->refresh()->archived_at)->not->toBeNull();
    expect($retired->instructions_km)->toBe('សេចក្តីណែនាំ');
    $this->assertModelExists($muscle);
    expect($personal->refresh()->name)->toBe('Incline barbell bench press');
    expect($personal->catalog_key)->toBeNull();
});

test('owners can create, edit, archive and restore exercises with muscle roles', function () {
    $owner = User::factory()->onboarded()->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.exercises')
        ->assertSee('No exercises found')
        ->call('newExercise')
        ->assertSet('draft.tracking_mode', 'reps')
        ->set('draft.equipment_type', 'plate_loaded_machine')
        ->assertSet('draft.load_convention', 'per_side')
        ->set('draft', exerciseDraft())->call('saveExercise')->assertHasNoErrors()
        ->assertSee('My machine press');
    $exercise = $owner->exercises()->sole();
    expect($exercise->catalog_key)->toBeNull();
    expect($exercise->muscles->pluck('role', 'muscle_key')->all())->toBe(['chest' => 'primary', 'shoulders' => 'primary', 'triceps' => 'secondary']);

    $page->call('showDetails', $exercise->id)
        ->assertSee('Record the load on one side.')
        ->assertSee('Use a comfortable grip.')
        ->assertDontSee('Exercise demonstration')->call('closeDetails')
        ->call('editExercise', $exercise->id)->assertSet('draft.secondary', ['triceps'])
        ->set('draft', exerciseDraft(['name' => 'My revised press', 'primary' => ['chest'], 'secondary' => ['shoulders']]))
        ->call('saveExercise')->assertHasNoErrors()
        ->call('confirmArchive', $exercise->id)->assertSet('pendingArchive.id', $exercise->id)
        ->call('archiveExercise')->assertHasNoErrors()->assertDontSee('My revised press')
        ->set('filterInput.source', 'archived')->assertSee('My revised press')
        ->call('showDetails', $exercise->id)->assertSet('detailsId', $exercise->id)->call('closeDetails')
        ->call('restoreExercise', $exercise->id)->assertHasNoErrors()->assertSee('There are no archived exercises matching these filters.')
        ->call('resetFilters')->assertSee('My revised press');

    expect($exercise->refresh()->archived_at)->toBeNull();
    expect($exercise->muscles->pluck('role', 'muscle_key')->all())->toBe(['chest' => 'primary', 'shoulders' => 'secondary']);
});

test('server rejects invalid exercise fields and classifications', function (array $draft, string $error) {
    Livewire::actingAs(User::factory()->onboarded()->create())->test('pages::fitness.exercises')
        ->call('newExercise')->set('draft', exerciseDraft($draft))->call('saveExercise')
        ->assertHasErrors($error);

    $this->assertDatabaseEmpty('exercises');
    $this->assertDatabaseEmpty('exercise_muscles');
})->with([
    'blank name' => [['name' => '  '], 'draft.name'],
    'long name' => [['name' => str_repeat('a', 121)], 'draft.name'],
    'long instructions' => [['instructions' => str_repeat('a', 4001)], 'draft.instructions'],
    'long common mistakes' => [['common_mistakes' => str_repeat('a', 4001)], 'draft.common_mistakes'],
    'primary required' => [['primary' => []], 'draft.primary'],
    'duplicate primary' => [['primary' => ['chest', 'chest']], 'draft.primary.0'],
    'duplicate secondary' => [['secondary' => ['triceps', 'triceps']], 'draft.secondary.0'],
    'overlapping roles' => [['secondary' => ['chest']], 'draft.secondary'],
    'unknown muscle' => [['primary' => ['ankle']], 'draft.primary.0'],
    'arbitrary role' => [['primary' => ['chest' => 'helper']], 'draft.primary'],
    'unknown equipment' => [['equipment_type' => 'unknown'], 'draft.equipment_type'],
    'unknown mode' => [['tracking_mode' => 'distance'], 'draft.tracking_mode'],
    'unknown load' => [['load_convention' => 'force'], 'draft.load_convention'],
    'numeric load required' => [['load_convention' => null], 'draft.load_convention'],
    'numeric load cannot be ordinary reps' => [['tracking_mode' => 'reps', 'load_convention' => 'assisted_weight'], 'draft.load_convention'],
    'duration excludes loads' => [['tracking_mode' => 'duration'], 'draft.load_convention'],
    'owner cannot be injected' => [['user_id' => 2], 'draft'],
    'catalog key cannot be injected' => [['catalog_key' => 'pretend-shared'], 'draft'],
    'media cannot be injected' => [['demonstration_file' => 'fake.gif'], 'draft'],
]);

test('weighted, ordinary and timed exercises store the selected compatible convention', function (string $mode, ?string $load) {
    $owner = User::factory()->onboarded()->create();
    Livewire::actingAs($owner)->test('pages::fitness.exercises')->call('newExercise')
        ->set('draft', exerciseDraft(['tracking_mode' => $mode, 'load_convention' => $load]))
        ->call('saveExercise')->assertHasNoErrors();
    expect($owner->exercises()->sole()->load_convention)->toBe($load);
})->with([
    ['weight_reps', 'added_weight'], ['weight_reps', 'assisted_weight'], ['reps', 'bodyweight'], ['reps', null], ['duration', null],
]);

test('stale edits and archive confirmations cannot overwrite changes to muscle roles', function () {
    $exercise = Exercise::factory()->create()->refresh();
    $editor = Livewire::actingAs($exercise->user)->test('pages::fitness.exercises')->call('editExercise', $exercise->id)
        ->set('draft.name', 'Stale title');
    $archive = Livewire::test('pages::fitness.exercises')->call('confirmArchive', $exercise->id);
    $exercise->syncMuscles(['shoulders' => 'primary']);

    $editor->call('saveExercise')->assertHasErrors('exercise');
    $archive->call('archiveExercise')->assertHasErrors('exercise');
    expect($exercise->refresh()->name)->not->toBe('Stale title');
    expect($exercise->archived_at)->toBeNull();
    expect($exercise->muscles->pluck('muscle_key')->all())->toBe(['shoulders']);
});

test('exercise details and muscles roll back together when an association update fails', function () {
    $exercise = Exercise::factory()->create()->refresh();
    $name = $exercise->name;
    DB::unprepared("CREATE TRIGGER reject_exercise_calves BEFORE INSERT ON exercise_muscles WHEN NEW.muscle_key = 'calves' BEGIN SELECT RAISE(ABORT, 'Test association failure'); END");

    expect(fn () => app(ManageExercise::class)->save(
        $exercise->user, exerciseDraft(['primary' => ['calves']]), $exercise->id, $exercise->snapshot(),
    ))->toThrow(QueryException::class, 'Test association failure');

    expect($exercise->refresh()->name)->toBe($name);
    expect($exercise->muscles->pluck('role', 'muscle_key')->all())->toBe(['chest' => 'primary']);
});

test('the database rejects duplicate muscle and catalog keys', function () {
    $shared = Exercise::factory()->shared('stable-key')->create();
    expect(fn () => $shared->muscles()->forceCreate(['muscle_key' => 'chest', 'role' => 'secondary']))
        ->toThrow(UniqueConstraintViolationException::class);
    expect(fn () => Exercise::factory()->shared('stable-key')->create())->toThrow(UniqueConstraintViolationException::class);
});

test('search combines bilingual names, source, equipment and muscle role under the owner scope', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $incline = Exercise::factory()->shared()->create(['name' => 'Incline press 100%', 'name_km' => 'រុញទម្ងន់ទ្រូងផ្អៀង']);
    Exercise::factory()->shared()->create(['name' => 'Incline press 1000']);
    Exercise::factory()->shared()->create(['name' => 'Incline barbell press', 'equipment_type' => 'barbell']);
    $private = Exercise::factory()->for($owner)->create(['name' => 'Incline personal']);
    $private->syncMuscles(['shoulders' => 'primary', 'chest' => 'secondary']);
    Exercise::factory()->for($other)->create(['name' => 'Incline foreign', 'name_km' => $incline->name_km]);
    Exercise::factory()->shared()->archived()->create(['name' => 'Incline retired']);

    Livewire::actingAs($owner)->test('pages::fitness.exercises')
        ->set('filterInput.search', '100%')
        ->assertSee('Incline press 100%')->assertDontSee('Incline press 1000')
        ->set('filterInput.search', 'ទ្រូងផ្អៀង')
        ->assertSee('1 exercise')->assertSee('Incline press 100%')->assertDontSee('Incline foreign')
        ->set('filterInput.search', '')->assertSee('Incline barbell press')
        ->set('filterInput', ['search' => 'Incline', 'source' => 'shared', 'equipment' => 'dumbbell', 'muscle' => 'chest', 'role' => 'primary'])->assertSee('2 exercises')->assertSee('Incline press 100%')
        ->assertDontSee(['Incline barbell press', 'Incline personal', 'Incline foreign', 'Incline retired'])
        ->set('filterInput.source', 'personal')->set('filterInput.role', 'secondary')
        ->assertSee('Incline personal')->assertDontSee(['Incline press 100%', 'Incline foreign'])
        ->set('filterInput.equipment', 'invalid')->assertHasErrors('filterInput.equipment')
        ->assertSee('Showing results for the last valid filters.')
        ->call('resetFilters')->assertHasNoErrors()->assertSee('Incline barbell press')
        ->assertDontSee('Showing results for the last valid filters.');
});

test('the catalog orders ties by id, paginates fifteen per page and resets after filtering', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $exercises = Exercise::factory()->shared()->count(16)->create(['name' => 'Tied exercise']);
    Exercise::factory()->for($other)->archived()->create(['name' => 'Private archived record']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.exercises')
        ->assertSee('16 exercises')->assertSeeHtml('wire:key="exercise-'.$exercises[14]->id.'"')
        ->assertDontSeeHtml('wire:key="exercise-'.$exercises[15]->id.'"')
        ->set('filterInput.search', 'Tied exercise')->call('setPage', 2)
        ->assertSeeHtml('wire:key="exercise-'.$exercises[15]->id.'"')
        ->assertDontSeeHtml('wire:key="exercise-'.$exercises[14]->id.'"')
        ->set('filterInput.search', 'Tied exercise ')->assertSet('paginators.page', 2)
        ->set('filterInput.source', 'archived')
        ->assertSee('No exercises found')->assertDontSee('Private archived record');

    $page->assertSet('paginators.page', 1);
});

test('guests and incomplete accounts cannot access the exercise catalog', function () {
    $this->get(route('fitness.exercises'))->assertRedirect(route('login'));
    Livewire::test('pages::fitness.exercises')->assertForbidden();

    $this->actingAs(User::factory()->create())->get(route('fitness.exercises'))->assertRedirect(route('onboarding.index'));
    Livewire::test('pages::fitness.exercises')->assertForbidden();
});

test('unverified accounts can use the catalog only in the local environment', function (string $environment) {
    $owner = User::factory()->onboarded()->unverified()->create();
    $this->actingAs($owner);
    app()->detectEnvironment(fn (): string => $environment);
    if ($environment === 'local') {
        $this->get(route('fitness.exercises'))->assertOk();
        Livewire::test('pages::fitness.exercises')->call('newExercise')->set('draft', exerciseDraft())
            ->call('saveExercise')->assertHasNoErrors();
        expect($owner->refresh()->email_verified_at)->toBeNull();
    } else {
        $this->get(route('fitness.exercises'))->assertRedirect(route('verification.notice'));
        Livewire::test('pages::fitness.exercises')->assertForbidden();
        $this->assertDatabaseEmpty('exercises');
    }
})->with(['local', 'staging', 'production']);

test('private records and shared mutations are non-disclosing and stale account requests fail', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $private = Exercise::factory()->for($owner)->create(['name' => 'Private movement']);
    $shared = Exercise::factory()->shared()->create(['name' => 'Shared movement']);
    $retired = Exercise::factory()->shared()->archived()->create();
    $stale = Livewire::actingAs($owner)->test('pages::fitness.exercises')->call('editExercise', $private->id);

    $this->actingAs($other)->get(route('fitness.exercises'))->assertOk()->assertSeeText('Shared movement')->assertDontSeeText('Private movement');
    foreach (['showDetails', 'editExercise', 'confirmArchive', 'restoreExercise'] as $operation) {
        Livewire::test('pages::fitness.exercises')->call($operation, $private->id)->assertNotFound();
    }
    foreach (['editExercise', 'confirmArchive', 'restoreExercise'] as $operation) {
        Livewire::test('pages::fitness.exercises')->call($operation, $shared->id)->assertNotFound();
    }
    Livewire::test('pages::fitness.exercises')->call('showDetails', $retired->id)->assertNotFound();
    $stale->call('saveExercise')->assertForbidden();
    expect($private->refresh()->archived_at)->toBeNull();
    expect($private->name)->toBe('Private movement');
    expect($shared->refresh()->archived_at)->toBeNull();
});

test('deleting an account cascades its catalog records and muscle metadata only', function () {
    $private = Exercise::factory()->archived()->create();
    $muscle = $private->muscles()->sole();
    $other = Exercise::factory()->create();
    $shared = Exercise::factory()->shared()->create();
    $private->user->delete();

    $this->assertModelMissing($private);
    $this->assertModelMissing($muscle);
    $this->assertModelExists($other);
    $this->assertModelExists($shared);
    $this->assertModelExists($shared->muscles()->sole());
});

test('the exercise destination can be hidden independently and preserves authorized direct access and localization', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $personal = Exercise::factory()->for($owner)->create(['name' => 'My unchanged exercise']);
    Exercise::factory()->shared()->create(['name' => 'English shared name', 'name_km' => 'លំហាត់រួមសាកល្បង', 'instructions_km' => 'សាកល្បងសេចក្តីណែនាំ']);
    $link = 'href="'.route('fitness.exercises').'"';

    $this->actingAs($owner)->get(route('fitness.index'))->assertOk()->assertSeeHtml($link);
    $this->get(route('dashboard'))->assertOk()->assertSeeHtml($link)->assertDontSeeText('My unchanged exercise');
    $page = Livewire::test('pages::settings.modules')->assertSet('visibility.exercise_library', true)
        ->call('saveVisibility', 'exercise_library', false)->assertReturned(true);
    $this->get(route('fitness.index'))->assertDontSeeHtml($link)->assertSee(route('fitness.profile'));
    $this->get(route('dashboard'))->assertDontSeeHtml($link);
    $this->get(route('fitness.exercises'))->assertOk()->assertSeeHtml('<html lang="km"')
        ->assertSeeText(['បណ្ណាល័យលំហាត់', 'លំហាត់រួមសាកល្បង', $personal->name])->assertDontSeeText('English shared name');
    $page->call('saveVisibility', 'exercise_library', true)->assertReturned(true);
    $this->get(route('fitness.index'))->assertSeeHtml($link);
    $this->assertModelExists($personal);
});
