<?php

use App\Actions\ManageRecipe;
use App\Models\Food;
use App\Models\FoodServing;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\User;
use App\Support\RecipeNutrition;
use Illuminate\Support\Str;
use Livewire\Livewire;

function saveRecipeFixtureIngredient(Recipe $recipe, Food $food, string $quantity = '100', ?FoodServing $serving = null): RecipeIngredient
{
    app(ManageRecipe::class)->saveIngredient($recipe->user, $recipe->id, $recipe->revision, null, [
        'food_id' => $food->id, 'food_version' => $food->refresh()->snapshot(),
        'serving_id' => $serving?->id, 'serving_version' => $serving?->refresh()->snapshot(),
    ], $quantity, $serving === null ? $food->reference_unit : 'portion');

    return $recipe->refresh()->ingredients()->reorder()->latest('id')->firstOrFail();
}

test('Food Library opens a private recipe list with reactive literal search and archived filtering', function () {
    $owner = User::factory()->onboarded()->create();
    Recipe::factory()->for($owner)->create(['name' => 'Lunch 100%']);
    Recipe::factory()->for($owner)->create(['name' => 'Lunch 100x']);
    Recipe::factory()->for($owner)->create(['name' => 'Archived 100%', 'archived_at' => now()]);
    Recipe::factory()->create(['name' => 'Foreign 100%']);

    $this->actingAs($owner)->get(route('fitness.foods'))->assertOk()->assertSee(route('fitness.foods.recipes'));
    $this->get(route('fitness.foods.recipes'))->assertOk();
    Livewire::test('pages::fitness.recipes')->assertSeeText('Lunch 100%')->assertDontSeeText('Archived 100%')
        ->set('search', '100%')->assertSeeText('Lunch 100%')->assertDontSeeText(['Lunch 100x', 'Foreign 100%'])
        ->set('status', 'archived')->assertSeeText('Archived 100%')->assertDontSeeText('Lunch 100%')
        ->set('status', 'all')->assertHasErrors('status')->assertSeeText('Archived 100%')
        ->call('clearFilters')->assertHasNoErrors()->assertSeeText('Lunch 100%')->assertDontSeeText('Archived 100%');
});

test('recipes support fractional yields and the private create edit duplicate archive and restore lifecycle', function () {
    $owner = User::factory()->onboarded()->create();
    $list = Livewire::actingAs($owner)->test('pages::fitness.recipes')->call('newRecipe')
        ->set('draft.name', ' ')->set('draft.serving_yield', '0')->call('createRecipe')
        ->assertHasErrors(['draft.name', 'draft.serving_yield'])
        ->set('draft.name', '  Noodle bowl  ')->set('draft.serving_yield', '0.1234')->call('createRecipe')
        ->assertHasErrors('draft.serving_yield')
        ->set('draft.serving_yield', '2.125')->set('draft.is_yield_estimated', true)
        ->call('createRecipe')->assertHasNoErrors();
    $recipe = $owner->recipes()->sole();
    $list->assertRedirect(route('fitness.foods.recipes.show', ['recipeId' => $recipe->id]));
    expect($recipe->name)->toBe('Noodle bowl')->and($recipe->serving_yield)->toBe('2.125')
        ->and($recipe->is_yield_estimated)->toBeTrue();
    $first = saveRecipeFixtureIngredient($recipe, Food::factory()->shared()->create(), '40');
    $second = saveRecipeFixtureIngredient($recipe, Food::factory()->shared()->create(), '20');

    $page = Livewire::test('pages::fitness.recipe', ['recipeId' => $recipe->id])
        ->assertSeeText('Makes 2.125 servings')
        ->call('editDetails')->set('draft.name', 'Noodles')->set('draft.serving_yield', '3.5')->set('draft.is_yield_estimated', false)
        ->call('save')->assertHasNoErrors()->assertSeeText('Makes 3.5 servings')
        ->call('archive')->assertSeeText('Restore recipe')->assertDontSeeText('Add ingredient');
    expect($recipe->fresh()->archived_at)->not->toBeNull();
    $page->call('duplicate')->assertHasNoErrors();
    $copy = $owner->recipes()->whereKeyNot($recipe->id)->sole();
    expect($copy->archived_at)->toBeNull()->and($copy->serving_yield)->toBe('3.500')
        ->and($copy->is_yield_estimated)->toBeFalse()
        ->and($copy->ingredients->pluck('food_snapshot')->all())->toBe([$first->food_snapshot, $second->food_snapshot]);

    Livewire::test('pages::fitness.recipe', ['recipeId' => $recipe->id])->call('restore')->assertSeeText('Add ingredient');
    expect($recipe->fresh()->archived_at)->toBeNull()->and($owner->foodDiaryEntries()->count())->toBe(0);
});

test('ingredients use the existing picker, preserve order through both reorder actions and compact positions after removal', function () {
    $owner = User::factory()->onboarded()->create();
    $recipe = Recipe::factory()->for($owner)->create();
    $first = saveRecipeFixtureIngredient($recipe, Food::factory()->shared()->create(), '20');
    $second = saveRecipeFixtureIngredient($recipe, Food::factory()->shared()->create(), '30');
    $rice = Food::factory()->shared()->create(['name' => 'Named rice']);
    $bowl = FoodServing::factory()->for($rice)->for($owner)->create([
        'name' => 'Small bowl', 'measure_amount' => '150', 'measure_unit' => 'ml', 'equivalent_amount' => '90',
    ]);
    $page = Livewire::actingAs($owner)->test('pages::fitness.recipe', ['recipeId' => $recipe->id])
        ->call('addItem')->set('filterInput.search', 'Named rice')->assertSeeText('Named rice')
        ->call('selectFood', $rice->id)->call('selectServing', $bowl->id)
        ->set('quantityUnit', 'g')->call('save')->assertHasErrors('draft.quantity')
        ->set('quantityUnit', 'ml')->set('draft.quantity', '65.125')
        ->assertSeeText('Equivalent to 39.075 g')->call('save')->assertHasNoErrors();
    $added = $recipe->ingredients()->where('food_id', $rice->id)->sole();
    expect($added->quantity)->toBe('65.125')->and($added->food_serving_id)->toBe($bowl->id);

    $page->call('moveItem', $added->id, 'up')->call('sortItem', $first->id, 2)->assertHasNoErrors();
    expect($recipe->ingredients()->pluck('id')->all())->toBe([$added->id, $second->id, $first->id]);
    $page->call('editItem', $added->id)->set('draft.quantity', '30')->call('save')->assertHasNoErrors()
        ->call('removeItem', $second->id)->assertHasNoErrors();
    expect($recipe->ingredients()->pluck('position')->all())->toBe([1, 2])
        ->and($added->fresh()->quantity)->toBe('30.000')
        ->and($added->fresh()->equivalent_amount)->toBe('18.000000');
});

test('batch and fractional serving totals round only after exact aggregation and preserve nutrient completeness', function () {
    $owner = User::factory()->onboarded()->create();
    $recipe = Recipe::factory()->for($owner)->create(['serving_yield' => '0.5', 'is_yield_estimated' => true]);
    $foods = Food::factory()->shared()->state([
        'reference_amount' => '3', 'calories_kcal' => '1', 'fat_g' => '0',
        'carbohydrates_g' => null, 'is_estimated' => false,
    ]);
    $first = saveRecipeFixtureIngredient($recipe, $foods->create(), '0.001');
    $second = saveRecipeFixtureIngredient($recipe, $foods->create(['protein_g' => '3']), '0.001');
    expect($first->calories_kcal)->toBe('0.000')->and($second->calories_kcal)->toBe('0.000');
    $totals = RecipeNutrition::totals($recipe);
    expect($totals['batch']['calories_kcal'])->toBe(['amount' => '0.001', 'incomplete' => false])
        ->and($totals['serving']['calories_kcal'])->toBe(['amount' => '0.001', 'incomplete' => false])
        ->and($totals['serving']['protein_g'])->toBe(['amount' => '0.002', 'incomplete' => true])
        ->and($totals['batch']['fat_g'])->toBe(['amount' => '0.000', 'incomplete' => false])
        ->and($totals['serving']['carbohydrates_g'])->toBe(['amount' => null, 'incomplete' => true])
        ->and($totals['batchEstimated'])->toBeFalse()->and($totals['servingEstimated'])->toBeTrue();

    Livewire::actingAs($owner)->test('pages::fitness.recipe', ['recipeId' => $recipe->id])
        ->assertSeeText(['Full batch', 'Per serving', '0.001 kcal', 'Known subtotal · incomplete', 'Unknown', 'Estimated yield']);
});

test('ingredients retain snapshots until explicit review or repair and reject sources changed during review', function () {
    $owner = User::factory()->onboarded()->create();
    $recipe = Recipe::factory()->for($owner)->create();
    $food = Food::factory()->for($owner)->create(['calories_kcal' => '100', 'is_estimated' => false]);
    $serving = FoodServing::factory()->for($food)->for($owner)->create(['equivalent_amount' => '90']);
    $item = saveRecipeFixtureIngredient($recipe, $food, '0.5', $serving);
    expect(RecipeNutrition::totals($recipe)['batchEstimated'])->toBeTrue();
    $serving->forceFill(['equivalent_amount' => '100'])->save();
    $page = Livewire::actingAs($owner)->test('pages::fitness.recipe', ['recipeId' => $recipe->id])
        ->assertSeeText(['Source changed', '45 kcal'])->call('editItem', $item->id)->call('reviewSources')
        ->assertSeeText('50 kcal');

    $food->forceFill(['calories_kcal' => '120'])->save();
    $page->call('save')->assertHasErrors('entry');
    expect($item->fresh()->food_snapshot)->toBe($item->food_snapshot);
    $page->call('reviewSources')->call('save')->assertHasNoErrors()->assertSeeText('60 kcal');
    expect($item->fresh()->equivalent_amount)->toBe('50.000000');

    $food->delete();
    $page->call('$refresh')->assertSeeText(['Source unavailable', '60 kcal'])
        ->call('editItem', $item->id)->set('draft.quantity', '0.25')->call('save')->assertHasNoErrors()->assertSeeText('30 kcal');
    expect($item->fresh()->food_id)->toBeNull()->and($item->fresh()->food_serving_id)->toBeNull();
    $replacement = Food::factory()->shared()->create(['calories_kcal' => '200', 'is_estimated' => false]);
    $page->call('editItem', $item->id)->call('chooseAnotherFood')->call('selectFood', $replacement->id)
        ->set('draft.quantity', '40')->call('save')->assertHasNoErrors()->assertSeeText('80 kcal')->assertDontSeeText('Source unavailable');
    expect($item->fresh()->food_id)->toBe($replacement->id)->and($item->fresh()->serving_snapshot)->toBeNull();
});

test('recipes and ingredient mutations require ownership and reject stale revisions and switched accounts', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $recipe = Recipe::factory()->for($owner)->create();
    $foreign = Recipe::factory()->for($other)->create();
    $secret = Food::factory()->for($other)->create();
    $foreignItem = saveRecipeFixtureIngredient($foreign, $secret);
    $route = route('fitness.foods.recipes.show', ['recipeId' => $recipe->id]);
    $this->get($route)->assertRedirect(route('login'));
    $this->actingAs($other)->get($route)->assertNotFound();

    Livewire::actingAs($owner)->test('pages::fitness.recipe', ['recipeId' => $recipe->id])
        ->call('editItem', $foreignItem->id)->assertStatus(404);
    Livewire::test('pages::fitness.recipe', ['recipeId' => $recipe->id])
        ->call('addItem')->call('selectFood', $secret->id)->assertStatus(404);
    $stale = Livewire::test('pages::fitness.recipe', ['recipeId' => $recipe->id])->call('editDetails')->set('draft.name', 'Stale edit');
    $recipe->forceFill(['name' => 'Saved elsewhere', 'revision' => $recipe->revision + 1])->save();
    $stale->call('save')->assertHasErrors('recipe')->assertSeeText('Reload recipe');
    expect($recipe->fresh()->name)->toBe('Saved elsewhere');

    Livewire::actingAs($other);
    $stale->call('reloadRecipe')->assertForbidden();
    $this->assertModelExists($foreignItem);
});

test('recipes export private yields and ingredients with readable shared references and cascade on account deletion', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $recipe = Recipe::factory()->for($owner)->create(['serving_yield' => '1.75', 'is_yield_estimated' => true, 'archived_at' => null]);
    $foreign = Recipe::factory()->for($other)->create(['name' => 'Foreign recipe name']);
    $food = Food::factory()->shared()->create();
    $serving = FoodServing::factory()->for($food)->create();
    $ingredient = saveRecipeFixtureIngredient($recipe, $food, '0.5', $serving);
    $foreignIngredient = saveRecipeFixtureIngredient($foreign, $food);
    $deletedFood = Food::factory()->for($owner)->create(['name' => 'Saved recipe food']);
    $preserved = saveRecipeFixtureIngredient($recipe, $deletedFood);
    $deletedFood->delete();
    $secretFood = Food::factory()->for($other)->create(['name' => 'Foreign recipe food']);
    $redacted = saveRecipeFixtureIngredient($recipe, $food, '1', $serving);
    $redacted->forceFill(['food_id' => null, 'food_snapshot' => [...$redacted->food_snapshot, 'id' => $secretFood->id, 'name' => $secretFood->name]])->save();
    $recipe->forceFill(['archived_at' => now()])->save();

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $download = $this->post(route('account-data.export'))->assertDownload()->streamedContent();
    $sections = json_decode($download, true, flags: JSON_THROW_ON_ERROR)['sections'];
    $nutrition = $sections['nutrition'];
    expect(array_column($nutrition['recipes'], 'id'))->toBe([$recipe->id])
        ->and($nutrition['recipes'][0]['serving_yield'])->toBe('1.750')->and($nutrition['recipes'][0]['is_yield_estimated'])->toBeTrue()
        ->and(array_column($nutrition['recipe_ingredients'], 'id'))->toBe([$ingredient->id, $preserved->id, $redacted->id])
        ->and($nutrition['recipe_ingredients'][1]['food_snapshot']['name'])->toBe('Saved recipe food')
        ->and($nutrition['recipe_ingredients'][2]['food_snapshot'])->toBeNull()
        ->and($nutrition['recipe_ingredients'][2]['serving_snapshot'])->toBeNull()
        ->and($sections['current_shared_references']['foods'][0]['id'])->toBe($food->id)
        ->and($sections['current_shared_references']['servings'][0]['id'])->toBe($serving->id)
        ->and($download)->not->toContain('Foreign recipe name', 'Foreign recipe food');

    $this->post(route('account-data.delete'), ['password' => 'password', 'acknowledge' => '1'])->assertStatus(303);
    $this->assertModelMissing($recipe);
    $this->assertModelMissing($ingredient);
    $this->assertModelMissing($preserved);
    $this->assertModelExists($foreignIngredient);
    $this->assertModelExists($food);
});

test('create and duplicate retries are idempotent and recipe UI is localized in Khmer', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $action = app(ManageRecipe::class);
    $token = (string) Str::uuid();
    $draft = ['name' => 'Owner recipe', 'serving_yield' => '2'];
    $recipe = $action->create($owner, $draft, $token);
    expect($action->create($owner, [], $token)->id)->toBe($recipe->id);

    $token = (string) Str::uuid();
    $copy = $action->duplicate($owner, $recipe->id, $recipe->revision, $token);
    expect($action->duplicate($owner, $recipe->id, $recipe->revision, $token)->id)->toBe($copy->id)
        ->and($owner->recipes()->count())->toBe(2);
    $this->actingAs($owner)->get(route('fitness.foods.recipes'))->assertOk()
        ->assertSeeText(['រូបមន្តអាហារ', 'Owner recipe']);
    $this->get(route('fitness.foods.recipes.show', ['recipeId' => $recipe->id]))->assertOk()
        ->assertSeeText(['Owner recipe', 'បន្ថែមគ្រឿងផ្សំ']);
});
