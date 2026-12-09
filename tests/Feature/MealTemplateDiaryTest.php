<?php

use App\Actions\ManageFoodDiaryEntry;
use App\Actions\ManageMealTemplate;
use App\Models\Food;
use App\Models\FoodDiaryEntry;
use App\Models\FoodServing;
use App\Models\MealTemplate;
use App\Models\User;
use App\Support\FoodDiaryTotals;
use App\Support\NutritionAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function addDiaryTemplateItem(MealTemplate $template, Food $food, ?FoodServing $serving = null): void
{
    app(ManageMealTemplate::class)->saveItem($template->user, $template->id, $template->revision, null, [
        'food_id' => $food->id, 'food_version' => $food->refresh()->snapshot(),
        'serving_id' => $serving?->id, 'serving_version' => $serving?->refresh()->snapshot(),
    ], $serving === null ? '100' : '1', $serving === null ? 'g' : 'portion');
    $template->refresh();
}

test('selected diary rows on different pages become ordered historical template items', function () {
    $owner = User::factory()->onboarded()->create();
    $date = '2026-12-02';
    $food = Food::factory()->for($owner)->create(['name' => 'Historical food', 'calories_kcal' => '99.125']);
    $fixture = FoodDiaryEntry::factory()->for($owner)->state(['meal_type' => 'lunch', 'diary_date' => $date]);
    $first = $fixture->for($food)->create([
        'quantity' => '12.125', 'equivalent_amount' => '12.125',
        'calories_kcal' => '12.019', 'protein_g' => null, 'fat_g' => '0', 'notes' => 'Diary notes',
    ]);
    $fixture->count(8)->create();
    $last = $fixture->create();
    $food->forceFill(['calories_kcal' => '300', 'archived_at' => now()])->save();
    $food->delete();
    $first->refresh();
    expect($first->food_id)->toBeNull();

    Livewire::actingAs($owner)->withQueryParams(['date' => $date])->test('pages::fitness.nutrition')
        ->assertSeeText('Save as template')
        ->call('openTemplateCapture', 'lunch')
        ->call('saveMealTemplate')->assertHasErrors('draft.name')
        ->set('draft.name', '  Saved lunch  ')->call('saveMealTemplate')->assertHasErrors('templateEntries')
        ->call('setTemplateEntry', $first->id, $first->snapshot(), true)
        ->call('setPage', 2, 'templateEntriesPage')
        ->call('setTemplateEntry', $last->id, $last->snapshot(), true)
        ->assertSeeText('2 entries selected')->call('saveMealTemplate')
        ->assertHasNoErrors()->assertSet('editorBaseline', null)->assertSet('captureSelection', [])->assertSet('draft', []);

    $template = $owner->mealTemplates()->sole();
    [$item, $next] = $template->items;
    expect($template->name)->toBe('Saved lunch')
        ->and($item->food_id)->toBeNull()->and($item->sourceState())->toBe('unavailable')
        ->and($item->food_snapshot)->toBe($first->food_snapshot)->and($item->quantity)->toBe('12.125')
        ->and($item->calories_kcal)->toBe('12.019')->and($item->is_estimated)->toBeTrue()
        ->and($item->protein_g)->toBeNull()->and($item->fat_g)->toBe('0.000')
        ->and($next->food_id)->toBe($last->food_id)
        ->and($owner->foodDiaryEntries()->find($first->id)->notes)->toBe('Diary notes')
        ->and($owner->foodDiaryEntries()->count())->toBe(10);
});

test('capturing rejects foreign and stale entries and replays a saved template without duplication', function () {
    $owner = User::factory()->onboarded()->create();
    $date = '2026-12-02';
    $entry = FoodDiaryEntry::factory()->for($owner)->create(['diary_date' => $date]);
    $foreign = FoodDiaryEntry::factory()->create(['diary_date' => $date]);
    Livewire::actingAs($owner)->withQueryParams(['date' => $date])->test('pages::fitness.nutrition')
        ->call('openTemplateCapture', 'breakfast')->call('setTemplateEntry', $foreign->id, $foreign->snapshot(), true)
        ->assertStatus(404);

    $page = Livewire::withQueryParams(['date' => $date])->test('pages::fitness.nutrition')
        ->call('openTemplateCapture', 'breakfast')->call('setTemplateEntry', $entry->id, $entry->snapshot(), true)
        ->set('draft.name', 'Breakfast');
    $token = $page->get('editorBaseline')['templateToken'];
    $entry->increment('revision');
    $page->call('saveMealTemplate')->assertHasErrors('templateEntries');
    expect($owner->mealTemplates()->count())->toBe(0);

    $selection = [$entry->id => $entry->refresh()->snapshot()];
    $action = app(ManageMealTemplate::class);
    $saved = $action->captureMeal($owner, $date, 'breakfast', 'Breakfast', $token, $selection);
    $replayed = $action->captureMeal($owner, $date, 'breakfast', 'Second name', $token, []);
    expect($replayed->id)->toBe($saved->id)->and($saved->items()->count())->toBe(1);
});

test('the active private picker previews fractional portions and logs ordinary diary entries used by summaries', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 09:00:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $date = $owner->preferences->localDate()->toDateString();
    $template = MealTemplate::factory()->for($owner)->create(['name' => 'Lunch 100%']);
    MealTemplate::factory()->for($owner)->create(['name' => 'Lunch 100x']);
    MealTemplate::factory()->for($owner)->create(['name' => 'Archived 100%', 'archived_at' => now()]);
    MealTemplate::factory()->create(['name' => 'Foreign 100%']);
    $food = Food::factory()->shared()->create(['name' => 'Porridge', 'calories_kcal' => '100', 'fat_g' => '0', 'is_estimated' => false]);
    $portion = FoodServing::factory()->for($food)->for($owner)->create(['name' => 'Bowl', 'equivalent_amount' => '150']);
    addDiaryTemplateItem($template, $food, $portion);
    addDiaryTemplateItem($template, Food::factory()->shared()->create(['calories_kcal' => '123', 'protein_g' => '14']));
    [$first, $second] = $template->items;

    Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('openTemplatePicker', 'lunch')
        ->set('templateSearch', '100%')->assertSeeText('Lunch 100%')
        ->assertDontSeeText(['Lunch 100x', 'Archived 100%', 'Foreign 100%'])
        ->call('chooseTemplate', $template->id)->assertSeeText(['Log to Lunch on 09/12/2026', 'Bowl', 'Portions'])
        ->set('templateQuantities.'.$first->id, '0.375')->assertSeeText(['56.25 kcal', '179.25 kcal', 'Unknown', 'Estimated'])
        ->set('templateQuantities.'.$second->id, '0.0001')->call('logMealTemplate')->assertHasErrors('templateQuantities.'.$second->id)
        ->set('templateQuantities.'.$second->id, '100')->call('logMealTemplate')->assertHasNoErrors()
        ->assertSet('editorBaseline', null)->assertSeeText('179.25 kcal');

    [$logged, $other] = $owner->foodDiaryEntries()->orderBy('id')->get();
    expect($logged->meal_type)->toBe('lunch')->and($logged->diary_date->toDateString())->toBe($date)
        ->and($logged->quantity)->toBe('0.375')->and($logged->food_serving_id)->toBe($portion->id)
        ->and($logged->serving_snapshot)->toBe($first->serving_snapshot)->and($logged->equivalent_amount)->toBe('56.250000')
        ->and($logged->protein_g)->toBeNull()->and($logged->fat_g)->toBe('0.000')->and($logged->is_estimated)->toBeTrue()
        ->and($other->protein_g)->toBe('14.000')->and($first->refresh()->quantity)->toBe('1.000');

    $totals = FoodDiaryTotals::forDay($owner->foodDiaryEntries()->getQuery()->where('diary_date', $date))['day'];
    foreach (['dashboard', 'fitness.index'] as $route) {
        $response = $this->actingAs($owner)->get(route($route))->assertOk()->assertSeeText('179.25 kcal');
        expect($response['fitness']['foodDiary']['totals'])->toBe($totals);
    }
    $day = CarbonImmutable::parse($date);
    $report = NutritionAnalytics::report($owner, ['start' => $day, 'end' => $day]);
    expect($report['days'][$date]['totals'])->toBe($totals)
        ->and($totals['nutrients']['protein_g'])->toBe(['amount' => '14.000', 'incomplete' => true]);
});

test('a changed or unavailable source blocks the whole batch until the template is explicitly reviewed or repaired', function () {
    $owner = User::factory()->onboarded()->create();
    $template = MealTemplate::factory()->for($owner)->create();
    addDiaryTemplateItem($template, Food::factory()->shared()->create());
    $changed = Food::factory()->for($owner)->create(['calories_kcal' => '50']);
    addDiaryTemplateItem($template, $changed);
    $item = $template->items()->where('food_id', $changed->id)->sole();
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition')
        ->call('openTemplatePicker', 'dinner')->call('chooseTemplate', $template->id);
    $changed->forceFill(['calories_kcal' => '90'])->save();
    $page->call('logMealTemplate')->assertHasErrors('template')->assertSeeText('Source changed')
        ->assertSee(route('fitness.nutrition.templates.show', ['templateId' => $template->id]));
    expect($owner->foodDiaryEntries()->count())->toBe(0)->and(DB::table('meal_template_log_batches')->count())->toBe(0);

    $changed->forceFill(['archived_at' => now()])->save();
    $page->call('$refresh')->assertSeeText('Source unavailable')->call('logMealTemplate')->assertHasErrors('template');
    $changed->forceFill(['archived_at' => null])->save();
    Livewire::test('pages::fitness.meal-template', ['templateId' => $template->id])
        ->call('editItem', $item->id)->call('reviewSources')->call('save')->assertHasNoErrors();
    $page->call('logMealTemplate')->assertHasErrors('template')->assertSeeText('This template changed. Reopen the preview before logging.')
        ->call('backToTemplatePicker')->call('chooseTemplate', $template->id)
        ->call('logMealTemplate')->assertHasNoErrors();
    expect($owner->foodDiaryEntries()->count())->toBe(2)
        ->and($owner->foodDiaryEntries()->where('food_id', $changed->id)->sole()->calories_kcal)->toBe('90.000');
});

test('logging rejects foreign and archived templates, rolls back incomplete batches and keeps durable replay protection', function () {
    $owner = User::factory()->onboarded()->create();
    $template = MealTemplate::factory()->for($owner)->create();
    $foreign = MealTemplate::factory()->create();
    $archived = MealTemplate::factory()->for($owner)->create(['archived_at' => now()]);
    for ($i = 0; $i < 2; $i++) {
        addDiaryTemplateItem($template, Food::factory()->shared()->create());
    }
    foreach ([$foreign, $archived] as $denied) {
        Livewire::actingAs($owner)->test('pages::fitness.nutrition')->call('openTemplatePicker', 'snacks')
            ->call('chooseTemplate', $denied->id)->assertStatus(404);
    }
    $date = $owner->preferences->localDate()->toDateString();
    $token = (string) Str::uuid();
    $action = app(ManageFoodDiaryEntry::class);
    [$first, $second] = $template->items()->pluck('id');
    $attempt = fn (string $quantity) => $action->logTemplate(
        $owner, $date, 'snacks', $template->id, $template->revision, $token, [$first => '10', $second => $quantity],
    );

    $existing = FoodDiaryEntry::factory()->for($owner)->create(['diary_date' => $date, 'meal_type' => 'snacks']);
    expect(fn () => $attempt('0'))->toThrow(ValidationException::class);
    expect($owner->foodDiaryEntries()->pluck('id')->all())->toBe([$existing->id])
        ->and(DB::table('meal_template_log_batches')->count())->toBe(0);
    $attempt('10');
    $attempt('15');
    expect($owner->foodDiaryEntries()->count())->toBe(3)->and(DB::table('meal_template_log_batches')->count())->toBe(1);
    $owner->foodDiaryEntries()->whereKeyNot($existing->id)->delete();
    $attempt('5');
    expect($owner->foodDiaryEntries()->count())->toBe(1);
    $owner->delete();
    expect(DB::table('meal_template_log_batches')->count())->toBe(0);
});

test('meal template actions render in Khmer and reject stale Livewire requests after account switching', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $this->actingAs($owner)->get(route('fitness.nutrition'))->assertOk()->assertSeeText('ប្រើគំរូ');
    app()->setLocale('km');
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition')
        ->call('openTemplatePicker', 'breakfast')->assertSeeText('ប្រើគំរូ')->assertSeeText('ស្វែងរកគំរូ');

    Auth::login(User::factory()->onboarded()->create());
    $page->call('chooseTemplate', 1)->assertForbidden();
});
