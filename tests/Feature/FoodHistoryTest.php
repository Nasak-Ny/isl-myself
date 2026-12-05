<?php

use App\Actions\ManageFoodDiaryEntry;
use App\Models\Food;
use App\Models\FoodDiaryEntry;
use App\Models\FoodServing;
use App\Models\User;
use App\Support\FeatureRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;

test('history lists only the owner entries newest first across dates and paginates by entry', function () {
    $owner = User::factory()->onboarded()->create();
    $factory = FoodDiaryEntry::factory()->for($owner);
    $oldFood = Food::factory()->shared()->create(['name' => 'Oldest meal']);
    $middleFood = Food::factory()->shared()->create(['name' => 'Middle meal']);
    $latestFood = Food::factory()->shared()->create(['name' => 'Latest meal']);
    $factory->for($oldFood)->create(['diary_date' => '2024-05-29']);
    $factory->for($middleFood)->count(15)->create(['diary_date' => '2024-05-30']);
    $latest = $factory->for($latestFood)->create(['diary_date' => '2024-05-30']);
    $foreignFood = Food::factory()->shared()->create(['name' => 'Foreign secret meal']);
    FoodDiaryEntry::factory()->for($foreignFood)->create(['diary_date' => '2024-05-31']);

    Livewire::actingAs($owner)->test('pages::fitness.food-history')
        ->assertSee('17 entries')
        ->assertSeeInOrder(['Latest meal', 'Middle meal'])
        ->assertDontSee(['Oldest meal', 'Foreign secret meal', 'Daily nutrition'])
        ->assertSeeHtml('data-diary-entry="'.$latest->id.'"')
        ->call('gotoPage', 2)
        ->assertSeeInOrder(['Middle meal', 'Oldest meal'])->assertDontSee('Latest meal')
        ->set('filterInput.search', 'Latest')->assertSee('Latest meal')->assertDontSee('Middle meal');
});

test('history combines inclusive optional dates, meal, snapshot category and estimate filters', function () {
    $owner = User::factory()->onboarded()->create();
    $factory = FoodDiaryEntry::factory()->for($owner);
    $rice = Food::factory()->shared()->create(['name' => 'Rice', 'category' => 'grains_starches']);
    $oats = Food::factory()->shared()->create(['name' => 'Oats', 'category' => 'grains_starches']);
    $banana = Food::factory()->shared()->create(['name' => 'Banana', 'category' => 'fruits']);
    $start = $factory->for($rice)->create(['diary_date' => '2024-01-01', 'meal_type' => 'lunch', 'is_estimated' => true]);
    $end = $factory->for($rice)->create(['diary_date' => '2024-01-03', 'meal_type' => 'lunch', 'is_estimated' => true]);
    $notEstimated = $factory->for($oats)->create(['diary_date' => '2024-01-02', 'meal_type' => 'lunch', 'is_estimated' => false]);
    $before = $factory->for($rice)->create(['diary_date' => '2023-12-31', 'meal_type' => 'lunch']);
    $after = $factory->for($rice)->create(['diary_date' => '2024-01-04', 'meal_type' => 'lunch']);
    $category = $factory->for($banana)->create(['diary_date' => '2024-01-02', 'meal_type' => 'lunch']);
    $meal = $factory->for($rice)->create(['diary_date' => '2024-01-02', 'meal_type' => 'snacks']);
    $marker = fn (FoodDiaryEntry $entry): string => 'data-diary-entry="'.$entry->id.'"';

    $page = Livewire::actingAs($owner)->test('pages::fitness.food-history')->set('filterInput.from', '2024-01-01')
        ->assertDontSeeHtml($marker($before))->assertSeeHtml($marker($after))
        ->set('filterInput.to', '2024-01-03')->set('filterInput.meal', 'lunch')
        ->set('filterInput.category', 'grains_starches')->set('filterInput.estimate', 'estimated');
    foreach ([$start, $end] as $match) {
        $page->assertSeeHtml($marker($match));
    }
    foreach ([$notEstimated, $before, $after, $category, $meal] as $filteredOut) {
        $page->assertDontSeeHtml($marker($filteredOut));
    }
    $page->set('filterInput.estimate', 'not_estimated')->assertSeeHtml($marker($notEstimated))->assertDontSeeHtml($marker($start))
        ->set('filterInput.to', '2023-12-31')->assertHasErrors('filterInput.to')->assertSee('Showing results for the last valid filters.')
        ->assertSeeHtml($marker($notEstimated))->call('resetFilters')->assertHasNoErrors()->assertSee('7 entries')
        ->set('filterInput.to', '2023-12-31')->assertSeeHtml($marker($before))->assertDontSeeHtml($marker($after));
});

test('names in both languages and brands remain searchable literally after catalog changes or removal', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $food = Food::factory()->for($owner)->create(['name' => 'Logged flatbread', 'name_km' => 'នំប៉័ង', 'brand' => 'Better 100%_Loaf!']);
    $entry = FoodDiaryEntry::factory()->for($owner)->for($food)->create();
    $different = Food::factory()->shared()->create(['name' => 'Similar Bread', 'brand' => '100XYLoaf!']);
    $otherEntry = FoodDiaryEntry::factory()->for($owner)->for($different)->create();
    $food->update(['name' => 'Current title', 'brand' => 'Current brand']);
    $food->forceFill(['archived_at' => now()])->save();
    $this->actingAs($owner)->get(route('fitness.nutrition.history'))
        ->assertSee(['ប្រវត្តិអាហារ', 'នំប៉័ង'])->assertDontSee('Current title');
    $page = Livewire::actingAs($owner)->test('pages::fitness.food-history')
        ->set('filterInput.search', 'LOGGED FLATBREAD')->assertSeeHtml('data-diary-entry="'.$entry->id.'"');

    $food->delete();
    expect($entry->fresh()->food_id)->toBeNull();
    $page->set('filterInput.search', 'នំប៉័ង')->assertSeeHtml('data-diary-entry="'.$entry->id.'"')
        ->set('filterInput.search', '%_Loaf!')->assertSee('Better 100%_Loaf!')->assertDontSeeHtml('data-diary-entry="'.$otherEntry->id.'"')
        ->set('filterInput.search', 'Current brand')->assertDontSee('Better 100%_Loaf!');
});

test('history details preserve the saved portion, nutrition, source and notes after deleting sources', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->for($owner)->create([
        'name' => 'Saved drink', 'reference_amount' => '1', 'calories_kcal' => '90000',
        'protein_g' => '0', 'source_type' => 'label', 'source_reference' => 'Saved package label',
        'source_snapshot' => ['type' => 'database', 'reference' => 'Original attribution', 'nutrition' => []],
    ]);
    $serving = FoodServing::factory()->for($food)->for($owner)->create([
        'name' => 'Saved glass', 'reference_amount' => '1', 'equivalent_amount' => '1',
        'measure_amount' => '3', 'measure_unit' => 'ml', 'source_reference' => 'Measured glass',
    ]);
    $entry = app(ManageFoodDiaryEntry::class)->create(
        $owner, '2024-01-01', (string) Str::uuid(),
        ['food_id' => $food->id, 'food_version' => $food->fresh()->snapshot(), 'serving_id' => $serving->id, 'serving_version' => $serving->fresh()->snapshot()],
        'ml', ['quantity' => '1', 'meal_type' => 'dinner', 'notes' => 'Saved note'],
    );
    $food->delete();

    Livewire::actingAs($owner)->test('pages::fitness.food-history')->call('showDetails', $entry->id)
        ->assertSee([
            'Saved drink', 'Dinner', '01/01/2024', '1 ml', 'Saved glass', 'Equivalent to 0.333333 g',
            'Logged nutrition', '30000 kcal', 'Unknown', '0 g', 'Estimated',
            'Saved food reference', 'Food reference #'.$food->id, 'Per 1 g', '90000 kcal',
            'Saved package label', 'Original attribution', 'One portion equals 1 g', '3 ml', 'Measured glass', 'Saved note',
        ])->call('closeDetails')->assertDontSee('Saved note')
        ->call('editEntry', $entry->id)->set('draft.quantity', '2')->set('draft.notes', 'Corrected note')
        ->call('saveEntry')->assertHasNoErrors()->assertSee('60000 kcal');
    $entry->refresh();
    expect($entry->calories_kcal)->toBe('60000.000')->and($entry->equivalent_amount)->toBe('0.666667')
        ->and($entry->food_id)->toBeNull()->and($entry->food_serving_id)->toBeNull()
        ->and($entry->food_snapshot['name'])->toBe('Saved drink')->and($entry->serving_snapshot['name'])->toBe('Saved glass');
});

test('moving an entry changes the original and destination daily totals and preserves snapshots and identity', function () {
    $owner = User::factory()->onboarded()->create();
    $factory = FoodDiaryEntry::factory()->for($owner);
    $moved = $factory->create(['diary_date' => '2024-07-01', 'meal_type' => 'lunch', 'calories_kcal' => '30.125']);
    $original = $factory->create(['diary_date' => '2024-07-01', 'calories_kcal' => '22.125']);
    $destination = $factory->create(['diary_date' => '2024-07-02', 'calories_kcal' => '18.100']);
    $savedValues = $moved->fresh()->getRawOriginal();
    $this->travel(1)->minutes();

    Livewire::actingAs($owner)->test('pages::fitness.food-history')
        ->set('filterInput.from', '2024-07-01')->set('filterInput.to', '2024-07-01')
        ->call('editEntry', $moved->id)->assertSet('draft.diary_date', '2024-07-01')
        ->set('draft.diary_date', '2024-07-02')->call('saveEntry')->assertHasNoErrors()
        ->assertDontSeeHtml('data-diary-entry="'.$moved->id.'"')->assertSeeHtml('data-diary-entry="'.$original->id.'"');

    $after = $moved->fresh()->getRawOriginal();
    expect(array_diff_assoc($after, $savedValues))->toEqual([
        'diary_date' => '2024-07-02', 'revision' => 1, 'updated_at' => $after['updated_at'],
    ]);
    expect($original->fresh()->diary_date->toDateString())->toBe('2024-07-01')
        ->and($destination->fresh()->diary_date->toDateString())->toBe('2024-07-02');
    $this->actingAs($owner)->get(route('fitness.nutrition.history'))
        ->assertSeeHtml(route('fitness.nutrition', ['date' => '2024-07-02']));
    $this->get(route('fitness.nutrition', ['date' => '2024-07-01']))->assertOk()->assertSee('22.125 kcal')->assertDontSee('30.125 kcal');
    $this->get(route('fitness.nutrition', ['date' => '2024-07-02']))->assertOk()->assertSee(['48.225 kcal', '30.125 kcal']);
});

test('future and invalid corrections use the account civil date and keep the draft', function () {
    $this->travelTo(Carbon::parse('2026-12-05T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $entry = FoodDiaryEntry::factory()->for($owner)->create(['diary_date' => '2026-12-03']);

    Livewire::actingAs($owner)->test('pages::fitness.food-history')->call('editEntry', $entry->id)
        ->set('draft.diary_date', '2026-12-05')->set('draft.notes', 'Preserve draft')
        ->call('saveEntry')->assertHasErrors('draft.diary_date')->assertSet('draft.notes', 'Preserve draft')
        ->set('draft.diary_date', '2026-11-31')->call('saveEntry')->assertHasErrors('draft.diary_date')
        ->set('draft.diary_date', '2026-12-04')->call('saveEntry')->assertHasNoErrors();

    expect($entry->fresh()->diary_date->toDateString())->toBe('2026-12-04')
        ->and($entry->fresh()->notes)->toBe('Preserve draft');
});

test('stale diary and history mutations stay rejected after an entry moves away and back in the same second', function () {
    $this->freezeTime();
    $owner = User::factory()->onboarded()->create();
    $today = $owner->preferences->localDate();
    $entry = FoodDiaryEntry::factory()->for($owner)->create(['diary_date' => $today->toDateString()]);
    Livewire::actingAs($owner);
    $history = fn () => Livewire::test('pages::fitness.food-history');
    $originalEdit = Livewire::test('pages::fitness.nutrition')->call('editEntry', $entry->id)->set('draft.quantity', '50');
    $originalRemoval = $history()->call('confirmRemoval', $entry->id);

    $history()->call('editEntry', $entry->id)->set('draft.diary_date', $today->subDay()->toDateString())->call('saveEntry')->assertHasNoErrors();
    $originalEdit->call('saveEntry')->assertHasErrors('entry');
    $history()->call('editEntry', $entry->id)->set('draft.diary_date', $today->toDateString())->call('saveEntry')->assertHasNoErrors();
    $originalEdit->call('saveEntry')->assertHasErrors('entry');
    $originalRemoval->call('removeEntry')->assertHasErrors('entry');
    expect($entry->fresh()->revision)->toBe(2)
        ->and($entry->fresh()->updated_at->toDateTimeString())->toBe($entry->created_at->toDateTimeString())
        ->and($entry->fresh()->quantity)->toBe('100.000');

    $history()->call('confirmRemoval', $entry->id)->call('removeEntry')->assertHasNoErrors()->assertSee('No matching diary entries');
    $this->assertModelMissing($entry);
});

test('history direct access stays authorized and hidden module settings leave entries private', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $route = route('fitness.nutrition.history');
    $entry = FoodDiaryEntry::factory()->for($owner)->create();
    $name = $entry->food_snapshot['name'];
    $this->get($route)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($route)->assertRedirect(route('onboarding.index'));
    $unverified = User::factory()->onboarded()->unverified()->create();
    $this->actingAs($unverified)->get($route)->assertRedirect(route('verification.notice'));

    $registry = app(FeatureRegistry::class);
    $registry->setVisibility($owner, FeatureRegistry::FOOD_DIARY, false);
    $this->actingAs($owner)->get($route)->assertOk()->assertSee($name);
    $this->get(route('fitness.index'))->assertDontSeeHtml('data-fitness-module="nutrition"')->assertSeeHtml('data-fitness-module="foods"');
    $stale = Livewire::actingAs($owner)->test('pages::fitness.food-history')->call('editEntry', $entry->id);
    Livewire::actingAs($other);
    $stale->call('saveEntry')->assertForbidden();
    foreach (['showDetails', 'editEntry', 'confirmRemoval'] as $action) {
        Livewire::test('pages::fitness.food-history')->assertDontSee($name)->call($action, $entry->id)->assertNotFound();
    }
    $this->assertModelExists($entry);
});

test('a diary link can read an existing owned civil date made future by changing timezone', function () {
    $this->travelTo(Carbon::parse('2026-12-05T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $other->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $entry = FoodDiaryEntry::factory()->for($owner)->create(['diary_date' => '2026-12-05', 'notes' => 'Existing historical row']);
    $url = route('fitness.nutrition', ['date' => $entry->diary_date->toDateString()]);
    $this->actingAs($owner)->get($url)->assertSee('Existing historical row')->assertDontSee('Add food');
    $this->actingAs($other)->get($url)->assertDontSee('Existing historical row')->assertSee('Choose today or an earlier date.');
});
