<?php

use App\Actions\ManageSharedCatalog;
use App\Actions\StartWorkoutSession;
use App\Models\AdminAuditLog;
use App\Models\AdminPermission;
use App\Models\Exercise;
use App\Models\Food;
use App\Models\FoodServing;
use App\Models\User;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutProgramExercise;
use App\Models\WorkoutSessionExercise;
use App\Support\AdminCapability;
use App\Support\SharedCatalog;
use App\Support\SharedFoodIllustration;
use Database\Seeders\ExerciseCatalogSeeder;
use Database\Seeders\FoodCatalogImageSeeder;
use Database\Seeders\FoodCatalogSeeder;
use Database\Seeders\FoodServingSeeder;
use Dom\HTMLDocument;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

function sharedCatalogAdmin(): User
{
    $actor = User::factory()->onboarded()->create();
    AdminPermission::factory()->for($actor)->create(['capability' => AdminCapability::ManageSharedCatalogs->value]);

    return $actor;
}

function sharedCatalogKey(): string
{
    return 'admin-'.Str::uuid();
}

function sharedCatalogExerciseDraft(): array
{
    return [
        'name' => 'Shared Press', 'name_km' => 'ការរុញ', 'equipment_type' => 'barbell', 'tracking_mode' => 'weight_reps',
        'load_convention' => 'total_weight', 'primary' => ['chest'], 'secondary' => ['triceps'],
        'instructions' => 'Keep a stable grip.', 'instructions_km' => 'រក្សាលំនឹង។', 'common_mistakes_km' => 'កុំទម្លាក់។',
    ];
}

function sharedCatalogFoodDraft(): array
{
    return [
        'name' => 'Test broth', 'name_km' => 'ទឹកស៊ុប', 'brand' => 'Example', 'category' => 'other',
        'reference_amount' => '100', 'reference_unit' => 'ml', 'calories_kcal' => '12',
        'protein_g' => null, 'carbohydrates_g' => '0', 'fat_g' => null,
        'source_type' => 'database', 'source_reference' => 'Reference record 123', 'is_estimated' => false,
    ];
}

function sharedCatalogServingDraft(): array
{
    return ['name' => 'One cup', 'name_km' => 'មួយពែង', 'equivalent_amount' => '200', 'is_estimated' => false];
}

test('catalog routes require an independently capable and verified administrator with password confirmation', function () {
    $admin = sharedCatalogAdmin();
    $userManager = User::factory()->create();
    AdminPermission::factory()->for($userManager)->create();
    $unverified = sharedCatalogAdmin();
    $unverified->forceFill(['email_verified_at' => null])->save();

    $this->get(route('admin.exercises.index'))->assertRedirect(route('login'));
    foreach (SharedCatalog::cases() as $catalog) {
        $url = route($catalog->routeName());
        $this->actingAs($userManager)->get($url)->assertForbidden();
        $this->actingAs($unverified)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertRedirect(route('password.confirm'));
        $response = $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->get($url)->assertOk();
        expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue();
        $this->flushSession();
    }
    $this->actingAs($admin)->get(route('admin.users.index'))->assertForbidden();
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->get(route('admin.index'))
        ->assertOk()->assertSee(route('admin.exercises.index'))->assertSee(route('admin.foods.index'))
        ->assertSee(route('admin.servings.index'))->assertDontSee(route('admin.users.index'));
});

test('shared search and filtering are literal, scoped and paginated deterministically', function () {
    $actor = sharedCatalogAdmin();
    $private = Exercise::factory()->create(['name' => 'Private %_! exercise']);
    $shared = Exercise::factory()->shared()->create(['name' => 'A Press %_!', 'name_km' => 'ការចុច', 'equipment_type' => 'barbell']);
    $shared->syncMuscles(['triceps' => 'secondary']);
    $others = Exercise::factory()->shared()->count(16)->create(['name' => 'B Press']);
    $page = Livewire::actingAs($actor)->test('pages::admin.catalog', ['catalogKey' => 'exercises'])
        ->assertSeeHtml('data-catalog-id="'.$shared->id.'"')
        ->assertDontSeeHtml('data-catalog-id="'.$private->id.'"')
        ->assertDontSeeHtml('data-catalog-id="'.$others->last()->id.'"')
        ->call('setPage', 2)->assertSeeHtml('data-catalog-id="'.$others->last()->id.'"');
    foreach (['%', '_', '!', 'ការចុច'] as $term) {
        $page->set('filterInput.search', $term)->assertSet('paginators.page', 1)
            ->assertSeeHtml('data-catalog-id="'.$shared->id.'"')->assertDontSeeHtml('data-catalog-id="'.$others->first()->id.'"');
    }
    $page->set('filterInput.equipment_type', 'barbell')->set('filterInput.muscle', 'triceps')
        ->assertSeeHtml('data-catalog-id="'.$shared->id.'"')
        ->set('filterInput.status', 'archived')->assertSee('No matching catalog records')
        ->set('filterInput.status', 'invented')->assertHasErrors('filterInput.status');
});

test('the Livewire exercise editor creates and corrects a shared exercise without changing its recording configuration', function () {
    $actor = sharedCatalogAdmin();
    $page = Livewire::actingAs($actor)->test('pages::admin.catalog', ['catalogKey' => 'exercises'])
        ->call('openEditor')->set('draft.name', 'Shared barbell press')->call('saveCatalog')
        ->assertHasErrors('draft.primary')->set('draft.primary', ['chest'])->set('draft.secondary', ['chest'])
        ->call('saveCatalog')->assertHasErrors('draft.secondary')->set('draft.secondary', ['triceps'])
        ->set('draft.name_km', 'ការរុញ')->set('draft.instructions_km', 'រក្សាលំនឹង។')
        ->call('saveCatalog')->assertHasNoErrors();
    $exercise = Exercise::query()->sole();
    expect($exercise->catalog_key)->toStartWith('admin-')->and($exercise->user_id)->toBeNull()
        ->and($exercise->muscles->pluck('role', 'muscle_key')->all())->toBe(['chest' => 'primary', 'triceps' => 'secondary']);
    $page->call('openEditor', $exercise->id)->set('draft.equipment_type', 'dumbbell')->call('saveCatalog')
        ->assertHasErrors('draft.equipment_type')->set('draft.equipment_type', 'barbell')
        ->set('draft.name', 'Corrected shared press')->set('draft.secondary', ['shoulders'])
        ->call('saveCatalog')->assertHasNoErrors();
    $reloaded = $exercise->fresh();
    expect($reloaded->catalog_key)->toBe($exercise->catalog_key)->and($reloaded->equipment_type)->toBe('barbell')
        ->and($reloaded->instructions_km)->toBe('រក្សាលំនឹង។');
    expect(AdminAuditLog::pluck('action')->all())->toBe(['shared_exercise_created', 'shared_exercise_updated']);
});

test('shared records are protected against private IDs, stale account switches and permission revocation', function () {
    $actor = sharedCatalogAdmin();
    $other = sharedCatalogAdmin();
    $private = Food::factory()->for($other)->create();
    $food = Food::factory()->shared()->create();
    $privateServing = FoodServing::factory()->for($food)->for($other)->create();
    $foreignServing = FoodServing::factory()->for($private)->create();
    Livewire::actingAs($actor)->test('pages::admin.catalog', ['catalogKey' => 'foods'])->call('openEditor', $private->id)->assertNotFound();
    Livewire::test('pages::admin.catalog', ['catalogKey' => 'foods'])->call('openImage', $private->id)->assertNotFound();
    Livewire::test('pages::admin.catalog', ['catalogKey' => 'servings'])->call('reviewStatus', $privateServing->id, true)->assertNotFound();
    Livewire::test('pages::admin.catalog', ['catalogKey' => 'servings'])->call('openEditor', $foreignServing->id)->assertNotFound();
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->get(route('admin.servings.index', ['food' => $private->id]))->assertNotFound();
    $page = Livewire::test('pages::admin.catalog', ['catalogKey' => 'foods'])->call('openEditor', $food->id);
    expect(fn () => $page->set('editorBaseline.id', $private->id))->toThrow(CannotUpdateLockedPropertyException::class);
    $this->actingAs($other);
    $page->call('saveCatalog')->assertForbidden();
    expect(Gate::forUser($actor)->denies('update', $private))->toBeTrue();
    $page = Livewire::actingAs($actor)->test('pages::admin.catalog', ['catalogKey' => 'foods'])->call('reviewStatus', $food->id, true);
    $actor->adminPermissions()->delete();
    $page->call('confirmStatus')->assertForbidden();
    expect(fn () => app(ManageSharedCatalog::class)->changeStatus($actor->id, SharedCatalog::Food, $food->id, SharedCatalog::Food->snapshot($food->fresh()), true))
        ->toThrow(AuthorizationException::class);
    expect($food->fresh()->archived_at)->toBeNull();
    $this->assertDatabaseEmpty('admin_audit_logs');
});

test('suspension invalidates a catalog component and the action rechecks current actor under lock', function () {
    $actor = sharedCatalogAdmin();
    $food = Food::factory()->shared()->create();
    $page = Livewire::actingAs($actor)->test('pages::admin.catalog', ['catalogKey' => 'foods'])->call('reviewStatus', $food->id, true);
    $actor->forceFill(['suspended_at' => now()])->save();
    $page->call('confirmStatus')->assertForbidden();
    expect(fn () => app(ManageSharedCatalog::class)->changeStatus($actor->id, SharedCatalog::Food, $food->id, SharedCatalog::Food->snapshot($food->fresh()), true))
        ->toThrow(AuthorizationException::class);
});

test('shared catalog drafts are idempotent and separate creations can intentionally match', function () {
    $actor = sharedCatalogAdmin();
    $action = app(ManageSharedCatalog::class);
    $key = sharedCatalogKey();
    $first = $action->saveExercise($actor->id, null, null, $key, sharedCatalogExerciseDraft());
    $same = $action->saveExercise($actor->id, null, null, $key, sharedCatalogExerciseDraft());
    $second = $action->saveExercise($actor->id, null, null, sharedCatalogKey(), sharedCatalogExerciseDraft());
    expect($same->id)->toBe($first->id)->and($second->id)->not->toBe($first->id);
    $action->saveExercise($actor->id, $first->id, SharedCatalog::Exercise->snapshot($first->fresh()), $key, sharedCatalogExerciseDraft());
    expect(AdminAuditLog::pluck('action')->all())->toBe(['shared_exercise_created', 'shared_exercise_created']);
});

test('food corrects current attribution, keeps documented values and leaves unknown values distinct from zero', function () {
    $actor = sharedCatalogAdmin();
    $action = app(ManageSharedCatalog::class);
    $draft = sharedCatalogFoodDraft();
    $food = $action->saveFood($actor->id, null, null, sharedCatalogKey(), $draft)->fresh();
    $previous = $food->sourceSnapshot();
    expect($food->protein_g)->toBeNull()->and($food->carbohydrates_g)->toBe('0.000')
        ->and($food->calories_kcal)->toBe('12.000')->and($food->hasModifiedNutrition())->toBeFalse();

    expect(fn () => $action->saveFood($actor->id, $food->id, SharedCatalog::Food->snapshot($food->fresh()), sharedCatalogKey(), [...$draft, 'reference_amount' => '99']))
        ->toThrow(ValidationException::class);
    $food = $action->saveFood($actor->id, $food->id, SharedCatalog::Food->snapshot($food->fresh()), sharedCatalogKey(), [...$draft, 'calories_kcal' => '13.5'])->fresh();
    expect($food->source_type)->toBe('manual')->and($food->source_reference)->toBeNull()
        ->and($food->source_snapshot)->toBe($previous)->and($food->hasModifiedNutrition())->toBeTrue();
    Livewire::actingAs($actor)->test('pages::admin.catalog', ['catalogKey' => 'foods'])
        ->set('filterInput.search', 'ទឹកស៊ុប')->set('filterInput.source_type', 'manual')->assertSee('Catalog correction')
        ->assertSee('Modified nutrition values')->call('showDetails', $food->id)
        ->assertSee(route('admin.servings.index', ['food' => $food->id]));
});

test('validation rejects unknown fields, incompatible configuration and unknown-only nutrition', function () {
    $actor = sharedCatalogAdmin();
    $action = app(ManageSharedCatalog::class);
    $exercise = sharedCatalogExerciseDraft();
    foreach ([
        [...$exercise, 'user_id' => $actor->id],
        [...$exercise, 'tracking_mode' => 'duration'],
        [...$exercise, 'equipment_type' => 'invented'],
        [...$exercise, 'primary' => ['chest', 'chest']],
    ] as $draft) {
        expect(fn () => $action->saveExercise($actor->id, null, null, sharedCatalogKey(), $draft))->toThrow(ValidationException::class);
    }
    expect(fn () => $action->saveFood($actor->id, null, null, sharedCatalogKey(), [
        ...sharedCatalogFoodDraft(), 'calories_kcal' => null, 'carbohydrates_g' => null,
    ]))->toThrow(ValidationException::class);
    expect(fn () => $action->saveFood($actor->id, null, null, sharedCatalogKey(), [
        ...sharedCatalogFoodDraft(), 'image_path' => 'foods/../test.png',
    ]))->toThrow(ValidationException::class);
    $this->assertDatabaseEmpty('admin_audit_logs');
});

test('servings keep their parent, validate explicit measurements and require active unique names', function () {
    $actor = sharedCatalogAdmin();
    $action = app(ManageSharedCatalog::class);
    $food = Food::factory()->shared()->create(['reference_unit' => 'ml']);
    $other = Food::factory()->shared()->create(['reference_unit' => 'ml']);
    $private = Food::factory()->create(['reference_unit' => 'ml']);
    $draft = sharedCatalogServingDraft();
    $create = fn (array $data, ?int $id = null, ?string $snapshot = null) => $action
        ->saveServing($actor->id, $food->id, $id, $snapshot, sharedCatalogKey(), $food->referenceBasis(), $data);
    FoodServing::factory()->for($food)->for($actor)->create(['name' => 'ONE CUP']);
    expect(fn () => $create([...$draft, 'measure_amount' => '200', 'measure_unit' => 'ml']))->toThrow(ValidationException::class);
    $original = $create([...$draft, 'measure_amount' => '177.5', 'measure_unit' => 'g'])->fresh();
    expect($original->measure_amount)->toBe('177.500')->and($original->catalog_key)->toStartWith('admin-');
    expect(fn () => $create([...$draft, 'name' => '  One   CUP  ']))->toThrow(ValidationException::class);
    expect(fn () => $action->saveServing($actor->id, $other->id, $original->id, SharedCatalog::Serving->snapshot($original->fresh()), sharedCatalogKey(), $other->referenceBasis(), $draft))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => $action->saveServing($actor->id, $private->id, null, null, sharedCatalogKey(), $private->referenceBasis(), $draft))
        ->toThrow(ModelNotFoundException::class);

    $action->changeStatus($actor->id, SharedCatalog::Serving, $original->id, SharedCatalog::Serving->snapshot($original->fresh()), true, $food->id);
    $new = $create($draft);
    expect(fn () => $action->changeStatus($actor->id, SharedCatalog::Serving, $original->id, SharedCatalog::Serving->snapshot($original->fresh()), false, $food->id))
        ->toThrow(ValidationException::class);
    $action->changeStatus($actor->id, SharedCatalog::Food, $food->id, SharedCatalog::Food->snapshot($food->fresh()), true);
    expect($new->fresh()->archived_at)->toBeNull();
    expect(fn () => $create([...$draft, 'name' => 'A bowl']))->toThrow(ValidationException::class);
    expect(fn () => $create($draft, $new->id, SharedCatalog::Serving->snapshot($new->fresh())))->toThrow(ValidationException::class);
    $action->changeStatus($actor->id, SharedCatalog::Serving, $new->id, SharedCatalog::Serving->snapshot($new->fresh()), true, $food->id);
    expect(fn () => $action->changeStatus($actor->id, SharedCatalog::Serving, $new->id, SharedCatalog::Serving->snapshot($new->fresh()), false, $food->id))
        ->toThrow(ValidationException::class);
    $action->changeStatus($actor->id, SharedCatalog::Food, $food->id, SharedCatalog::Food->snapshot($food->fresh()), false);
    $action->changeStatus($actor->id, SharedCatalog::Serving, $original->id, SharedCatalog::Serving->snapshot($original->fresh()), false, $food->id);
    expect($original->fresh()->archived_at)->toBeNull();
});

test('an incompatible legacy serving needs explicit review before it can be restored', function () {
    $actor = sharedCatalogAdmin();
    $food = Food::factory()->shared()->create(['reference_unit' => 'ml']);
    $serving = FoodServing::factory()->for($food)->create(['reference_unit' => 'g', 'archived_at' => now()]);
    $page = Livewire::actingAs($actor)->test('pages::admin.catalog', ['catalogKey' => 'servings'])
        ->call('reviewStatus', $serving->id, false)->call('confirmStatus')->assertHasErrors('catalog')->call('closeStatus')
        ->call('openEditor', $serving->id)->call('saveCatalog')->assertHasErrors('draft.reviewed')
        ->set('draft.reviewed', true)->set('draft.equivalent_amount', '155')->call('saveCatalog')->assertHasNoErrors()
        ->call('reviewStatus', $serving->id, false)->call('confirmStatus')->assertHasNoErrors();
    expect($serving->fresh()->reference_unit)->toBe('ml')->and($serving->fresh()->archived_at)->toBeNull();
});

test('changed fields or muscles invalidate stale edit and lifecycle reviews without auditing the failures', function () {
    $first = sharedCatalogAdmin();
    $second = sharedCatalogAdmin();
    $action = app(ManageSharedCatalog::class);
    $draft = sharedCatalogExerciseDraft();
    $exercise = $action->saveExercise($first->id, null, null, sharedCatalogKey(), $draft)->fresh();
    $snapshot = SharedCatalog::Exercise->snapshot($exercise->fresh());
    $action->saveExercise($second->id, $exercise->id, $snapshot, sharedCatalogKey(), [...$draft, 'secondary' => ['shoulders']]);
    expect(fn () => $action->saveExercise($first->id, $exercise->id, $snapshot, sharedCatalogKey(), $draft))->toThrow(ValidationException::class);
    expect(fn () => $action->changeStatus($first->id, SharedCatalog::Exercise, $exercise->id, $snapshot, true))->toThrow(ValidationException::class);
    $action->changeStatus($first->id, SharedCatalog::Exercise, $exercise->id, SharedCatalog::Exercise->snapshot($exercise->fresh()), true);
    expect($action->changeStatus($first->id, SharedCatalog::Exercise, $exercise->id, SharedCatalog::Exercise->snapshot($exercise->fresh()), true))->toBeFalse();
    expect(AdminAuditLog::pluck('action')->all())->toBe(['shared_exercise_created', 'shared_exercise_updated', 'shared_exercise_archived']);
    expect(AdminAuditLog::latest('id')->first()->only(['actor_user_id', 'source', 'subject_type', 'subject_id', 'metadata']))->toBe([
        'actor_user_id' => $first->id, 'source' => 'web', 'subject_type' => 'exercise', 'subject_id' => $exercise->id, 'metadata' => null,
    ]);
});

test('valid uploaded PNGs are sanitized, rekeyed and published on save and replacement preserves the old image', function () {
    $disk = Storage::fake('public');
    $actor = sharedCatalogAdmin();
    $food = Food::factory()->shared()->create();
    $png = file_get_contents(database_path('seeders/assets/foods/usda-sr-173944.png'));
    $page = Livewire::actingAs($actor)->test('pages::admin.catalog', ['catalogKey' => 'foods'])
        ->call('openImage', $food->id)
        ->set('illustration', UploadedFile::fake()->createWithContent('user-controlled.png', $png))->assertHasNoErrors()
        ->assertDontSeeHtml('data:image/png;base64,');
    $save = fn () => $page->call('saveImage', $page->get('imageReview.token'), $page->get('illustration')->getFilename());
    expect($disk->files('foods'))->toBeEmpty();
    $save()->assertHasNoErrors();
    $first = $food->fresh()->image_path;
    expect($first)->toMatch('~\Afoods/[a-f0-9-]{36}\.png\z~')->and($disk->get($first))->not->toBe($png)
        ->and(array_slice(getimagesizefromstring($disk->get($first)), 0, 3))->toBe([320, 320, IMAGETYPE_PNG]);
    $page->call('openImage', $food->id)
        ->set('illustration', UploadedFile::fake()->createWithContent('user-controlled.png', $png));
    $save()->assertHasNoErrors();
    expect($food->fresh()->image_path)->toBe($first);
    $this->assertDatabaseCount('admin_audit_logs', 1);

    $replacement = file_get_contents(database_path('seeders/assets/foods/usda-sr-169910.png'));
    $page->call('openImage', $food->id)
        ->set('illustration', UploadedFile::fake()->createWithContent('user-controlled.png', $replacement));
    $save()->assertHasNoErrors();
    $second = $food->fresh()->image_path;
    expect($second)->not->toBe($first);
    expect(array_slice(getimagesizefromstring($disk->get($second)), 0, 3))->toBe([320, 320, IMAGETYPE_PNG]);
    $disk->assertExists([$first, $second]);
    expect(AdminAuditLog::pluck('action')->all())->toBe(['shared_food_illustration_changed', 'shared_food_illustration_changed']);
});

test('malformed, oversized and non-PNG uploads are rejected using actual content', function () {
    $valid = file_get_contents(database_path('seeders/assets/foods/usda-sr-173944.png'));
    ob_start();
    imagepng(imagecreatetruecolor(1025, 2));
    $wide = ob_get_clean();
    $animated = 'acTL'.pack('N2', 1, 0);
    $animated = substr($valid, 0, 33).pack('N', 8).$animated.hash('crc32b', $animated, true).substr($valid, 33);
    foreach (['not a PNG', substr($valid, 0, -12), $valid.'trailing bytes', $wide, $animated, str_repeat('a', 2048 * 1024 + 1)] as $bytes) {
        expect(fn () => SharedFoodIllustration::prepare(UploadedFile::fake()->createWithContent('looks-like-a.png', $bytes)))
            ->toThrow(ValidationException::class);
    }
});

test('the save independently rejects nonstandard crops and keeps the existing illustration', function () {
    $disk = Storage::fake('public');
    $actor = sharedCatalogAdmin();
    $food = Food::factory()->shared()->create(['image_path' => 'foods/legacy.png']);
    ob_start();
    imagepng(imagecreatetruecolor(320, 319));
    $legacy = ob_get_clean();
    $disk->put('foods/legacy.png', $legacy);

    $page = Livewire::actingAs($actor)->test('pages::admin.catalog', ['catalogKey' => 'foods'])
        ->call('openImage', $food->id)
        ->assertSeeHtml('src="'.$disk->url('foods/legacy.png').'"')
        ->set('illustration', UploadedFile::fake()->createWithContent('altered-crop.png', $legacy));
    $page->call('saveImage', $page->get('imageReview.token'), $page->get('illustration')->getFilename())->assertHasErrors('illustration')
        ->assertSee('The prepared illustration must be 320 × 320 pixels.');
    expect($food->fresh()->image_path)->toBe('foods/legacy.png')->and($disk->get('foods/legacy.png'))->toBe($legacy);
    $this->assertDatabaseEmpty('admin_audit_logs');
});

test('illustration saves reject a stale review, a mismatched upload and changed catalog records', function () {
    $disk = Storage::fake('public');
    $actor = sharedCatalogAdmin();
    $food = Food::factory()->shared()->create();
    $png = file_get_contents(database_path('seeders/assets/foods/usda-sr-173944.png'));
    $page = Livewire::actingAs($actor)->test('pages::admin.catalog', ['catalogKey' => 'foods'])->call('openImage', $food->id);
    $token = $page->get('imageReview.token');
    $page->call('closeImage', $token)->call('openImage', $food->id);
    $page->call('saveImage', $token, 'unused.bin')->assertNotFound();
    $page = Livewire::test('pages::admin.catalog', ['catalogKey' => 'foods'])->call('openImage', $food->id)
        ->set('illustration', UploadedFile::fake()->createWithContent('illustration.png', $png));
    $token = $page->get('imageReview.token');
    $page->call('saveImage', $token, 'unused.bin')->assertHasErrors('illustration');
    $food->forceFill(['name' => 'Changed while the crop was open'])->save();
    $page->call('saveImage', $token, $page->get('illustration')->getFilename())->assertHasErrors('catalog');
    expect($food->fresh()->image_path)->toBeNull()->and($disk->files('foods'))->toBeEmpty();
    $this->assertDatabaseEmpty('admin_audit_logs');
});

test('a same-second archive and restore invalidates earlier reviews', function () {
    $this->freezeSecond();
    $actor = sharedCatalogAdmin();
    $food = Food::factory()->shared()->create()->fresh();
    $action = app(ManageSharedCatalog::class);
    $review = SharedCatalog::Food->snapshot($food);
    $action->changeStatus($actor->id, SharedCatalog::Food, $food->id, $review, true);
    $action->changeStatus($actor->id, SharedCatalog::Food, $food->id, SharedCatalog::Food->snapshot($food->fresh()), false);
    expect($food->fresh()->snapshot())->toBe($food->snapshot());
    expect(fn () => $action->changeStatus($actor->id, SharedCatalog::Food, $food->id, $review, true))
        ->toThrow(ValidationException::class);
    $this->assertDatabaseCount('admin_audit_logs', 2);
});

test('shared catalog edits and archiving preserve diary and workout history while blocking new selection', function () {
    $actor = sharedCatalogAdmin();
    $action = app(ManageSharedCatalog::class);
    $foodDraft = sharedCatalogFoodDraft();
    $food = $action->saveFood($actor->id, null, null, sharedCatalogKey(), $foodDraft)->fresh();
    $serving = $action->saveServing($actor->id, $food->id, null, null, sharedCatalogKey(), $food->referenceBasis(), sharedCatalogServingDraft())->fresh();
    $day = WorkoutProgramDay::factory()->create();
    $owner = $day->workoutProgram->user;
    $exerciseDraft = sharedCatalogExerciseDraft();
    $exercise = $action->saveExercise($actor->id, null, null, sharedCatalogKey(), $exerciseDraft)->fresh();
    $prescription = WorkoutProgramExercise::factory()->for($day)->for($exercise)->create($exercise->recordingConfiguration());
    $workout = WorkoutSessionExercise::factory()->for($exercise)->create(['exercise_name' => $exercise->name, ...$exercise->recordingConfiguration()]);
    $workoutOriginal = $workout->fresh()->getAttributes();
    $programOriginal = $prescription->fresh()->getAttributes();

    $diary = Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('addFood', 'breakfast')
        ->call('selectFood', $food->id)->call('selectServing', $serving->id)
        ->set('draft.quantity', '1')->call('saveEntry')->assertHasNoErrors();
    $entry = $owner->foodDiaryEntries()->sole();
    $entryOriginal = $entry->getAttributes();
    expect($entry->calories_kcal)->toBe('24.000');

    $action->saveExercise($actor->id, $exercise->id, SharedCatalog::Exercise->snapshot($exercise), sharedCatalogKey(), [...$exerciseDraft, 'name' => 'Corrected exercise']);
    $action->saveFood($actor->id, $food->id, SharedCatalog::Food->snapshot($food), sharedCatalogKey(), [...$foodDraft, 'name' => 'Corrected food', 'calories_kcal' => '40']);
    $action->saveServing($actor->id, $food->id, $serving->id, SharedCatalog::Serving->snapshot($serving), sharedCatalogKey(), $food->referenceBasis(), [
        ...sharedCatalogServingDraft(), 'equivalent_amount' => '300',
    ]);
    $action->changeStatus($actor->id, SharedCatalog::Exercise, $exercise->id, SharedCatalog::Exercise->snapshot($exercise->fresh()), true);
    $action->changeStatus($actor->id, SharedCatalog::Food, $food->id, SharedCatalog::Food->snapshot($food->fresh()), true);

    expect($workout->fresh()->getAttributes())->toBe($workoutOriginal)
        ->and($prescription->fresh()->getAttributes())->toBe($programOriginal)
        ->and($entry->fresh()->getAttributes())->toBe($entryOriginal);
    expect(fn () => app(StartWorkoutSession::class)($owner, (string) Str::uuid(), $day->workout_program_id, $day->id, 0))
        ->toThrow(ValidationException::class, 'Review unavailable exercises');
    $diary->assertSee('Test broth')->call('addFood', 'lunch')
        ->set('filterInput.search', 'Corrected food')->assertSee('No foods found');

    $response = $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->get(route('admin.index'))->assertOk();
    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    foreach (SharedCatalog::cases() as $catalog) {
        expect(trim($document->querySelector('[data-admin-count="'.$catalog->value.'"]')->textContent))->toBe('0');
    }
});

test('a storage failure or failed audit rolls back catalog changes and leaves the previous image', function () {
    $actor = sharedCatalogAdmin();
    $food = Food::factory()->shared()->create(['image_path' => 'foods/old.png']);
    $disk = Storage::fake('public');
    $disk->put('foods/old.png', 'original');
    $png = UploadedFile::fake()->createWithContent('test.png', file_get_contents(database_path('seeders/assets/foods/usda-sr-173944.png')));
    $action = app(ManageSharedCatalog::class);

    $failedDisk = Mockery::mock($disk);
    $failedDisk->shouldReceive('put')->once()->andReturn(false);
    Storage::set('public', $failedDisk);
    expect(fn () => $action->replaceIllustration($actor->id, $food->id, SharedCatalog::Food->snapshot($food->fresh()), $png))->toThrow(ValidationException::class);
    expect($food->fresh()->image_path)->toBe('foods/old.png');
    Storage::set('public', $disk);

    Event::listen('eloquent.creating: '.AdminAuditLog::class, fn () => throw new RuntimeException('Synthetic audit failure'));
    expect(fn () => $action->replaceIllustration($actor->id, $food->id, SharedCatalog::Food->snapshot($food->fresh()), $png))->toThrow(RuntimeException::class, 'Synthetic audit failure');
    expect(fn () => $action->saveExercise($actor->id, null, null, sharedCatalogKey(), sharedCatalogExerciseDraft()))
        ->toThrow(RuntimeException::class, 'Synthetic audit failure');
    expect($food->fresh()->image_path)->toBe('foods/old.png')->and($disk->files('foods'))->toBe(['foods/old.png']);
    $this->assertDatabaseEmpty('exercises');
    $this->assertDatabaseEmpty('exercise_muscles');
    $this->assertDatabaseEmpty('admin_audit_logs');
});

test('seed reruns preserve administrative changes, retirements and existing illustrations', function () {
    $disk = Storage::fake('public');
    $this->seed([ExerciseCatalogSeeder::class, FoodCatalogSeeder::class, FoodCatalogImageSeeder::class, FoodServingSeeder::class]);
    $this->assertDatabaseCount('exercises', 62);
    $this->assertDatabaseCount('foods', 28);
    $this->assertDatabaseCount('food_servings', 9);
    expect($disk->files('foods'))->toHaveCount(28);

    $exercise = Exercise::where('catalog_key', 'push-up')->sole();
    $exercise->forceFill(['name_km' => 'លំហាត់', 'archived_at' => now()])->save();
    $exercise->syncMuscles(['shoulders' => 'primary']);
    $food = Food::where('catalog_key', 'usda-sr-173944')->sole();
    $food->forceFill(['name_km' => 'ចេក', 'source_snapshot' => $food->sourceSnapshot(), 'image_path' => 'foods/replacement.png', 'archived_at' => now()])->save();
    $serving = FoodServing::query()->firstOrFail();
    $serving->forceFill(['source_reference' => 'Reviewed portion'])->save();
    $snapshots = [SharedCatalog::Exercise->snapshot($exercise->fresh()), SharedCatalog::Food->snapshot($food->fresh()), $serving->fresh()->snapshot()];
    $this->seed([ExerciseCatalogSeeder::class, FoodCatalogSeeder::class, FoodCatalogImageSeeder::class, FoodServingSeeder::class]);
    expect([SharedCatalog::Exercise->snapshot($exercise->fresh()), SharedCatalog::Food->snapshot($food->fresh()), $serving->fresh()->snapshot()])->toBe($snapshots);
    $this->assertDatabaseCount('exercises', 62);
    $this->assertDatabaseCount('foods', 28);
    $this->assertDatabaseCount('food_servings', 9);
});
