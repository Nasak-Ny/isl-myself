<?php

use App\Models\Food;
use App\Models\FoodServing;
use App\Models\User;
use Database\Seeders\FoodCatalogSeeder;
use Database\Seeders\FoodServingSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Livewire;

test('food details lead to a localized calculator that previews nutrition without saving', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->shared()->create(['name' => 'Brown rice', 'fat_g' => '0']);
    $serving = FoodServing::factory()->for($food)->create([
        'name' => 'Measured bowl', 'name_km' => 'ចានវាស់', 'equivalent_amount' => '250', 'measure_amount' => '200', 'measure_unit' => 'ml',
        'source_reference' => 'Fixture portion reference',
    ]);

    Livewire::actingAs($owner)->test('pages::fitness.foods')->call('showDetails', $food->id)
        ->assertSeeHtml(route('fitness.foods.servings', $food))->assertSee('Servings and nutrition');

    Livewire::test('pages::fitness.food-servings', ['food' => $food->id])->assertSee(['Brown rice', '130 kcal', 'Unknown', '0 g'])
        ->call('useServing', $serving->id)->set('quantity', '0.5')->assertSet('quantityUnit', 'portion')
        ->assertSee(['Equivalent to 125 g', '162.5 kcal', 'Fixture portion reference', 'Estimated'])
        ->set('quantityUnit', 'ml')->set('quantity', '100')
        ->assertSee(['Equivalent to 125 g', '162.5 kcal'])
        ->set('quantity', '-1')->assertDontSee('162.5 kcal')
        ->call('useReference')->assertSee(['Equivalent to 100 g', '130 kcal']);
    $this->assertDatabaseCount('food_servings', 1);

    $owner->forceFill(['locale' => 'km'])->save();
    $this->actingAs($owner)->get(route('fitness.foods.servings', $food))
        ->assertOk()->assertSee(['ចំណែកអាហារ និងអាហារូបត្ថម្ភ', 'ចានវាស់']);
});

test('a personal serving can be created and edited without altering its food or copying servings when duplicating the food', function () {
    $owner = User::factory()->onboarded()->create();
    $shared = Food::factory()->shared()->create();
    $original = $shared->fresh()->getAttributes();

    Livewire::actingAs($owner)->test('pages::fitness.food-servings', ['food' => $shared->id])
        ->call('newServing')->set('draft.name', '  My bowl  ')->set('draft.equivalent_amount', '225.125')
        ->call('saveServing')->assertHasNoErrors()->assertSee('My bowl');
    $personal = $owner->foodServings()->sole();
    expect($personal->only(['name', 'food_id', 'catalog_key', 'equivalent_amount', 'reference_unit']))->toBe([
        'name' => 'My bowl', 'food_id' => $shared->id, 'catalog_key' => null, 'equivalent_amount' => '225.125', 'reference_unit' => 'g',
    ]);

    Livewire::test('pages::fitness.food-servings', ['food' => $shared->id])
        ->call('editServing', $personal->id)->set('draft.equivalent_amount', '200')->set('draft.is_estimated', false)
        ->call('saveServing')->assertHasNoErrors();
    expect($personal->fresh()->equivalent_amount)->toBe('200.000')
        ->and($shared->fresh()->getAttributes())->toBe($original);

    Livewire::test('pages::fitness.foods')->call('duplicateFood', $shared->id)->assertHasNoErrors();
    $copy = $owner->foods()->sole();
    expect($copy->servings()->exists())->toBeFalse();
    Livewire::test('pages::fitness.food-servings', ['food' => $copy->id])
        ->call('newServing')->set('draft.name', 'My bowl')->set('draft.equivalent_amount', '50')
        ->call('saveServing')->assertHasNoErrors();
    expect($copy->servings()->sole()->user_id)->toBe($owner->id);
});

test('normalized serving names are unique per food and owner until archived, with conflict protection on restore', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $food = Food::factory()->shared()->create();
    FoodServing::factory()->for($food)->create(['name' => 'My bowl']);
    FoodServing::factory()->for($food)->for($other)->create(['name' => 'My bowl']);
    $serving = FoodServing::factory()->for($food)->for($owner)->create(['name' => 'My bowl']);

    $page = Livewire::actingAs($owner)->test('pages::fitness.food-servings', ['food' => $food->id]);
    $page->call('newServing')->set('draft.name', ' my   BOWL ')->set('draft.equivalent_amount', '125')
        ->call('saveServing')->assertHasErrors('draft.name')->call('closeForm')
        ->call('useServing', $serving->id)->call('confirmArchive', $serving->id)->call('archiveServing')
        ->assertHasNoErrors()->assertSet('selectedServingId', null);
    $page->call('newServing')->set('draft.name', 'my bowl')->set('draft.equivalent_amount', '125')
        ->call('saveServing')->assertHasNoErrors();
    $replacement = $owner->foodServings()->whereNull('archived_at')->sole();
    $page->call('toggleArchived')->call('restoreServing', $serving->id)->assertHasErrors('serving')
        ->call('toggleArchived')->call('confirmArchive', $replacement->id)->call('archiveServing')
        ->call('toggleArchived')->call('restoreServing', $serving->id)->assertHasNoErrors();
    expect($serving->fresh()->archived_at)->toBeNull();
    expect(fn () => FoodServing::factory()->for($food)->for($owner)->create(['name' => 'my bowl']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('the serving editor rejects invalid measurements and tampered ownership', function (array $input, string $key) {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->shared()->create();

    $page = Livewire::actingAs($owner)->test('pages::fitness.food-servings', ['food' => $food->id])->call('newServing');
    $page->set('draft', array_replace(['name' => 'My bowl', 'equivalent_amount' => '150', 'is_estimated' => true], $input))
        ->call('saveServing')->assertHasErrors($key);
    $this->assertDatabaseCount('food_servings', 0);
})->with([
    'unsupported precision' => [['equivalent_amount' => '0.0001'], 'draft.equivalent_amount'],
    'partially defined equivalent' => [['measure_unit' => 'ml'], 'draft.measure_amount'],
    'partially defined unit' => [['measure_amount' => '20'], 'draft.measure_unit'],
    'same-dimension mapping' => [['measure_unit' => 'g', 'measure_amount' => '20'], 'draft.measure_unit'],
    'protected fields' => [['user_id' => 42, 'food_id' => 51, 'catalog_key' => 'seeded'], 'draft'],
]);

test('a changed nutrition dimension blocks calculations and stale writes until the private serving is corrected and reviewed', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->for($owner)->create();
    $serving = FoodServing::factory()->for($food)->for($owner)->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.food-servings', ['food' => $food->id])
        ->call('useServing', $serving->id)->assertSee('260 kcal')
        ->call('editServing', $serving->id);
    $food->update(['reference_unit' => 'ml']);

    $page->call('saveServing')->assertHasErrors('serving')->assertDontSee('260 kcal')
        ->call('editServing', $serving->id)->assertSet('draft.equivalent_amount', null)
        ->set('draft.equivalent_amount', '250')->call('saveServing')->assertHasErrors('draft.reviewed')
        ->set('draft.reviewed', true)->call('saveServing')->assertHasNoErrors()
        ->assertSee(['Equivalent to 250 ml', '325 kcal']);
    expect($serving->fresh()->reference_unit)->toBe('ml');
});

test('an archived personal food remains readable while serving mutations and stale edits are blocked', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->for($owner)->create();
    $serving = FoodServing::factory()->for($food)->for($owner)->create(['name' => 'Old measure']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.food-servings', ['food' => $food->id])
        ->call('editServing', $serving->id);
    $serving->update(['source_reference' => 'Saved elsewhere']);
    $page->set('draft.name', 'Stale measure')->call('saveServing')->assertHasErrors('serving');
    $page->call('confirmArchive', $serving->id);
    $serving->update(['equivalent_amount' => '250']);
    $page->call('archiveServing')->assertHasErrors('serving');
    $page->call('newServing')->set('draft.name', 'New measure')->set('draft.equivalent_amount', '50');
    $food->forceFill(['archived_at' => now()])->save();

    $this->actingAs($owner)->get(route('fitness.foods.servings', $food))->assertOk()
        ->assertSee(['Old measure', 'Restore this food to manage its servings.'])->assertDontSee('New serving');
    $page->call('saveServing')->assertForbidden();
    expect($food->servings()->sole()->name)->toBe('Old measure');
    expect($serving->fresh()->archived_at)->toBeNull();
});

test('shared and private servings cannot be mutated or selected outside their ownership and food scope', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $shared = Food::factory()->shared()->create();
    $otherFood = Food::factory()->shared()->create();
    $privateFood = Food::factory()->for($other)->create();
    $sharedServing = FoodServing::factory()->for($shared)->create(['name' => 'Shared serving name']);
    $privateServing = FoodServing::factory()->for($shared)->for($other)->create(['name' => 'Hidden serving name']);
    $offPageServing = FoodServing::factory()->for($otherFood)->create(['name' => 'Unrelated serving name']);

    $this->actingAs($owner)->get(route('fitness.foods.servings', $privateFood))->assertNotFound();
    Livewire::actingAs($owner);
    $page = fn () => Livewire::test('pages::fitness.food-servings', ['food' => $shared->id]);
    $page()->assertSee($sharedServing->name)->assertDontSee([$privateServing->name, $offPageServing->name]);
    $page()->call('useServing', $privateServing->id)->assertNotFound();
    $page()->call('useServing', $offPageServing->id)->assertNotFound();
    $page()->call('editServing', $sharedServing->id)->assertNotFound();
    $page()->call('confirmArchive', $privateServing->id)->assertNotFound();
    $page()->call('restoreServing', $sharedServing->id)->assertNotFound();

    $stale = Livewire::actingAs($other)->test('pages::fitness.food-servings', ['food' => $shared->id])->call('editServing', $privateServing->id);
    Livewire::actingAs($owner);
    $stale->call('saveServing')->assertForbidden();
    expect($privateServing->fresh()->archived_at)->toBeNull()
        ->and($sharedServing->fresh()->user_id)->toBeNull();
});

test('serving routes preserve the Food Library access rules', function () {
    $food = Food::factory()->shared()->create();
    $route = route('fitness.foods.servings', $food);
    $this->get($route)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($route)->assertRedirect(route('onboarding.index'));
    $unverified = User::factory()->onboarded()->unverified()->create();
    $this->actingAs($unverified)->get($route)->assertRedirect(route('verification.notice'));
    app()->detectEnvironment(fn () => 'local');
    $this->get($route)->assertOk();
});

test('verified starter servings seed idempotently and personal servings cascade on account deletion', function () {
    $owner = User::factory()->onboarded()->create();
    app(FoodCatalogSeeder::class)->run();
    $rice = Food::query()->where('catalog_key', 'usda-sr-169757')->sole();
    $personal = FoodServing::factory()->for($rice)->for($owner)->create(['name' => 'USDA cup', 'equivalent_amount' => '180']);
    app(FoodServingSeeder::class)->run();
    $shared = $rice->servings()->whereNull('user_id')->sole();
    expect($shared->equivalent_amount)->toBe('158.000')
        ->and($shared->measure_unit)->toBeNull()
        ->and($shared->source_reference)->toEndWith('FDC ID 169757, portion ID 85462')
        ->and($shared->is_estimated)->toBeTrue();

    app(FoodServingSeeder::class)->run();
    expect($personal->fresh()->equivalent_amount)->toBe('180.000')
        ->and($rice->servings()->whereNull('user_id')->sole()->id)->toBe($shared->id);
    $this->assertDatabaseCount('food_servings', 10);
    $owner->delete();
    $this->assertModelMissing($personal);
    $this->assertModelExists($shared);
    $this->assertDatabaseCount('food_servings', 9);
});
