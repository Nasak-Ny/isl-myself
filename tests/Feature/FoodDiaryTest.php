<?php

use App\Actions\ManageFoodDiaryEntry;
use App\Models\Food;
use App\Models\FoodDiaryEntry;
use App\Models\FoodServing;
use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\FoodDiaryTotals;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

function diaryFoodSelection(Food $food, ?FoodServing $serving = null): array
{
    return [
        'food_id' => $food->id, 'food_version' => $food->fresh()->snapshot(),
        'serving_id' => $serving?->id, 'serving_version' => $serving?->fresh()->snapshot(),
    ];
}

test('the two-step diary preserves the filter when returning and saves the calculated portion', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->shared()->create([
        'name' => 'White rice', 'name_km' => 'បាយ', 'brand' => 'Rice test', 'reference_amount' => '30',
        'calories_kcal' => '10', 'protein_g' => '0', 'source_reference' => 'Current FDC attribution',
        'source_snapshot' => ['type' => 'label', 'reference' => 'Original label', 'nutrition' => []],
    ]);
    $serving = FoodServing::factory()->for($food)->for($owner)->create([
        'name' => 'My bowl', 'reference_amount' => '30', 'equivalent_amount' => '60', 'source_reference' => 'Measured bowl',
    ]);

    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition')
        ->assertSee(['No food logged for this date.', 'Breakfast', 'Lunch', 'Dinner', 'Snacks'])
        ->call('addFood', 'breakfast')->set('filterInput.search', 'Rice test')->assertSee('White rice')
        ->call('selectFood', $food->id)->call('selectServing', $serving->id)->set('draft.quantity', '0.25')
        ->set('draft.notes', ' Saved note ')->assertSee(['Equivalent to 15 g', '5 kcal'])
        ->call('chooseAnotherFood')->assertSet('filterInput.search', 'Rice test')
        ->call('selectFood', $food->id)->assertSet('draft.quantity', '0.25')
        ->call('saveEntry')->assertHasNoErrors()->assertSet('editorBaseline', null)->assertSee('Saved note');

    $entry = $owner->foodDiaryEntries()->sole();
    expect($entry->food_snapshot['name_km'])->toBe('បាយ')
        ->and($entry->food_snapshot['brand'])->toBe('Rice test')
        ->and($entry->food_snapshot['source']['reference'])->toBe('Current FDC attribution')
        ->and($entry->food_snapshot['original_source']['reference'])->toBe('Original label')
        ->and($entry->food_snapshot['reference_basis']['reference_amount'])->toBe('30.000')
        ->and($entry->food_snapshot['nutrients']['protein_g'])->toBe('0.000')
        ->and($entry->serving_snapshot['source_reference'])->toBe('Measured bowl')
        ->and($entry->quantity)->toBe('0.250')
        ->and($entry->quantity_unit)->toBe('portion')
        ->and($entry->equivalent_amount)->toBe('15.000000')
        ->and($entry->calories_kcal)->toBe('5.000')
        ->and($entry->protein_g)->toBe('0.000')
        ->and($entry->fat_g)->toBeNull()
        ->and($entry->is_estimated)->toBeTrue();

    $owner->forceFill(['locale' => 'km'])->save();
    $this->actingAs($owner)->get(route('fitness.nutrition'))->assertOk()->assertSee(['កំណត់ហេតុអាហារ', 'បាយ']);
});

test('direct quantities preserve each food reference unit and fractional input', function (string $unit, ?string $label) {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->for($owner)->create([
        'reference_unit' => $unit, 'reference_amount' => '2', 'reference_label' => $label, 'calories_kcal' => '1.001',
    ]);

    Livewire::actingAs($owner)->test('pages::fitness.nutrition')
        ->call('addFood', 'lunch')->call('selectFood', $food->id)->assertSet('quantityUnit', $unit)
        ->set('draft.quantity', '1')->call('saveEntry')->assertHasNoErrors();

    $entry = $owner->foodDiaryEntries()->sole();
    expect($entry->quantity_unit)->toBe($unit)
        ->and($entry->food_snapshot['reference_basis']['reference_label'])->toBe($label)
        ->and($entry->equivalent_amount)->toBe('1.000000')
        ->and($entry->calories_kcal)->toBe('0.501')
        ->and($entry->serving_snapshot)->toBeNull();
})->with(['grams' => ['g', null], 'millilitres' => ['ml', null], 'declared servings' => ['serving', 'Packet']]);

test('historical corrections use the original exact mapping after the food and serving change or disappear', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->for($owner)->create(['name' => 'Historical drink', 'reference_amount' => '1', 'calories_kcal' => '90000']);
    $serving = FoodServing::factory()->for($food)->for($owner)->create([
        'reference_amount' => '1', 'equivalent_amount' => '1', 'measure_amount' => '3', 'measure_unit' => 'ml',
    ]);
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('addFood', 'breakfast')
        ->call('selectFood', $food->id)->call('selectServing', $serving->id)
        ->set('quantityUnit', 'ml')->set('draft.quantity', '1')->call('saveEntry')->assertHasNoErrors();
    $entry = $owner->foodDiaryEntries()->sole();
    $foodSnapshot = $entry->food_snapshot;
    $servingSnapshot = $entry->serving_snapshot;
    expect($entry->equivalent_amount)->toBe('0.333333')->and($entry->calories_kcal)->toBe('30000.000');

    $food->update(['name' => 'Changed food', 'calories_kcal' => '100']);
    $serving->update(['name' => 'Changed serving', 'measure_amount' => '2']);
    $food->forceFill(['archived_at' => now()])->save();
    $page->call('editEntry', $entry->id)->set('draft.quantity', '2')->set('draft.meal_type', 'dinner')
        ->set('draft.notes', 'Corrected')->assertSee('60000 kcal')->call('saveEntry')->assertHasNoErrors();
    expect($entry->fresh()->calories_kcal)->toBe('60000.000');

    $serving->delete();
    expect($entry->fresh()->food_serving_id)->toBeNull()->and($entry->fresh()->food_id)->toBe($food->id);
    $food->delete();
    $page->call('editEntry', $entry->id)->set('draft.quantity', '1')->call('saveEntry')->assertHasNoErrors();
    $entry->refresh();
    expect($entry->food_id)->toBeNull()
        ->and($entry->food_snapshot)->toBe($foodSnapshot)
        ->and($entry->serving_snapshot)->toBe($servingSnapshot)
        ->and($entry->calories_kcal)->toBe('30000.000')
        ->and($entry->meal_type)->toBe('dinner')
        ->and($entry->notes)->toBe('Corrected');
    $page->assertSee('Historical drink')->assertDontSee('Changed food');
});

test('scaled results fit the diary tables and submission tokens only deduplicate the same attempt', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $food = Food::factory()->shared()->create(['reference_amount' => '0.001', 'calories_kcal' => '99999.999']);
    $token = (string) Str::uuid();
    $date = $owner->preferences->localDate()->toDateString();
    $action = app(ManageFoodDiaryEntry::class);
    $draft = ['quantity' => '10000', 'meal_type' => 'snacks', 'notes' => null];
    $selection = diaryFoodSelection($food);
    $first = $action->create($owner, $date, $token, $selection, 'g', $draft);
    $second = $action->create($owner, $date, $token, $selection, 'g', $draft);
    $intentional = $action->create($owner, $date, (string) Str::uuid(), $selection, 'g', $draft);
    $otherEntry = $action->create($other, $date, $token, $selection, 'g', $draft);

    expect($first->fresh()->calories_kcal)->toBe('999999990000.000')
        ->and($first->fresh()->equivalent_amount)->toBe('10000.000000')
        ->and($first->id)->toBe($second->id)
        ->and($intentional->id)->not->toBe($first->id)
        ->and($otherEntry->user_id)->toBe($other->id);
    $this->assertDatabaseCount('food_diary_entries', 3);
    expect(fn () => FoodDiaryEntry::factory()->for($owner)->for($food)->create(['creation_token' => $token]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('meal and day totals sum exact saved values and distinguish incomplete, unknown, zero and empty', function () {
    $owner = User::factory()->onboarded()->create();
    $date = $owner->preferences->localDate()->toDateString();
    $entries = FoodDiaryEntry::factory()->for($owner)->state(['diary_date' => $date]);
    $entries->create(['meal_type' => 'breakfast', 'calories_kcal' => '100.111', 'protein_g' => null, 'fat_g' => '0']);
    $entries->create(['meal_type' => 'breakfast', 'calories_kcal' => null, 'protein_g' => '1.001', 'fat_g' => '0']);
    $entries->create(['meal_type' => 'lunch', 'calories_kcal' => '12.222', 'protein_g' => '0', 'fat_g' => '0']);
    $entries->create(['diary_date' => $owner->preferences->localDate()->subDay()->toDateString(), 'calories_kcal' => '99999']);
    FoodDiaryEntry::factory()->create(['diary_date' => $date, 'calories_kcal' => '99999']);

    $totals = FoodDiaryTotals::forDay($owner->foodDiaryEntries()->where('diary_date', $date)->getQuery());
    expect($totals['day']['nutrients'])->toBe([
        'calories_kcal' => ['amount' => '112.333', 'incomplete' => true],
        'protein_g' => ['amount' => '1.001', 'incomplete' => true],
        'carbohydrates_g' => ['amount' => null, 'incomplete' => true],
        'fat_g' => ['amount' => '0.000', 'incomplete' => false],
    ])->and($totals['breakfast']['nutrients']['calories_kcal'])->toBe(['amount' => '100.111', 'incomplete' => true])
        ->and($totals['lunch']['nutrients']['calories_kcal'])->toBe(['amount' => '12.222', 'incomplete' => false])
        ->and($totals['snacks']['count'])->toBe(0);

    Livewire::actingAs($owner)->test('pages::fitness.nutrition')
        ->assertSee(['112.333 kcal', '100.111 kcal', '12.222 kcal', 'Known subtotal', 'Unknown', '0 g', 'Includes estimates'])
        ->assertDontSee('99999 kcal');
});

test('the civil date follows user preference for navigation and saved dates remain fixed', function () {
    $this->travelTo(Carbon::parse('2026-12-04T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $food = Food::factory()->shared()->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition')
        ->assertSet('diaryDate', '2026-12-03')->call('moveDay', 1)->assertHasErrors('diaryDate')
        ->call('chooseDate', '2026-02-30')->assertHasErrors('diaryDate')
        ->call('moveDay', -1)->assertSet('diaryDate', '2026-12-02')
        ->call('addFood', 'snacks')->call('selectFood', $food->id)->call('saveEntry')->assertHasNoErrors()
        ->call('goToToday')->assertSet('diaryDate', '2026-12-03');

    $entry = $owner->foodDiaryEntries()->sole();
    $owner->preferences()->update(['timezone' => 'Asia/Phnom_Penh']);
    Livewire::actingAs($owner->fresh())->test('pages::fitness.nutrition')->assertSet('diaryDate', '2026-12-04')
        ->call('chooseDate', '2026-12-02')->assertSee($food->name)
        ->call('moveDay', 1)->assertSet('diaryDate', '2026-12-03')->assertDontSee($food->name);
    expect($entry->fresh()->diary_date->toDateString())->toBe('2026-12-02');
});

test('a changed food or serving rejects a stale submission and keeps the draft for explicit review', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->shared()->create();
    $serving = FoodServing::factory()->for($food)->create(['equivalent_amount' => '100']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('addFood', 'lunch')
        ->call('selectFood', $food->id)->call('selectServing', $serving->id)->set('draft.quantity', '0.5')
        ->set('draft.notes', 'Keep the note');

    $food->update(['calories_kcal' => '200']);
    $page->call('saveEntry')->assertHasErrors('entry')->assertSet('draft.quantity', '0.5')
        ->call('reviewSources')->assertSee('100 kcal');
    $serving->update(['equivalent_amount' => '60']);
    $page->call('saveEntry')->assertHasErrors('entry')->assertSet('draft.notes', 'Keep the note')
        ->call('reviewSources')->assertSee('60 kcal')->call('saveEntry')->assertHasNoErrors();
    expect($owner->foodDiaryEntries()->sole()->calories_kcal)->toBe('60.000');
});

test('archived food cannot be submitted and archived serving can be replaced by explicitly reviewing the reference', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->for($owner)->create();
    $serving = FoodServing::factory()->for($food)->for($owner)->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('addFood', 'dinner')
        ->call('selectFood', $food->id)->call('selectServing', $serving->id);
    $serving->forceFill(['archived_at' => now()])->save();
    $page->call('saveEntry')->assertHasErrors('entry')->call('reviewSources')
        ->assertSet('quantityUnit', 'g')->assertSet('draft.quantity', '');
    $food->forceFill(['archived_at' => now()])->save();
    $page->set('draft.quantity', '10')->call('saveEntry')->assertHasErrors('entry');
    $this->assertDatabaseEmpty('food_diary_entries');
});

test('only active scoped catalog records are returned and private or irrelevant identities cannot be selected', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $shared = Food::factory()->shared()->create(['name' => 'Shared rice', 'category' => 'grains_starches']);
    $mine = Food::factory()->for($owner)->create(['name' => 'My rice', 'category' => 'grains_starches']);
    $private = Food::factory()->for($other)->create(['name' => 'Other rice', 'category' => 'grains_starches']);
    Food::factory()->for($owner)->create(['name' => 'Archived rice', 'archived_at' => now()]);
    $privateServing = FoodServing::factory()->for($shared)->for($other)->create(['name' => 'Secret portion']);
    $wrongFood = FoodServing::factory()->for($mine)->for($owner)->create(['name' => 'Wrong portion']);

    Livewire::actingAs($owner);
    $page = fn () => Livewire::test('pages::fitness.nutrition')->call('addFood', 'lunch');
    $page()->set('filterInput.search', 'rice')->set('filterInput.category', 'grains_starches')
        ->set('filterInput.source', 'personal')->assertSee('My rice')->assertDontSee(['Other rice', 'Shared rice', 'Archived rice']);
    $page()->call('selectFood', $private->id)->assertNotFound();
    $page()->call('selectFood', $shared->id)->assertDontSee(['Secret portion', 'Wrong portion'])
        ->call('selectServing', $privateServing->id)->assertNotFound();
    $page()->call('selectFood', $shared->id)->call('selectServing', $wrongFood->id)->assertNotFound();
});

test('invalid quantities and calculated values supplied by the client are rejected', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->shared()->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('addFood', 'lunch')->call('selectFood', $food->id);
    $page->set('draft.quantity', '0.0001')->call('saveEntry')->assertHasErrors('draft.quantity')
        ->set('draft.quantity', '100')->set('quantityUnit', 'ml')->call('saveEntry')->assertHasErrors('draft.quantity')
        ->set('quantityUnit', 'g')->set('draft.calories_kcal', '12')->call('saveEntry')->assertHasErrors('draft');
    $this->assertDatabaseEmpty('food_diary_entries');
});

test('each meal paginates its entries independently while totals include the full day', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->shared()->create(['name' => 'Pagination food']);
    $entries = FoodDiaryEntry::factory()->for($owner)->for($food);
    $entries->count(10)->create(['notes' => 'First breakfast page']);
    $entries->create(['notes' => 'Second breakfast page']);
    $entries->create(['meal_type' => 'lunch', 'notes' => 'Lunch stays visible']);

    Livewire::actingAs($owner)->test('pages::fitness.nutrition')
        ->assertSee(['First breakfast page', 'Lunch stays visible', '1560 kcal'])->assertDontSee('Second breakfast page')
        ->call('gotoPage', 2, 'breakfastPage')
        ->assertSee(['Second breakfast page', 'Lunch stays visible', '1560 kcal'])->assertDontSee('First breakfast page')
        ->call('moveDay', -1)->call('goToToday')
        ->assertSee('First breakfast page')->assertDontSee('Second breakfast page');
});

test('the picker omits portions with a different declared reference even when the labels differ only by case', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->for($owner)->create(['reference_unit' => 'serving', 'reference_label' => 'Small pack']);
    $compatible = FoodServing::factory()->for($food)->for($owner)->create([
        'name' => 'Compatible portion', 'reference_unit' => 'serving', 'reference_label' => 'Small pack',
    ]);
    $stale = FoodServing::factory()->for($food)->for($owner)->create([
        'name' => 'Stale portion', 'reference_unit' => 'serving', 'reference_label' => 'small pack',
    ]);

    Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('addFood', 'lunch')->call('selectFood', $food->id)
        ->assertSee($compatible->name)->assertDontSee($stale->name)->call('selectServing', $stale->id)->assertNotFound();
});

test('historical entries use the saved name and fall back when the shared illustration is unavailable or hidden', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->shared()->create(['name' => 'Original shared food', 'image_path' => 'foods/fixture.png']);
    $entry = FoodDiaryEntry::factory()->for($owner)->for($food)->create();
    $disk = Storage::fake('public');
    $disk->put('foods/fixture.png', 'A temporary fixture');
    $url = $disk->url('foods/fixture.png');
    $food->update(['name' => 'Renamed shared food']);

    $this->actingAs($owner)->get(route('fitness.nutrition'))
        ->assertSee($entry->food_snapshot['name'])->assertDontSee('Renamed shared food')->assertSeeHtml('src="'.$url.'"');
    $food->forceFill(['archived_at' => now()])->save();
    $this->get(route('fitness.nutrition'))->assertSee($entry->food_snapshot['name'])->assertDontSeeHtml('src="'.$url.'"');
});

test('entries are private and stale updates, removal confirmations and account switches cannot mutate them', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $entry = FoodDiaryEntry::factory()->for($owner)->create(['notes' => 'Private note']);
    $stale = Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('editEntry', $entry->id);
    $remove = Livewire::test('pages::fitness.nutrition')->call('confirmRemoval', $entry->id);
    $entry->forceFill(['notes' => 'Edited elsewhere'])->save();

    $stale->set('draft.notes', 'Discard this edit')->call('saveEntry')->assertHasErrors('entry');
    $remove->call('removeEntry')->assertHasErrors('entry');
    $ownerPage = Livewire::test('pages::fitness.nutrition')->call('editEntry', $entry->id);
    Livewire::actingAs($other);
    $ownerPage->call('saveEntry')->assertForbidden();
    Livewire::test('pages::fitness.nutrition')->assertDontSee('Edited elsewhere')->call('editEntry', $entry->id)->assertNotFound();
    Livewire::test('pages::fitness.nutrition')->call('confirmRemoval', $entry->id)->assertNotFound();
    expect($entry->fresh()->notes)->toBe('Edited elsewhere');

    Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('confirmRemoval', $entry->id)
        ->call('removeEntry')->assertHasNoErrors()->assertSee('No food logged for this date.');
    $this->assertModelMissing($entry);
    $another = FoodDiaryEntry::factory()->for($owner)->create();
    $owner->delete();
    $this->assertModelMissing($another);
    $this->assertModelExists($another->food);
});

test('the diary route enforces entry eligibility and its module visibility is independent of the catalog', function () {
    $route = route('fitness.nutrition');
    $this->get($route)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($route)->assertRedirect(route('onboarding.index'));
    $unverified = User::factory()->onboarded()->unverified()->create();
    $this->actingAs($unverified)->get($route)->assertRedirect(route('verification.notice'));
    app()->detectEnvironment(fn () => 'local');
    $this->get($route)->assertOk();

    $owner = User::factory()->onboarded()->create();
    $entry = FoodDiaryEntry::factory()->for($owner)->create();
    Livewire::actingAs($owner)->test('pages::settings.modules')->call('saveVisibility', 'food_diary', false)->assertReturned(true);
    $visible = app(FeatureRegistry::class)->visibleTo($owner);
    expect($visible)->not->toHaveKey(FeatureRegistry::FOOD_DIARY)->toHaveKey(FeatureRegistry::FOOD_LIBRARY);
    $this->actingAs($owner)->get(route('fitness.index'))->assertDontSeeHtml('data-fitness-module="nutrition"')
        ->assertSeeHtml('data-fitness-module="foods"');
    $this->get($route)->assertOk()->assertSee($entry->food_snapshot['name']);
});
