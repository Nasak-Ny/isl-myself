<?php

use App\Models\Food;
use App\Models\User;
use App\Support\FeatureRegistry;
use Database\Seeders\FoodCatalogSeeder;
use Illuminate\Database\QueryException;
use Livewire\Livewire;

function foodDraft(array $attributes = []): array
{
    return [
        'name' => 'Cooked grey rice',
        'category' => 'grains_starches',
        'reference_amount' => '100',
        'reference_unit' => 'g',
        'calories_kcal' => '130',
        'source_type' => 'estimate',
        'is_estimated' => false,
        ...$attributes,
    ];
}

test('the shared seeder uses identified USDA records and preserves existing catalog retirement and personal rows', function () {
    $personal = Food::factory()->create(['name' => 'White long-grain rice, cooked without salt', 'calories_kcal' => '101.125']);
    $this->seed(FoodCatalogSeeder::class);
    $cooked = Food::query()->where('catalog_key', 'usda-sr-169757')->firstOrFail();
    $raw = Food::query()->where('catalog_key', 'usda-sr-169756')->firstOrFail();
    expect($cooked->only(['reference_amount', 'reference_unit', 'calories_kcal', 'protein_g', 'carbohydrates_g', 'fat_g']))
        ->toBe(['reference_amount' => '100.000', 'reference_unit' => 'g', 'calories_kcal' => '130.000', 'protein_g' => '2.690', 'carbohydrates_g' => '28.170', 'fat_g' => '0.280'])
        ->and($cooked->source_reference)->toBe('USDA FoodData Central, SR Legacy (April 2018), FDC ID 169757')
        ->and($cooked->is_estimated)->toBeTrue()
        ->and($raw->calories_kcal)->toBe('365.000');
    $cooked->forceFill(['archived_at' => now()])->save();

    app(FoodCatalogSeeder::class)->run();
    expect(Food::query()->whereNull('user_id')->count())->toBe(28)
        ->and($cooked->fresh()->archived_at)->not->toBeNull()
        ->and($personal->fresh()->calories_kcal)->toBe('101.125');
    $this->assertDatabaseCount('foods', 29);
});

test('personal foods preserve exact decimal amounts and distinguish unknown values from zero', function () {
    $owner = User::factory()->onboarded()->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.foods')->call('newFood')
        ->set('draft', foodDraft([
            'name' => '  Homemade soup  ', 'reference_unit' => 'serving', 'reference_label' => 'One bowl of soup',
            'reference_amount' => '1', 'calories_kcal' => '', 'protein_g' => '.001', 'fat_g' => '0',
        ]))->call('saveFood')->assertHasNoErrors()->assertSet('editorBaseline', null)
        ->assertSee(['Homemade soup', 'One bowl of soup', 'Per 1 serving', '0.001 g', '0 g', 'Unknown', 'Estimated']);

    $food = $owner->foods()->sole();
    expect($food->only(['name', 'catalog_key', 'reference_amount', 'calories_kcal', 'protein_g', 'carbohydrates_g', 'fat_g', 'is_estimated']))
        ->toBe(['name' => 'Homemade soup', 'catalog_key' => null, 'reference_amount' => '1.000', 'calories_kcal' => null, 'protein_g' => '0.001', 'carbohydrates_g' => null, 'fat_g' => '0.000', 'is_estimated' => true]);
    $page->call('editFood', $food->id)
        ->set('draft.reference_unit', 'ml')->set('draft.reference_amount', '125.125')
        ->set('draft.source_type', 'label')->set('draft.source_reference', 'Bottle label, 125.125 ml')
        ->set('draft.is_estimated', false)->set('draft.calories_kcal', '140.123')->call('saveFood')->assertHasNoErrors();
    expect($food->fresh()->only(['reference_unit', 'reference_amount', 'calories_kcal', 'source_type', 'is_estimated']))
        ->toBe(['reference_unit' => 'ml', 'reference_amount' => '125.125', 'calories_kcal' => '140.123', 'source_type' => 'label', 'is_estimated' => false]);
});

test('invalid or tampered food drafts are rejected without saving', function (array $changes, string $error) {
    $owner = User::factory()->onboarded()->create();
    Livewire::actingAs($owner)->test('pages::fitness.foods')->call('newFood')->set('draft', foodDraft($changes))
        ->call('saveFood')->assertHasErrors($error);
    $this->assertDatabaseCount('foods', 0);
})->with([
    'blank name' => [['name' => '   '], 'draft.name'],
    'unknown category' => [['category' => 'healthy'], 'draft.category'],
    'unsupported unit' => [['reference_unit' => 'cup'], 'draft.reference_unit'],
    'zero reference' => [['reference_amount' => '0'], 'draft.reference_amount'],
    'missing serving label' => [['reference_unit' => 'serving', 'reference_label' => ' '], 'draft.reference_label'],
    'numeric-only serving label' => [['reference_unit' => 'serving', 'reference_label' => '125'], 'draft.reference_label'],
    'all values unknown' => [['calories_kcal' => ' ', 'fat_g' => null], 'draft.nutrition'],
    'negative' => [['protein_g' => '-1'], 'draft.protein_g'],
    'nonfinite' => [['fat_g' => 'Infinity'], 'draft.fat_g'],
    'scientific notation' => [['calories_kcal' => '1e2'], 'draft.calories_kcal'],
    'extra precision' => [['protein_g' => '1.1234'], 'draft.protein_g'],
    'out of bounds' => [['calories_kcal' => '100000'], 'draft.calories_kcal'],
    'unknown source type' => [['source_type' => 'unknown'], 'draft.source_type'],
    'missing label attribution' => [['source_type' => 'label'], 'draft.source_reference'],
    'protected ownership and provenance' => [['user_id' => 2, 'catalog_key' => 'shared', 'source_snapshot' => []], 'draft'],
]);

test('duplicating a shared food preserves attribution and tracks changes independently of the original', function () {
    $owner = User::factory()->onboarded()->create();
    $shared = Food::factory()->shared()->create([
        'name' => 'Generic porridge', 'source_reference' => 'Original composition record', 'protein_g' => '0',
    ]);
    $page = Livewire::actingAs($owner)->test('pages::fitness.foods')->call('duplicateFood', $shared->id)->assertHasNoErrors();
    $copy = $owner->foods()->sole();
    expect($copy->id)->not->toBe($shared->id)
        ->and($copy->catalog_key)->toBeNull()
        ->and($copy->source_reference)->toBe($shared->source_reference)
        ->and($copy->source_snapshot['nutrition']['protein_g'])->toBe('0.000')
        ->and($copy->hasModifiedNutrition())->toBeFalse()
        ->and($copy->is_estimated)->toBe($shared->is_estimated);

    $page->set('draft.name', 'My porridge')->set('draft.calories_kcal', '170.125')->set('draft.protein_g', '')
        ->set('draft.source_type', 'label')->set('draft.source_reference', 'My package label')->set('draft.is_estimated', false)
        ->call('saveFood')->assertHasNoErrors()
        ->call('showDetails', $copy->id)
        ->assertSee(['These personal values differ from the original nutrition reference.', 'Original composition record', 'My package label']);
    expect($copy->fresh()->hasModifiedNutrition())->toBeTrue()
        ->and($copy->fresh()->protein_g)->toBeNull()
        ->and($shared->fresh()->source_reference)->toBe('Original composition record')
        ->and($shared->fresh()->calories_kcal)->toBe('130.000');
});

test('archiving and restoring keep personal food identity and reject stale edits and archive confirmations', function () {
    $owner = User::factory()->onboarded()->create();
    $food = Food::factory()->for($owner)->create(['name' => 'Fresh tofu']);
    $editor = Livewire::actingAs($owner)->test('pages::fitness.foods')->call('editFood', $food->id);
    $archive = Livewire::test('pages::fitness.foods')->call('confirmArchive', $food->id);

    $food->update(['name' => 'Tofu updated elsewhere']);
    $editor->set('draft.name', 'Stale tofu')->call('saveFood')->assertHasErrors('food');
    $archive->call('archiveFood')->assertHasErrors('food');
    expect($food->fresh()->name)->toBe('Tofu updated elsewhere')
        ->and($food->fresh()->archived_at)->toBeNull();

    $archive->call('confirmArchive', $food->id)->call('archiveFood')->assertHasNoErrors()->assertDontSee('Tofu updated elsewhere');
    $archive->set('filterInput.source', 'archived')->assertSee('Tofu updated elsewhere')
        ->call('restoreFood', $food->id)->assertHasNoErrors()->assertDontSee('Tofu updated elsewhere');
    expect($food->fresh()->archived_at)->toBeNull();
});

test('search combines both names and literal brand text with category and catalog visibility', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    Food::factory()->shared()->create(['name' => 'Bilingual rice', 'name_km' => 'បាយស']);
    Food::factory()->for($owner)->create(['name' => 'Owner wheat', 'brand' => 'Brand 100%_pure', 'category' => 'grains_starches']);
    Food::factory()->for($other)->create(['name' => 'Foreign wheat', 'brand' => 'Brand 100%_pure', 'category' => 'grains_starches']);
    Food::factory()->for($owner)->create(['name' => 'Different brand', 'brand' => 'Brand 100XApure', 'category' => 'grains_starches']);
    Food::factory()->for($owner)->create(['name' => 'Different category', 'brand' => 'Brand 100%_pure', 'category' => 'other']);
    Food::factory()->for($owner)->create(['name' => 'Archived wheat', 'archived_at' => now()]);
    Food::factory()->shared()->create(['name' => 'Retired shared food', 'archived_at' => now()]);

    Livewire::actingAs($owner)->test('pages::fitness.foods')
        ->assertDontSee(['Foreign wheat', 'Archived wheat', 'Retired shared food'])
        ->set('filterInput.search', 'បាយស')->assertSee('Bilingual rice')->assertDontSee('Owner wheat')
        ->set('filterInput.search', 'Bilingual rice')->assertSee('Bilingual rice')
        ->set('filterInput.source', 'shared')->assertSee('Bilingual rice')
        ->set('filterInput.search', '100%_')->set('filterInput.source', 'personal')->set('filterInput.category', 'grains_starches')
        ->assertSee('Owner wheat')->assertDontSee(['Foreign wheat', 'Different brand', 'Different category'])
        ->set('filterInput.category', 'invalid')->assertHasErrors('filterInput.category')->assertSee('Owner wheat')
        ->assertSee('Showing results for the last valid filters.')
        ->call('resetFilters')->set('filterInput.source', 'archived')->assertSee('Archived wheat')->assertDontSee(['Owner wheat', 'Retired shared food']);
});

test('food results paginate by name and id, and a filter change returns to page one', function () {
    $owner = User::factory()->onboarded()->create();
    $foods = Food::factory()->shared()->count(17)->create(['name' => 'Rice']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.foods')->assertSee('17 foods')
        ->assertSeeHtml('data-food-id="'.$foods[14]->id.'"')->assertDontSeeHtml('data-food-id="'.$foods[15]->id.'"');
    $page->call('gotoPage', 2)->assertSeeHtml('data-food-id="'.$foods[15]->id.'"')->assertDontSeeHtml('data-food-id="'.$foods[0]->id.'"')
        ->set('filterInput.search', 'no food matches')->assertSet('paginators.page', 1)->assertSee('No foods found')
        ->call('resetFilters')->assertSeeHtml('data-food-id="'.$foods[0]->id.'"');
});

test('private records and mutations of shared foods are non-disclosing and stale account requests are rejected', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $private = Food::factory()->for($owner)->create(['name' => 'Hidden private food']);
    $shared = Food::factory()->shared()->create();
    $stale = Livewire::actingAs($owner)->test('pages::fitness.foods')->call('editFood', $private->id);

    Livewire::actingAs($other);
    $stale->call('saveFood')->assertForbidden();
    foreach (['showDetails', 'editFood', 'duplicateFood', 'confirmArchive', 'restoreFood'] as $action) {
        Livewire::test('pages::fitness.foods')->call($action, $private->id)->assertNotFound();
    }
    foreach (['editFood', 'confirmArchive', 'restoreFood'] as $action) {
        Livewire::test('pages::fitness.foods')->call($action, $shared->id)->assertNotFound();
    }
    $this->assertDatabaseCount('foods', 2);
    expect($private->fresh()->name)->toBe('Hidden private food')->and($shared->fresh()->archived_at)->toBeNull();
});

test('food access retains sign-in, onboarding, and environment-specific email verification requirements', function () {
    $route = route('fitness.foods');
    $this->get($route)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($route)->assertRedirect(route('onboarding.index'));

    $unverified = User::factory()->onboarded()->unverified()->create();
    app()->detectEnvironment(fn (): string => 'production');
    $this->actingAs($unverified)->get($route)->assertRedirect(route('verification.notice'));
    app()->detectEnvironment(fn (): string => 'local');
    $this->get($route)->assertOk();
    expect($unverified->fresh()->email_verified_at)->toBeNull();
});

test('account deletion cascades personal foods and shared catalog keys remain unique', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $personal = Food::factory()->for($owner)->create();
    $unrelated = Food::factory()->for($other)->create();
    $shared = Food::factory()->shared()->create(['catalog_key' => 'shared-fixture']);

    $owner->delete();
    $this->assertModelMissing($personal);
    $this->assertModelExists($unrelated);
    $this->assertModelExists($shared);
    expect(fn () => Food::factory()->shared()->create(['catalog_key' => 'shared-fixture']))->toThrow(QueryException::class);
});

test('food library visibility can be changed independently with Khmer navigation and authorized direct access', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $food = Food::factory()->for($owner)->create(['name' => 'Personal rice', 'name_km' => 'បាយផ្ទាល់ខ្លួន']);
    $destination = route('fitness.foods');
    $this->actingAs($owner)->get(route('fitness.index'))->assertSee($destination)->assertSeeText('បណ្ណាល័យអាហារ');
    $settings = Livewire::test('pages::settings.modules')->assertSet('visibility.food_library', true);
    $settings->call('saveVisibility', 'food_library', false)->assertReturned(true);
    expect(app(FeatureRegistry::class)->visibleTo($owner))->not->toHaveKey(FeatureRegistry::FOOD_LIBRARY);
    $this->get(route('dashboard'))->assertDontSee($destination);
    $this->get(route('fitness.index'))->assertDontSee($destination)->assertSee(route('fitness.workouts'));
    $this->get($destination)->assertOk()->assertSeeText('បាយផ្ទាល់ខ្លួន');
    $this->assertModelExists($food);
    $settings->call('saveVisibility', 'food_library', true)->assertReturned(true);
    $this->get(route('fitness.index'))->assertSee($destination);
});
