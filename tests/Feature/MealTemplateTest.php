<?php

use App\Actions\ManageMealTemplate;
use App\Models\Food;
use App\Models\FoodServing;
use App\Models\MealTemplate;
use App\Models\MealTemplateItem;
use App\Models\User;
use App\Support\FoodDiaryTotals;
use Illuminate\Support\Str;
use Livewire\Livewire;

function templateSource(Food $food, ?FoodServing $serving = null): array
{
    return [
        'food_id' => $food->id, 'food_version' => $food->refresh()->snapshot(),
        'serving_id' => $serving?->id, 'serving_version' => $serving?->refresh()->snapshot(),
    ];
}

function addTemplateFood(MealTemplate $template, Food $food, string $quantity = '100', string $unit = 'g', ?FoodServing $serving = null): MealTemplateItem
{
    app(ManageMealTemplate::class)->saveItem(
        $template->user, $template->id, $template->revision, null, templateSource($food, $serving), $quantity, $unit,
    );

    return $template->refresh()->items()->reorder()->latest('id')->firstOrFail();
}

test('the private list opens from Food Diary and supports reactive literal search and archived filtering', function () {
    $owner = User::factory()->onboarded()->create();
    $active = MealTemplate::factory()->for($owner)->create(['name' => 'Lunch 100%']);
    MealTemplate::factory()->for($owner)->create(['name' => 'Lunch 100x']);
    $archived = MealTemplate::factory()->for($owner)->create(['name' => 'Archived 100%', 'archived_at' => now()]);
    MealTemplate::factory()->create(['name' => 'Foreign 100%']);

    $this->actingAs($owner)->get(route('fitness.nutrition'))->assertOk()->assertSee(route('fitness.nutrition.templates'));
    $this->get(route('fitness.nutrition.templates'))->assertOk();
    Livewire::test('pages::fitness.meal-templates')
        ->assertSeeText($active->name)->assertDontSeeText($archived->name)
        ->set('search', '100%')->assertSeeText($active->name)->assertDontSeeText('Lunch 100x')->assertDontSeeText('Foreign 100%')
        ->set('status', 'archived')->assertSeeText($archived->name)->assertDontSeeText($active->name)
        ->set('status', 'all')->assertHasErrors('status')->assertSeeText($archived->name)
        ->call('clearFilters')->assertHasNoErrors()->assertSeeText($active->name)->assertDontSeeText($archived->name);
});

test('a private template can be created renamed archived duplicated and restored', function () {
    $owner = User::factory()->onboarded()->create();
    $list = Livewire::actingAs($owner)->test('pages::fitness.meal-templates')->call('newTemplate')
        ->set('draft.name', '  ')->call('createTemplate')->assertHasErrors('draft.name')
        ->set('draft.name', '  Weekday breakfast  ')->call('createTemplate')->assertHasNoErrors();
    $template = $owner->mealTemplates()->sole();
    $list->assertRedirect(route('fitness.nutrition.templates.show', ['templateId' => $template->id]));
    expect($template->name)->toBe('Weekday breakfast');

    $food = Food::factory()->shared()->create();
    $item = addTemplateFood($template, $food);
    $editor = Livewire::test('pages::fitness.meal-template', ['templateId' => $template->id])
        ->call('editName')->set('draft.name', 'Breakfast')->call('save')->assertHasNoErrors()->assertSeeText('Breakfast')
        ->call('archive')->assertSeeText('Restore template')->assertDontSeeText('Add food');
    expect($template->fresh()->archived_at)->not->toBeNull();
    $editor->call('duplicate')->assertHasNoErrors();
    $copy = $owner->mealTemplates()->whereKeyNot($template->id)->sole();
    expect($copy->name)->toBe('Copy of Breakfast')->and($copy->archived_at)->toBeNull()
        ->and($copy->items()->sole()->food_snapshot)->toBe($item->food_snapshot)
        ->and($copy->items()->sole()->position)->toBe(1);

    Livewire::test('pages::fitness.meal-template', ['templateId' => $template->id])->call('restore')->assertSeeText('Add food');
    expect($template->fresh()->archived_at)->toBeNull()
        ->and($owner->foodDiaryEntries()->count())->toBe(0);
});

test('the picker reuses valid serving conversions and displays estimated and incomplete nutrition', function () {
    $owner = User::factory()->onboarded()->create();
    $template = MealTemplate::factory()->for($owner)->create();
    $rice = Food::factory()->shared()->create(['name' => 'Portion rice', 'fat_g' => '0', 'carbohydrates_g' => '30', 'is_estimated' => false]);
    $serving = FoodServing::factory()->for($rice)->for($owner)->create(['name' => 'Cup', 'measure_amount' => '250', 'measure_unit' => 'ml', 'equivalent_amount' => '195']);
    $other = Food::factory()->shared()->create(['protein_g' => '20', 'fat_g' => '4', 'carbohydrates_g' => '5', 'is_estimated' => false]);
    addTemplateFood($template, $other);

    $page = Livewire::actingAs($owner)->test('pages::fitness.meal-template', ['templateId' => $template->id])
        ->call('addItem')->set('filterInput.search', 'Portion rice')
        ->assertSeeText('Portion rice')->call('selectFood', $rice->id)->call('selectServing', $serving->id)
        ->set('quantityUnit', 'g')->call('save')->assertHasErrors('draft.quantity')
        ->set('quantityUnit', 'ml')->set('draft.quantity', '100')
        ->assertSeeText('Equivalent to 78 g')->call('save')->assertHasNoErrors()
        ->assertSeeText('Estimated')->assertSeeText('Known subtotal · incomplete');

    $item = $template->items()->where('food_id', $rice->id)->sole();
    expect($item->quantity_unit)->toBe('ml')->and($item->equivalent_amount)->toBe('78.000000')
        ->and($item->calories_kcal)->toBe('101.400')->and($item->fat_g)->toBe('0.000')
        ->and($item->protein_g)->toBeNull()->and($item->is_estimated)->toBeTrue();
    expect(FoodDiaryTotals::forItems($template->items)['nutrients']['protein_g'])
        ->toBe(['amount' => '20.000', 'incomplete' => true]);

    $page->call('editItem', $item->id)->assertSeeText('Uses the saved nutrition reference.')
        ->set('draft.quantity', '50')->call('save')->assertHasNoErrors();
    expect($item->fresh()->equivalent_amount)->toBe('39.000000');

    $page->call('editItem', $item->id)->assertSeeText('Change serving')
        ->call('reviewSources')->assertSet('selection.serving_id', $serving->id)
        ->call('selectServing', null)->call('save')->assertHasNoErrors();
    expect($item->fresh()->food_serving_id)->toBeNull()->and($item->fresh()->quantity_unit)->toBe('g');
});

test('changed catalog values stay frozen until explicitly reviewed and deleted sources remain repairable', function () {
    $owner = User::factory()->onboarded()->create();
    $template = MealTemplate::factory()->for($owner)->create();
    $food = Food::factory()->shared()->create(['calories_kcal' => '100']);
    $serving = FoodServing::factory()->for($food)->for($owner)->create(['equivalent_amount' => '150']);
    $item = addTemplateFood($template, $food, '1', 'portion', $serving);
    $food->update(['calories_kcal' => '200']);

    $page = Livewire::actingAs($owner)->test('pages::fitness.meal-template', ['templateId' => $template->id])
        ->assertSeeText('Source changed')->assertSeeText('150 kcal')->call('editItem', $item->id)
        ->call('reviewSources')->assertSeeText('300 kcal');
    expect($item->fresh()->calories_kcal)->toBe('150.000');

    $serving->update(['equivalent_amount' => '200']);
    $page->call('save')->assertHasErrors('entry')->call('reviewSources')->assertSeeText('400 kcal')
        ->call('save')->assertHasNoErrors()->assertDontSeeText('Source changed');
    expect($item->fresh()->calories_kcal)->toBe('400.000');

    $food->forceFill(['archived_at' => now()])->save();
    Livewire::test('pages::fitness.meal-template', ['templateId' => $template->id])->assertSeeText('Source unavailable');
    $food->delete();
    expect($item->fresh()->food_id)->toBeNull()->and($item->fresh()->food_serving_id)->toBeNull()
        ->and($item->fresh()->calories_kcal)->toBe('400.000');
    $replacement = Food::factory()->shared()->create(['calories_kcal' => '300']);
    Livewire::test('pages::fitness.meal-template', ['templateId' => $template->id])
        ->call('editItem', $item->id)->call('chooseAnotherFood')->call('selectFood', $replacement->id)
        ->call('save')->assertHasNoErrors()->assertDontSeeText('Source unavailable');
    expect($item->fresh()->food_id)->toBe($replacement->id)->and($item->fresh()->calories_kcal)->toBe('300.000');
});

test('archived incompatible and foreign servings cannot be selected', function () {
    $owner = User::factory()->onboarded()->create();
    $template = MealTemplate::factory()->for($owner)->create();
    $food = Food::factory()->shared()->create();
    $servings = [
        FoodServing::factory()->for($food)->for($owner)->create(['reference_unit' => 'ml']),
        FoodServing::factory()->for($food)->for($owner)->create(['archived_at' => now()]),
        FoodServing::factory()->for($food)->for(User::factory())->create(),
    ];
    $foreign = Food::factory()->create();
    foreach ($servings as $serving) {
        Livewire::actingAs($owner)->test('pages::fitness.meal-template', ['templateId' => $template->id])
            ->call('addItem')->call('selectFood', $food->id)->call('selectServing', $serving->id)->assertNotFound();
    }
    Livewire::test('pages::fitness.meal-template', ['templateId' => $template->id])
        ->call('addItem')->call('selectFood', $foreign->id)->assertNotFound();
    expect($template->items()->count())->toBe(0);
});

test('drag and keyboard reordering preserve identities compact positions and reject stale edits', function () {
    $owner = User::factory()->onboarded()->create();
    $template = MealTemplate::factory()->for($owner)->create();
    $food = Food::factory()->shared()->create();
    $first = addTemplateFood($template, $food, '60');
    $second = addTemplateFood($template, $food, '70');
    $third = addTemplateFood($template, $food, '80');
    Livewire::actingAs($owner);
    $stale = Livewire::test('pages::fitness.meal-template', ['templateId' => $template->id])
        ->call('editItem', $second->id)->set('draft.quantity', '90');
    $page = Livewire::test('pages::fitness.meal-template', ['templateId' => $template->id])
        ->call('sortItem', (string) $third->id, 0)->assertHasNoErrors();
    expect($template->items()->pluck('id')->all())->toBe([$third->id, $first->id, $second->id]);
    $stale->call('save')->assertHasErrors('template')->assertSet('draft.quantity', '90');
    expect($second->fresh()->quantity)->toBe('70.000');

    $page->call('moveItem', $second->id, 'up')->assertHasNoErrors()
        ->call('removeItem', $third->id)->assertHasNoErrors();
    expect($template->items()->pluck('id')->all())->toBe([$second->id, $first->id])
        ->and($template->items()->pluck('position')->all())->toBe([1, 2]);
});

test('template routes and actions reject inaccessible records and stale accounts', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $template = MealTemplate::factory()->for($owner)->create();
    $item = addTemplateFood($template, Food::factory()->shared()->create());
    $foreignTemplate = MealTemplate::factory()->for($other)->create();
    $foreignItem = addTemplateFood($foreignTemplate, Food::factory()->shared()->create());

    $this->get(route('fitness.nutrition.templates'))->assertRedirect(route('login'));
    $this->actingAs($owner)->get(route('fitness.nutrition.templates.show', ['templateId' => $foreignTemplate->id]))->assertNotFound();
    Livewire::test('pages::fitness.meal-template', ['templateId' => $template->id])->call('removeItem', $foreignItem->id)->assertNotFound();

    $stale = Livewire::test('pages::fitness.meal-template', ['templateId' => $template->id]);
    Livewire::actingAs($other);
    $stale->call('removeItem', $item->id)->assertForbidden();
    $this->assertModelExists($item);
    $this->assertModelExists($foreignItem);
});

test('account export includes private template snapshots and hides foreign references while deletion cascades', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $owned = MealTemplate::factory()->for($owner)->create();
    $foreign = MealTemplate::factory()->for($other)->create();
    $food = Food::factory()->shared()->create(['name' => 'Template export food']);
    $item = addTemplateFood($owned, $food);
    $kept = addTemplateFood($foreign, $food);
    $deletedSource = Food::factory()->shared()->create(['name' => 'Retained template snapshot']);
    $preserved = addTemplateFood($owned, $deletedSource);
    $deletedSource->delete();
    $private = Food::factory()->for($other)->create(['name' => 'Foreign secret food']);
    $unavailable = addTemplateFood($owned, $food);
    $unavailable->forceFill(['food_id' => null, 'food_snapshot' => [...$unavailable->food_snapshot, 'id' => $private->id, 'name' => $private->name]])->save();
    $owned->forceFill(['archived_at' => now()])->save();

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $download = $this->post(route('account-data.export'))->assertDownload()->streamedContent();
    $data = json_decode($download, true, flags: JSON_THROW_ON_ERROR)['sections']['nutrition'];
    expect(array_column($data['meal_templates'], 'id'))->toBe([$owned->id])
        ->and($data['meal_templates'][0]['archived_at'])->not->toBeNull()
        ->and(array_column($data['meal_template_items'], 'id'))->toBe([$item->id, $preserved->id, $unavailable->id])
        ->and($data['meal_template_items'][1]['food_snapshot']['name'])->toBe('Retained template snapshot')
        ->and($data['meal_template_items'][2]['food_snapshot'])->toBeNull()
        ->and($data['meal_template_items'][2]['unavailable_references'])->toContain('food_snapshot.id')
        ->and($download)->not->toContain('Foreign secret food');

    $this->post(route('account-data.delete'), ['password' => 'password', 'acknowledge' => '1'])->assertStatus(303);
    $this->assertModelMissing($owned);
    $this->assertModelMissing($item);
    $this->assertModelMissing($preserved);
    $this->assertModelExists($kept);
    $this->assertModelExists($food);
});

test('the same creation and copy attempts are idempotent and the list is localized', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $action = app(ManageMealTemplate::class);
    $token = (string) Str::uuid();
    $template = $action->create($owner, 'User-entered meal', $token);
    expect($action->create($owner, 'Different payload', $token)->id)->toBe($template->id);

    $token = (string) Str::uuid();
    $copy = $action->duplicate($owner, $template->id, $template->revision, $token);
    expect($action->duplicate($owner, $template->id, $template->revision, $token)->id)->toBe($copy->id)
        ->and($owner->mealTemplates()->count())->toBe(2);

    $this->actingAs($owner)->get(route('fitness.nutrition.templates'))->assertSee('គំរូអាហារ')->assertSee('User-entered meal');
});
