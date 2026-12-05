<?php

use App\Actions\ManageNutritionTarget;
use App\Models\FoodDiaryEntry;
use App\Models\NutritionTarget;
use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\FoodDiaryTotals;
use App\Support\MeasurementAnalytics;
use App\Support\NutritionAnalytics;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;

function nutritionPeriod(string $start, string $end): array
{
    return ['start' => MeasurementAnalytics::civilDate($start), 'end' => MeasurementAnalytics::civilDate($end)];
}

test('nutrition analytics reuse exact diary totals and independent complete-day denominators', function () {
    $owner = User::factory()->onboarded()->create();
    $entries = FoodDiaryEntry::factory()->for($owner);
    $entries->create(['diary_date' => '2026-05-10', 'calories_kcal' => '900000000000.001', 'protein_g' => '0']);
    $entries->create(['diary_date' => '2026-05-10', 'calories_kcal' => '0.002', 'protein_g' => '1.001']);
    $entries->create(['diary_date' => '2026-05-11', 'calories_kcal' => '0', 'protein_g' => '0']);
    $entries->create(['diary_date' => '2026-05-12', 'calories_kcal' => '3.123', 'carbohydrates_g' => '5.125', 'fat_g' => '0.001']);
    $entries->create(['diary_date' => '2026-05-12', 'calories_kcal' => null, 'carbohydrates_g' => '1']);
    $entries->create(['diary_date' => '2026-05-14', 'calories_kcal' => '0.001', 'carbohydrates_g' => '0', 'fat_g' => '0']);
    $entries->create(['diary_date' => '2026-05-09', 'calories_kcal' => '100', 'protein_g' => '0']);
    $entries->create(['diary_date' => '2026-05-04', 'calories_kcal' => '9000']);
    $entries->create(['diary_date' => '2026-05-15', 'calories_kcal' => '9000']);
    FoodDiaryEntry::factory()->create(['diary_date' => '2026-05-14', 'calories_kcal' => '9000']);

    $period = nutritionPeriod('2026-05-10', '2026-05-14');
    $report = NutritionAnalytics::report($owner, $period);
    foreach ($report['days'] as $date => $day) {
        expect($day['totals'])->toBe(FoodDiaryTotals::forDay($owner->foodDiaryEntries()->getQuery()->where('diary_date', $date))['day']);
    }
    expect($report['days']['2026-05-10']['totals']['nutrients']['calories_kcal']['amount'])->toBe('900000000000.003')
        ->and($report['days']['2026-05-12']['totals']['nutrients']['calories_kcal'])->toBe(['amount' => '3.123', 'incomplete' => true])
        ->and($report['days']['2026-05-13']['totals']['count'])->toBe(0)
        ->and($report['coverage'])->toMatchArray(['calendar' => 5, 'logged' => 4, 'missing' => 1])
        ->and($report['previousCoverage'])->toMatchArray(['calendar' => 5, 'logged' => 1, 'missing' => 4])
        ->and(NutritionAnalytics::number($report['coverageChange']['amount']))->toBe('60')
        ->and(NutritionAnalytics::number($report['coverageChange']['relative']))->toBe('300');

    $averages = $report['averages'];
    foreach ([
        'calories_kcal' => ['300000000000.001', 3],
        'protein_g' => ['0.501', 2],
        'carbohydrates_g' => ['3.063', 2],
        'fat_g' => ['0', 1],
    ] as $field => [$mean, $count]) {
        expect(NutritionAnalytics::number($averages[$field]['current']['average']))->toBe($mean)
            ->and($averages[$field]['current']['days'])->toBe($count);
    }

    expect(NutritionAnalytics::number($averages['calories_kcal']['previous']['average']))->toBe('100')
        ->and($averages['calories_kcal']['previous']['days'])->toBe(1)
        ->and($averages['protein_g']['change']['relative'])->toBeNull()
        ->and($averages['fat_g']['previous']['average'])->toBeNull()
        ->and($averages['fat_g']['change']['amount'])->toBeNull();
});

test('historical revisions produce target-weighted comparisons over complete matched days only', function () {
    $owner = User::factory()->onboarded()->create();
    $entries = FoodDiaryEntry::factory()->for($owner);
    $targets = NutritionTarget::factory()->for($owner);
    $targets->create(['effective_from' => '2026-04-25', 'calories_kcal' => '100']);
    $targets->create(['effective_from' => '2026-05-02', 'calories_kcal' => '200']);
    $targets->create(['effective_from' => '2026-05-02', 'calories_kcal' => '300']);
    $targets->create(['effective_from' => '2026-05-03', 'calories_kcal' => null]);
    $targets->create(['effective_from' => '2026-05-04', 'calories_kcal' => '400']);
    $targets->create(['effective_from' => '2026-05-05', 'calories_kcal' => null, 'protein_g' => '60']);
    $targets->create(['effective_from' => '2026-05-06', 'calories_kcal' => '200']);
    $targets->create(['effective_from' => '2026-05-07', 'calories_kcal' => '999']);
    NutritionTarget::factory()->create(['effective_from' => '2026-05-02', 'calories_kcal' => '9000']);
    foreach (['01' => '50', '02' => '300', '03' => '1000', '04' => '150', '05' => '1000', '06' => '0'] as $date => $value) {
        $entries->create(['diary_date' => '2026-05-'.str_pad((string) $date, 2, '0', STR_PAD_LEFT), 'calories_kcal' => $value]);
    }
    $entries->create(['diary_date' => '2026-05-04', 'calories_kcal' => null]);

    $period = nutritionPeriod('2026-05-01', '2026-05-06');
    $report = NutritionAnalytics::report($owner, $period);
    $days = $report['days'];
    expect($days['2026-05-01']['targets']['calories_kcal'])->toBe('100.000')
        ->and($days['2026-05-02']['targets']['calories_kcal'])->toBe('300.000')
        ->and($days['2026-05-03']['targets'])->toBe([])
        ->and($days['2026-05-05']['targets'])->toBe(['protein_g' => '60.000'])
        ->and($days['2026-05-06']['targets']['calories_kcal'])->toBe('200.000');

    $match = $report['targets']['calories_kcal'];
    expect($match['days'])->toBe(3)
        ->and(NutritionAnalytics::number($match['logged']))->toBe('116.667')
        ->and(NutritionAnalytics::number($match['target']))->toBe('200')
        ->and(NutritionAnalytics::number($match['percent'], 1))->toBe('58.3')
        ->and($report['targets']['protein_g']['percent'])->toBeNull();
    $trend = NutritionAnalytics::trend($period, $days, 'calories_kcal');
    expect($trend[3]['subtotal'])->toBe('150.000')->and($trend[3]['matched']['days'])->toBe(0)
        ->and($trend[5]['matched']['days'])->toBe(1);
});

test('weekly buckets retain partial boundaries, complete-day counts and separately matched target averages', function () {
    $owner = User::factory()->onboarded()->create();
    $entries = FoodDiaryEntry::factory()->for($owner);
    $entries->create(['diary_date' => '2026-05-06', 'calories_kcal' => '20']);
    $entries->create(['diary_date' => '2026-05-07', 'calories_kcal' => '0']);
    $entries->create(['diary_date' => '2026-05-08', 'calories_kcal' => '4']);
    $entries->create(['diary_date' => '2026-05-08', 'calories_kcal' => null]);
    $entries->create(['diary_date' => '2026-05-10', 'calories_kcal' => '30']);
    $entries->create(['diary_date' => '2026-06-10', 'calories_kcal' => '150.001']);
    NutritionTarget::factory()->for($owner)->create(['effective_from' => '2026-05-07', 'calories_kcal' => '15']);

    $period = nutritionPeriod('2026-05-06', '2026-06-10');
    $report = NutritionAnalytics::report($owner, $period);
    $trend = NutritionAnalytics::trend($period, $report['days'], 'calories_kcal');

    expect($trend)->toHaveCount(6);
    expect($trend[0]['start']->toDateString())->toBe('2026-05-06')
        ->and($trend[0]['end']->toDateString())->toBe('2026-05-10')
        ->and($trend[0]['partial'])->toBeTrue()
        ->and($trend[0]['incompleteDays'])->toBe(1)
        ->and($trend[0]['loggedDays'])->toBe(4)
        ->and($trend[0]['intake']['days'])->toBe(3)
        ->and(NutritionAnalytics::number($trend[0]['intake']['average']))->toBe('16.667')
        ->and($trend[0]['matched']['days'])->toBe(2)
        ->and(NutritionAnalytics::number($trend[0]['matched']['logged']))->toBe('15')
        ->and(NutritionAnalytics::number($trend[0]['matched']['target']))->toBe('15')
        ->and($trend[1]['intake']['average'])->toBeNull()
        ->and($trend[5]['partial'])->toBeTrue()
        ->and($trend[5]['end']->toDateString())->toBe('2026-06-10');
});

test('the reactive range defaults to local today, clamps custom input and retains the last valid results', function () {
    $this->travelTo(Carbon::parse('2026-12-05T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition-analytics')
        ->assertSee(['05/11/2026', '04/12/2026', 'No food logged in this period.'])
        ->set('rangeInput.preset', '14')->assertSet('range.preset', '14')
        ->set('rangeInput.preset', 'custom')->assertSet('rangePending', 'incomplete')->assertSet('range.preset', '14')
        ->set('rangeInput.start', '2025-12-04')->set('rangeInput.end', '2026-12-04')
        ->assertSet('range.preset', 'custom')->assertHasNoErrors()->assertSee('366')
        ->set('rangeInput.start', '2025-12-03')->assertHasErrors('rangeInput.end')->assertSet('range.start', '2025-12-04')
        ->set('rangeInput.start', '2026-12-04')->set('rangeInput.end', '2026-12-05')->assertHasErrors('rangeInput.end')
        ->set('rangeInput.end', '2026-12-03')->assertHasErrors('rangeInput.end')->assertSet('range.start', '2026-12-04')
        ->call('resetRange')->assertHasNoErrors()->assertSet('range.preset', '30');

    $page->set('nutrientInput', 'protein_g')->assertSet('nutrient', 'protein_g')
        ->set('nutrientInput', 'other')->assertHasErrors('nutrientInput')->assertSet('nutrient', 'protein_g');
    expect(fn () => NutritionAnalytics::report($owner, nutritionPeriod('2025-12-03', '2026-12-04')))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => NutritionAnalytics::report($owner, nutritionPeriod('2026-12-04', '2026-12-05')))
        ->toThrow(InvalidArgumentException::class);
});

test('chart data and the logging calendar preserve gaps, known zero, unknown values and incomplete subtotals', function () {
    $owner = User::factory()->onboarded()->create();
    $entries = FoodDiaryEntry::factory()->for($owner);
    $entries->create(['diary_date' => '2026-06-01', 'calories_kcal' => '0']);
    $entries->create(['diary_date' => '2026-06-03', 'calories_kcal' => null]);
    $entries->create(['diary_date' => '2026-06-04', 'calories_kcal' => '12.125']);
    $entries->create(['diary_date' => '2026-06-04', 'calories_kcal' => null]);
    $entries->create(['diary_date' => '2026-06-05', 'calories_kcal' => '40']);
    NutritionTarget::factory()->for($owner)->create(['effective_from' => '2026-05-31', 'calories_kcal' => '50']);

    Livewire::actingAs($owner)->test('pages::fitness.nutrition-analytics')
        ->set('rangeInput', ['preset' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-05'])
        ->assertSee(['View chart data and targets', 'Known subtotal · incomplete', 'Unknown', 'No food logged', '0 kcal', '12.125 kcal', '50 kcal', 'Includes estimates'])
        ->assertSeeHtml('wire:key="nutrition-intake-chart-reading-2026-06-01"')
        ->assertDontSeeHtml('wire:key="nutrition-intake-chart-reading-2026-06-02"')
        ->assertDontSeeHtml('wire:key="nutrition-intake-chart-reading-2026-06-03"')
        ->assertDontSeeHtml('wire:key="nutrition-intake-chart-reading-2026-06-04"')
        ->assertSeeHtml('wire:key="nutrition-intake-chart-reading-2026-06-05"')
        ->assertDontSeeHtml('wire:key="nutrition-intake-chart-line-')
        ->assertSeeHtml(['data-nutrition-logged="true"', 'data-nutrition-logged="false"']);
});

test('entry corrections and backdated targets update historical analytics without rewriting entries', function () {
    $owner = User::factory()->onboarded()->create();
    $entry = FoodDiaryEntry::factory()->for($owner)->create(['diary_date' => '2026-05-01']);
    NutritionTarget::factory()->for($owner)->create(['effective_from' => '2026-05-01', 'calories_kcal' => '100']);
    $newer = NutritionTarget::factory()->for($owner)->create(['effective_from' => '2026-05-03', 'calories_kcal' => '200']);
    $original = nutritionPeriod('2026-05-01', '2026-05-02');
    $destination = nutritionPeriod('2026-05-03', '2026-05-05');
    expect(NutritionAnalytics::number(NutritionAnalytics::report($owner, $original)['targets']['calories_kcal']['percent']))->toBe('130');

    $history = Livewire::actingAs($owner)->test('pages::fitness.food-history')
        ->call('editEntry', $entry->id)->set('draft.quantity', '50')->call('saveEntry')->assertHasNoErrors();
    expect(NutritionAnalytics::number(NutritionAnalytics::report($owner, $original)['targets']['calories_kcal']['percent']))->toBe('65');
    $history->call('editEntry', $entry->id)->set('draft.diary_date', '2026-05-04')->call('saveEntry')->assertHasNoErrors();
    expect(NutritionAnalytics::report($owner, $original)['coverage']['logged'])->toBe(0)
        ->and(NutritionAnalytics::number(NutritionAnalytics::report($owner, $destination)['targets']['calories_kcal']['percent']))->toBe('32.5');

    $unchanged = $entry->fresh()->getRawOriginal();
    app(ManageNutritionTarget::class)->append($owner, (string) Str::uuid(), $newer->id, [
        'effective_from' => '2026-05-03', 'calories_kcal' => '300', 'backdated_confirmed' => true,
    ]);
    expect(NutritionAnalytics::number(NutritionAnalytics::report($owner, $destination)['targets']['calories_kcal']['percent']))->toBe('21.667')
        ->and($entry->fresh()->getRawOriginal())->toBe($unchanged);
});

test('nutrition analytics enforce account scope and remain accessible within a hidden diary module', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $other = User::factory()->onboarded()->create();
    $date = $owner->preferences->localDate()->toDateString();
    FoodDiaryEntry::factory()->for($other)->create(['diary_date' => $date, 'calories_kcal' => '765432']);
    NutritionTarget::factory()->for($other)->create(['effective_from' => $date, 'calories_kcal' => '6543']);
    $route = route('fitness.nutrition.analytics');
    $this->get($route)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($route)->assertRedirect(route('onboarding.index'));
    $unverified = User::factory()->onboarded()->unverified()->create();
    $this->actingAs($unverified)->get($route)->assertRedirect(route('verification.notice'));
    app()->detectEnvironment(fn () => 'local');
    $this->get($route)->assertOk();

    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::FOOD_DIARY, false);
    $this->actingAs($owner)->get(route('fitness.index'))->assertDontSeeHtml('data-fitness-module="nutrition"');
    $this->get(route('fitness.nutrition'))->assertSeeHtml($route);
    $this->get($route)->assertOk()->assertSee('ការវិភាគអាហារូបត្ថម្ភ')->assertDontSee(['765432', '6543']);

    $mounted = Livewire::actingAs($owner)->test('pages::fitness.nutrition-analytics');
    Livewire::actingAs($other);
    $mounted->set('nutrientInput', 'protein_g')->assertForbidden();
});
