<?php

use App\Models\Food;
use App\Models\FoodDiaryEntry;
use App\Models\NutritionTarget;
use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\FoodDiaryTotals;
use App\Support\NutritionAnalytics;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

test('both dashboards show only local today with diary totals and qualified targets', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05T01:00:00+00:00'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $entries = FoodDiaryEntry::factory()->for($owner);
    $entries->create(['diary_date' => '2026-12-04', 'calories_kcal' => '123.456', 'protein_g' => '0', 'carbohydrates_g' => '17.001']);
    $entries->create(['diary_date' => '2026-12-04', 'calories_kcal' => '76.545', 'protein_g' => '0']);
    $entries->create(['diary_date' => '2026-12-05', 'calories_kcal' => '765432']);
    FoodDiaryEntry::factory()->for($other)->create(['diary_date' => '2026-12-04', 'calories_kcal' => '564321']);
    NutritionTarget::factory()->for($owner)->create([
        'effective_from' => '2026-12-03', 'calories_kcal' => '190', 'protein_g' => '40', 'carbohydrates_g' => '90', 'fat_g' => '55',
    ]);
    NutritionTarget::factory()->for($owner)->create(['effective_from' => '2026-12-05', 'calories_kcal' => '9876']);
    NutritionTarget::factory()->for($other)->create(['effective_from' => '2026-12-04', 'calories_kcal' => '6789']);

    foreach (['dashboard', 'fitness.index'] as $route) {
        $response = $this->actingAs($owner)->get(route($route))->assertOk()
            ->assertSeeText([
                '04/12/2026', '2 food entries', '200.001 kcal', '0 g', 'Unknown', '17.001 g', 'Known subtotal · incomplete',
                '10.001 kcal above target', '40 g remaining', 'Includes estimates', 'Logged so far today.',
            ])
            ->assertDontSeeText(['765432', '564321', '9876', '6789']);
        $summary = $response['fitness']['foodDiary'];
        expect($summary['totals'])->toBe(FoodDiaryTotals::forDay($owner->foodDiaryEntries()->getQuery()->where('diary_date', '2026-12-04'))['day']);
        $card = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8')->querySelector('[data-fitness-module="nutrition"]');
        expect($card->querySelector('[data-nutrition-target="protein_g"] progress')->getAttribute('aria-valuetext'))->toBe('0% of target')
            ->and($card->querySelector('[data-nutrition-target="calories_kcal"] progress')->getAttribute('aria-valuetext'))->toBe('105.3% of target')
            ->and($card->querySelector('[data-nutrition-target="carbohydrates_g"] progress'))->toBeNull()
            ->and($card->querySelector('[data-nutrition-target="fat_g"] progress'))->toBeNull();
    }
});

test('the workspace reuses seven days of intake and effective targets while the main dashboard reads only today', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $entries = FoodDiaryEntry::factory()->for($owner);
    $entries->create(['diary_date' => '2026-11-27', 'calories_kcal' => '789', 'protein_g' => '40']);
    $entries->create(['diary_date' => '2026-11-28', 'calories_kcal' => '0']);
    $entries->create(['diary_date' => '2026-12-01', 'calories_kcal' => null, 'protein_g' => '24']);
    $entries->create(['diary_date' => '2026-12-04', 'calories_kcal' => '160.001', 'protein_g' => '32']);
    $targets = NutritionTarget::factory()->for($owner);
    $targets->create(['effective_from' => '2026-11-20', 'calories_kcal' => '400']);
    $targets->create(['effective_from' => '2026-11-30', 'calories_kcal' => '350']);
    $targets->create(['effective_from' => '2026-11-30', 'calories_kcal' => '300']);
    $targets->create(['effective_from' => '2026-12-02', 'calories_kcal' => null]);
    $targets->create(['effective_from' => '2026-12-03', 'calories_kcal' => '250']);

    $this->actingAs($owner);
    foreach (['dashboard' => 1, 'fitness.index' => 2] as $route => $targetQueries) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get(route($route))->assertOk();
        $queries = collect(DB::getQueryLog());
        DB::disableQueryLog();
        $diaryQuery = $queries->first(fn ($query) => str_contains($query['query'], 'food_diary_entries'));
        expect($queries->filter(fn ($query) => str_contains($query['query'], 'food_diary_entries')))->toHaveCount(1)
            ->and($queries->filter(fn ($query) => str_contains($query['query'], 'nutrition_targets')))->toHaveCount($targetQueries);
        expect($diaryQuery['query'])->not->toContain('food_snapshot', 'serving_snapshot')
            ->and(array_values(array_filter($diaryQuery['bindings'], 'is_string')))
            ->toBe($route === 'dashboard' ? ['2026-12-04'] : ['2026-11-28', '2026-12-04']);
        if ($route === 'dashboard') {
            $response->assertDontSeeHtml('data-fitness-nutrition-week');
        }
    }

    $response->assertSeeText(['80.001 kcal', '28 g', '2 complete logged days', 'Logged on 3 of 7 days', '42.9%', 'View chart data and targets'])
        ->assertSee(route('fitness.nutrition.analytics'))->assertDontSeeText('789 kcal');
    $week = $response['fitness']['foodDiary']['week'];
    $report = NutritionAnalytics::report($owner, $week['period']);
    expect($week['days'])->toHaveCount(7)
        ->and($week['coverage'])->toEqual($report['coverage'])
        ->and($week['averages'])->toEqual(array_map(fn ($average) => $average['current'], $report['averages']))
        ->and(array_map(fn ($day) => $day['targets']['calories_kcal'] ?? null, array_values($week['days'])))
        ->toBe(['400.000', '400.000', '300.000', '300.000', null, '250.000', '250.000']);
});

test('dashboard states keep empty intake and stopped targets distinct', function () {
    $this->freezeTime();
    $owner = User::factory()->onboarded()->create();
    $date = $owner->preferences->localDate()->toDateString();
    $this->actingAs($owner)->get(route('dashboard'))->assertOk()
        ->assertSeeText(['0 food entries', 'No food logged for this date.', 'No targets apply to this date.'])
        ->assertDontSeeHtml('data-nutrition-target=');

    NutritionTarget::factory()->for($owner)->create(['effective_from' => $date, 'calories_kcal' => '500']);
    $this->get(route('dashboard'))->assertSeeText(['No food logged for this date.', 'Target 500 kcal'])->assertDontSeeHtml('<progress');

    FoodDiaryEntry::factory()->for($owner)->create(['diary_date' => $date, 'calories_kcal' => '0']);
    NutritionTarget::factory()->for($owner)->create(['effective_from' => $date, 'calories_kcal' => null]);
    $this->get(route('dashboard'))->assertSeeText(['1 food entry', '0 kcal', 'No targets apply to this date.'])
        ->assertDontSeeHtml('data-nutrition-target=')->assertDontSeeText('No food logged for this date.');
});

test('the next dashboard read reflects diary corrections within the workspace window', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00'));
    $owner = User::factory()->onboarded()->create();
    $entry = FoodDiaryEntry::factory()->for($owner)->create(['diary_date' => '2026-12-05']);
    $this->actingAs($owner)->get(route('dashboard'))->assertSeeText('130 kcal');

    Livewire::actingAs($owner)->test('pages::fitness.food-history')
        ->call('editEntry', $entry->id)->set('draft.quantity', '50')->set('draft.diary_date', '2026-12-04')
        ->call('saveEntry')->assertHasNoErrors();

    $this->get(route('dashboard'))->assertSeeText('No food logged for this date.')->assertDontSeeText('130 kcal');
    $this->get(route('fitness.index'))->assertSeeText(['Logged on 1 of 7 days', '65 kcal'])->assertDontSeeText('130 kcal');
});

test('hiding the diary or domain skips both dashboard nutrition queries while authorized direct access remains', function (string $hidden) {
    $this->freezeTime();
    $owner = User::factory()->onboarded()->create();
    FoodDiaryEntry::factory()->for($owner)->create(['calories_kcal' => '251.125']);
    NutritionTarget::factory()->for($owner)->create();
    $registry = app(FeatureRegistry::class);
    $registry->setVisibility($owner, $hidden, false);
    $shortcut = route('fitness.nutrition', ['action' => 'log']);

    DB::flushQueryLog();
    DB::enableQueryLog();
    foreach (['dashboard', 'fitness.index'] as $route) {
        $this->actingAs($owner)->get(route($route))->assertOk()
            ->assertDontSeeHtml('data-fitness-module="nutrition"')->assertDontSeeText(['251.125 kcal', 'Log food'])
            ->assertDontSee($shortcut)->assertDontSee(route('fitness.nutrition.analytics'));
    }
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($queries->filter(fn ($sql) => str_contains($sql, 'food_diary_entries') || str_contains($sql, 'nutrition_targets')))->toBeEmpty();
    $this->get($shortcut)->assertOk()->assertSeeText('251.125 kcal')->assertDontSeeHtml('wire:init="startQuickLog"');
    $this->get(route('fitness.nutrition.analytics'))->assertOk();

    $registry->setVisibility($owner, $hidden, true);
    $this->get(route('dashboard'))->assertSeeHtml('data-fitness-module="nutrition"');
})->with([FeatureRegistry::FOOD_DIARY, FeatureRegistry::HEALTH_FITNESS]);

test('the food library and the diary keep independent workspace visibility', function () {
    $owner = User::factory()->onboarded()->create();
    $registry = app(FeatureRegistry::class);
    $registry->setVisibility($owner, FeatureRegistry::FOOD_LIBRARY, false);

    $this->actingAs($owner)->get(route('fitness.index'))->assertOk()
        ->assertSeeHtml('data-fitness-module="nutrition"')->assertDontSeeHtml('data-fitness-module="foods"');
    $this->get(route('fitness.foods'))->assertOk();
    $registry->setVisibility($owner, FeatureRegistry::FOOD_LIBRARY, true);
    $registry->setVisibility($owner, FeatureRegistry::FOOD_DIARY, false);
    $this->get(route('fitness.index'))->assertSeeHtml('data-fitness-module="foods"')->assertDontSeeHtml('data-fitness-module="nutrition"');
});

test('diary and target policies control exposure independently of the visible module settings', function () {
    $owner = User::factory()->onboarded()->create();
    NutritionTarget::factory()->for($owner)->create();
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && $arguments === [NutritionTarget::class] ? false : null);

    foreach (['dashboard', 'fitness.index'] as $route) {
        $this->actingAs($owner)->get(route($route))->assertOk()
            ->assertSeeHtml('data-fitness-module="nutrition"')->assertDontSeeHtml('data-nutrition-target=');
    }

    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && $arguments === [FoodDiaryEntry::class] ? false : null);
    $this->get(route('dashboard'))->assertOk()->assertDontSeeHtml('data-fitness-module="nutrition"');
    $this->get(route('fitness.index'))->assertOk()->assertDontSeeHtml('data-fitness-module="nutrition"');
    $this->get(route('fitness.nutrition'))->assertForbidden();
});

test('quick logging opens the protected picker and requires an explicit meal before saving', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $food = Food::factory()->shared()->create();
    $params = ['action' => 'log'];
    $link = route('fitness.nutrition', $params);

    $this->get($link)->assertRedirect(route('login'));
    $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee($link);
    $this->get(route('fitness.index'))->assertSee($link);
    $this->get($link)->assertOk()->assertSeeHtml('wire:init="startQuickLog"');
    $this->get(route('fitness.nutrition', ['action' => ['log']]))->assertOk()->assertDontSeeHtml('wire:init="startQuickLog"');
    $this->get(route('fitness.nutrition', [...$params, 'date' => '2026-12-03']))->assertOk()->assertDontSeeHtml('wire:init="startQuickLog"');
    $page = Livewire::actingAs($owner)->withQueryParams($params)->test('pages::fitness.nutrition')
        ->assertSet('diaryDate', '2026-12-04')->assertSet('openShortcut', true)->call('startQuickLog')
        ->assertSet('openShortcut', false)->assertSet('choosingFood', true)->assertDispatched('modal-show', name: 'diary-entry')
        ->call('selectFood', $food->id)->assertSet('draft.meal_type', '')->assertSee('Choose a meal')
        ->call('startQuickLog')->assertSet('choosingFood', false)
        ->call('saveEntry')->assertHasErrors(['draft.meal_type' => 'required']);
    $this->assertDatabaseEmpty('food_diary_entries');

    $page->set('draft.meal_type', 'lunch')->call('saveEntry')->assertHasNoErrors()->assertSet('editorBaseline', null);
    $this->assertDatabaseHas('food_diary_entries', ['user_id' => $owner->id, 'diary_date' => '2026-12-04', 'meal_type' => 'lunch']);
});

test('an otherwise readable diary blocks quick logging when its create policy denies access', function () {
    $owner = User::factory()->onboarded()->create();
    $params = ['action' => 'log'];
    $page = Livewire::actingAs($owner)->withQueryParams($params)->test('pages::fitness.nutrition')->assertSet('openShortcut', true);
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'create' && $arguments === [FoodDiaryEntry::class] ? false : null);

    $this->get(route('dashboard'))->assertOk()->assertSeeHtml('data-fitness-module="nutrition"')->assertDontSee(route('fitness.nutrition', $params));
    $this->get(route('fitness.nutrition', $params))->assertOk()->assertDontSeeHtml('wire:init="startQuickLog"');
    $page->call('startQuickLog')->assertForbidden();
    $this->assertDatabaseEmpty('food_diary_entries');
});
