<?php

use App\Actions\ManageFoodDiaryEntry;
use App\Actions\ManageMealTemplate;
use App\Actions\ManageRecipe;
use App\Models\Food;
use App\Models\FoodDiaryEntry;
use App\Models\FoodServing;
use App\Models\NutritionTarget;
use App\Models\Recipe;
use App\Models\User;
use App\Support\FoodDiaryTotals;
use App\Support\NutritionAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function recipeDiaryFixture(User $owner, array $recipeValues = []): Recipe
{
    $recipe = Recipe::factory()->for($owner)->create($recipeValues);
    $foods = Food::factory()->shared()->state([
        'reference_amount' => '3', 'calories_kcal' => '1', 'fat_g' => '0', 'is_estimated' => false,
    ]);
    $first = $foods->create(['name' => 'Saved rice']);
    $second = $foods->create(['name' => 'Saved beans', 'protein_g' => '3']);
    foreach ([$first, $second] as $food) {
        $serving = $food === $first ? FoodServing::factory()->for($food)->for($owner)->create([
            'name' => 'Measuring cup', 'reference_amount' => '3', 'equivalent_amount' => '1', 'is_estimated' => false,
        ]) : null;
        $recipe->revision = app(ManageRecipe::class)->saveIngredient($owner, $recipe->id, $recipe->revision, null, [
            'food_id' => $food->id, 'food_version' => $food->refresh()->snapshot(),
            'serving_id' => $serving?->id, 'serving_version' => $serving?->refresh()->snapshot(),
        ], '0.001', $serving === null ? 'g' : 'portion');
    }

    return $recipe->refresh();
}

function logRecipeDiaryFixture(Recipe $recipe, string $quantity = '1', ?string $token = null): FoodDiaryEntry
{
    $owner = $recipe->user;

    return app(ManageFoodDiaryEntry::class)->createRecipe(
        $owner, $owner->preferences->localDate()->toDateString(), $token ?? (string) Str::uuid(),
        $recipe->id, $recipe->revision, ['quantity' => $quantity, 'meal_type' => 'lunch', 'notes' => 'Saved recipe note'],
    );
}

test('the diary picker finds active private recipes and logs one exact recipe row with mixed-meal nutrition', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $date = $owner->preferences->localDate()->toDateString();
    $recipe = recipeDiaryFixture($owner, ['name' => 'Lunch 100%', 'serving_yield' => '0.5', 'is_yield_estimated' => true]);
    Recipe::factory()->for($owner)->create(['name' => 'Old 100%', 'archived_at' => now()]);
    Recipe::factory()->for($owner)->create(['name' => 'Lunch 100x']);
    Recipe::factory()->create(['name' => 'Foreign 100%']);
    $ordinary = FoodDiaryEntry::factory()->for($owner)->create([
        'diary_date' => $date, 'meal_type' => 'lunch', 'calories_kcal' => '100', 'protein_g' => '2',
        'carbohydrates_g' => '0', 'fat_g' => '0', 'is_estimated' => false,
    ]);
    NutritionTarget::factory()->for($owner)->create(['effective_from' => $date, 'calories_kcal' => '200', 'protein_g' => '40']);

    Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('addFood', 'lunch')
        ->assertSeeText(['Foods', 'Recipes'])->set('pickerTab', 'recipe')->set('recipeSearch', '100%')
        ->assertSeeText('Lunch 100%')->assertDontSeeText(['Lunch 100x', 'Old 100%', 'Foreign 100%'])
        ->call('selectRecipe', $recipe->id)->assertSeeText(['Log to Lunch on 10/12/2026', 'Log recipe'])
        ->set('draft.quantity', '1.5')->assertSeeText(['0.002 kcal', 'Known subtotal · incomplete', 'Unknown', 'Estimated'])
        ->call('saveEntry')->assertHasNoErrors()->assertSet('recipeSelection', null)->assertSeeText('100.002 kcal');

    $entry = $owner->foodDiaryEntries()->where('entry_type', FoodDiaryEntry::RECIPE)->sole();
    expect($owner->foodDiaryEntries()->count())->toBe(2)->and($ordinary->fresh()->entry_type)->toBe(FoodDiaryEntry::FOOD)
        ->and($entry->recipe_id)->toBe($recipe->id)->and($entry->quantity)->toBe('1.500')
        ->and($entry->quantity_unit)->toBe('serving')->and($entry->equivalent_amount)->toBeNull()
        ->and($entry->food_snapshot)->toBeNull()->and($entry->is_estimated)->toBeTrue()
        ->and($entry->calories_kcal)->toBe('0.002')->and($entry->protein_g)->toBe('0.003')
        ->and($entry->incomplete_nutrients['protein_g'])->toBeTrue()->and($entry->carbohydrates_g)->toBeNull()
        ->and($entry->fat_g)->toBe('0.000');

    $totals = FoodDiaryTotals::forDay($owner->foodDiaryEntries()->getQuery()->where('diary_date', $date))['day'];
    expect($totals['nutrients']['protein_g'])->toBe(['amount' => '2.003', 'incomplete' => true]);
    $day = CarbonImmutable::parse($date);
    $report = NutritionAnalytics::report($owner, ['start' => $day, 'end' => $day]);
    expect($report['days'][$date]['totals'])->toBe($totals)
        ->and($report['averages']['protein_g']['current']['average'])->toBeNull();
    foreach (['dashboard', 'fitness.index'] as $route) {
        $response = $this->actingAs($owner)->get(route($route))->assertOk()->assertSeeText('100.002 kcal');
        expect($response['fitness']['foodDiary']['totals'])->toBe($totals);
    }
});

test('recipe details and food history corrections survive recipe changes and deletion', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $recipe = recipeDiaryFixture($owner, ['name' => 'Original stew', 'serving_yield' => '0.5']);
    $entry = logRecipeDiaryFixture($recipe, '1');
    $snapshot = $entry->recipe_snapshot;

    Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('showDetails', $entry->id)
        ->assertSeeText(['Saved recipe', 'Original stew', 'Measuring cup', 'Makes 0.5 servings', 'Saved recipe note']);

    $recipe->forceFill(['name' => 'Changed stew', 'serving_yield' => '2', 'archived_at' => now()])->save();
    $recipe->ingredients()->firstOrFail()->food->delete();
    $recipe->delete();
    expect($entry->fresh()->recipe_id)->toBeNull()->and($entry->fresh()->recipe_snapshot)->toBe($snapshot);

    $history = Livewire::test('pages::fitness.food-history')->set('filterInput.search', 'Original stew')
        ->assertSeeText('Original stew')->assertDontSeeText('Changed stew')
        ->call('showDetails', $entry->id)->assertSeeText(['Saved rice', 'Makes 0.5 servings'])->call('closeDetails')
        ->call('editEntry', $entry->id)->set('draft.quantity', '0.375')
        ->set('draft.diary_date', '2026-12-09')->set('draft.meal_type', 'dinner')
        ->call('saveEntry')->assertHasNoErrors()->assertSeeText('0.001 kcal');
    $entry->refresh();
    expect($entry->recipe_snapshot)->toBe($snapshot)->and($entry->quantity)->toBe('0.375')
        ->and($entry->calories_kcal)->toBe('0.001')->and($entry->protein_g)->toBe('0.001')
        ->and($entry->meal_type)->toBe('dinner')->and($entry->diary_date->toDateString())->toBe('2026-12-09');

    $history->call('confirmRemoval', $entry->id)->call('removeEntry')->assertHasNoErrors()->assertDontSeeText('Original stew');
    $this->assertModelMissing($entry);
});

test('recipe logging rechecks ingredients and revision and requires review before writing', function () {
    $owner = User::factory()->onboarded()->create();
    $recipe = recipeDiaryFixture($owner);
    $ingredient = $recipe->ingredients()->firstOrFail();
    $food = $ingredient->food;
    $serving = $ingredient->serving;
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('addFood', 'lunch')
        ->set('pickerTab', 'recipe')->call('selectRecipe', $recipe->id);

    $serving->forceFill(['equivalent_amount' => '2'])->save();
    $page->call('saveEntry')->assertHasErrors('entry')->assertSeeText('Review recipe');
    expect($owner->foodDiaryEntries()->count())->toBe(0);
    $serving->forceFill(['archived_at' => now()])->save();
    $page->call('saveEntry')->assertHasErrors('entry');
    $serving->forceFill(['archived_at' => null])->save();
    app(ManageRecipe::class)->saveIngredient($owner, $recipe->id, $recipe->revision, $ingredient->id, [
        'food_id' => $food->id, 'food_version' => $food->refresh()->snapshot(),
        'serving_id' => $serving->id, 'serving_version' => $serving->refresh()->snapshot(),
    ], '0.001', 'portion');

    $page->call('saveEntry')->assertHasErrors('entry')->assertSeeText('This recipe changed. Reopen the preview before logging.')
        ->call('backToRecipePicker')->call('selectRecipe', $recipe->id)
        ->call('saveEntry')->assertHasNoErrors();
    expect($owner->foodDiaryEntries()->sole()->recipe_snapshot['ingredients'][0]['serving']['equivalent_amount'])->toBe('2.000');
});

test('recipe retries reuse the original row and invalid or excessive quantities leave the diary unchanged', function () {
    $owner = User::factory()->onboarded()->create();
    $recipe = recipeDiaryFixture($owner);
    $token = (string) Str::uuid();
    expect(fn () => logRecipeDiaryFixture($recipe, '0.0001', $token))->toThrow(ValidationException::class);
    expect($owner->foodDiaryEntries()->count())->toBe(0);
    $entry = logRecipeDiaryFixture($recipe, '2.75', $token);
    $recipe->forceFill(['archived_at' => now()])->save();
    expect(logRecipeDiaryFixture($recipe, '3', $token)->id)->toBe($entry->id)
        ->and($owner->foodDiaryEntries()->count())->toBe(1);
    expect(fn () => logRecipeDiaryFixture($recipe))->toThrow(ValidationException::class);

    $large = Recipe::factory()->for($owner)->create(['serving_yield' => '0.001']);
    $food = Food::factory()->shared()->create(['reference_amount' => '1', 'calories_kcal' => '99999.999']);
    $large->revision = app(ManageRecipe::class)->saveIngredient($owner, $large->id, $large->revision, null, [
        'food_id' => $food->id, 'food_version' => $food->refresh()->snapshot(), 'serving_id' => null, 'serving_version' => null,
    ], '10000', 'g');
    expect(fn () => logRecipeDiaryFixture($large, '10000'))->toThrow(ValidationException::class);
    expect($owner->foodDiaryEntries()->count())->toBe(1);
});

test('private recipes and diary entries reject unrelated accounts and switched sessions', function () {
    $other = User::factory()->onboarded()->create();
    $owner = User::factory()->onboarded()->create();
    $recipe = recipeDiaryFixture($owner, ['name' => 'Owner private recipe']);
    $entry = logRecipeDiaryFixture($recipe);
    $date = $owner->preferences->localDate()->toDateString();
    Livewire::actingAs($other)->test('pages::fitness.nutrition')->call('addFood', 'lunch')
        ->set('pickerTab', 'recipe')->assertDontSeeText('Owner private recipe')
        ->call('selectRecipe', $recipe->id)->assertStatus(404);
    expect(fn () => app(ManageFoodDiaryEntry::class)->createRecipe(
        $other, $date, (string) Str::uuid(), $recipe->id, $recipe->revision, ['quantity' => '1', 'meal_type' => 'lunch'],
    ))->toThrow(ModelNotFoundException::class);

    Livewire::test('pages::fitness.food-history')->call('showDetails', $entry->id)->assertStatus(404);
    $stale = Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('addFood', 'lunch')
        ->set('pickerTab', 'recipe')->call('selectRecipe', $recipe->id);
    Livewire::actingAs($other);
    $stale->call('saveEntry')->assertForbidden();
    expect($other->foodDiaryEntries()->count())->toBe(0);
});

test('meal template capture includes only explicitly selected ordinary entries from a mixed meal', function () {
    $owner = User::factory()->onboarded()->create();
    $recipe = recipeDiaryFixture($owner, ['name' => 'Keep whole in diary']);
    $entry = logRecipeDiaryFixture($recipe);
    $date = $entry->diary_date->toDateString();
    Livewire::actingAs($owner)->test('pages::fitness.nutrition')->assertDontSeeText('Save as template');

    $food = Food::factory()->shared()->create(['name' => 'Ordinary bread']);
    $ordinary = FoodDiaryEntry::factory()->for($owner)->for($food)->create(['diary_date' => $date, 'meal_type' => 'lunch']);
    Livewire::test('pages::fitness.nutrition')->call('openTemplateCapture', 'lunch')
        ->call('setTemplateEntry', $entry->id, $entry->snapshot(), true)->assertStatus(404);
    expect(fn () => app(ManageMealTemplate::class)->captureMeal(
        $owner, $date, 'lunch', 'Invalid template', (string) Str::uuid(), [$entry->id => $entry->snapshot()],
    ))->toThrow(ValidationException::class);

    Livewire::test('pages::fitness.nutrition')->call('openTemplateCapture', 'lunch')
        ->set('draft.name', 'Bread only')->call('setTemplateEntry', $ordinary->id, $ordinary->snapshot(), true)
        ->call('saveMealTemplate')->assertHasNoErrors();
    expect($owner->mealTemplates()->sole()->items()->sole()->food_snapshot['name'])->toBe('Ordinary bread')
        ->and($owner->foodDiaryEntries()->count())->toBe(2);
});

test('exports preserve historical recipe calculations and deleting the account removes logged recipes', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $recipe = recipeDiaryFixture($owner, ['name' => 'Exported recipe', 'serving_yield' => '1.25']);
    $entry = logRecipeDiaryFixture($recipe);
    $recipe->delete();
    $foreign = logRecipeDiaryFixture(recipeDiaryFixture($other, ['name' => 'Foreign logged recipe']));

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $download = $this->post(route('account-data.export'))->assertDownload()->streamedContent();
    $rows = json_decode($download, true, flags: JSON_THROW_ON_ERROR)['sections']['nutrition']['diary_entries'];
    expect(array_column($rows, 'id'))->toBe([$entry->id])->and($rows[0]['entry_type'])->toBe('recipe')
        ->and($rows[0]['recipe_id'])->toBeNull()->and($rows[0]['food_snapshot'])->toBeNull()
        ->and($rows[0]['recipe_snapshot']['serving_yield'])->toBe('1.250')
        ->and($rows[0]['recipe_snapshot']['ingredients'][0]['serving']['name'])->toBe('Measuring cup')
        ->and($rows[0]['recipe_snapshot']['ingredients'][0]['nutrients']['protein_g'])->toBeNull()
        ->and($rows[0]['incomplete_nutrients']['protein_g'])->toBeTrue()
        ->and($download)->not->toContain('Foreign logged recipe');

    $this->post(route('account-data.delete'), ['password' => 'password', 'acknowledge' => '1'])->assertStatus(303);
    $this->assertModelMissing($entry);
    $this->assertModelExists($foreign);
});
