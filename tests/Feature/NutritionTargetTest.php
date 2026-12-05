<?php

use App\Actions\ManageNutritionTarget;
use App\Models\FoodDiaryEntry;
use App\Models\NutritionTarget;
use App\Models\User;
use App\Support\FeatureRegistry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;

test('a user can set independent optional targets and review the currently applicable configuration', function () {
    $owner = User::factory()->onboarded()->create();
    $today = $owner->preferences->localDate()->toDateString();
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')
        ->assertSee(['No nutrition targets are configured.', 'Saved revisions will appear here.'])
        ->call('newRevision')->assertSet('draft.effective_from', $today)
        ->assertSee('No targets apply to this date.')
        ->set('draft.protein_g', '95.125')->set('draft.calories_kcal', ' 1800.5 ')
        ->set('draft.carbohydrates_g', ' ')->set('draft.notes', ' My manual configuration ')
        ->call('save')->assertHasNoErrors()->assertSee(['95.125 g', '1800.5 kcal', 'My manual configuration', 'Unspecified']);
    $target = $owner->nutritionTargets()->sole();
    expect($target->values())->toBe([
        'calories_kcal' => '1800.500', 'protein_g' => '95.125', 'carbohydrates_g' => null, 'fat_g' => null,
    ])->and($target->getRawOriginal('effective_from'))->toBe($today)
        ->and($target->notes)->toBe('My manual configuration');

    $page->call('newRevision')->assertSee('Existing targets for this date')
        ->assertSet('draft.protein_g', '95.125')->assertSet('draft.calories_kcal', '1800.500')->assertSet('draft.notes', null);

    $owner->forceFill(['locale' => 'km'])->save();
    $this->actingAs($owner)->get(route('fitness.nutrition.targets'))->assertOk()->assertSee('គោលដៅអាហារូបត្ថម្ភ');
});

test('target fields reject malformed and out-of-range input and ordinary blank revisions', function (array $draft, string $key) {
    $owner = User::factory()->onboarded()->create();
    $date = $owner->preferences->localDate()->toDateString();
    Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')->call('newRevision')
        ->set('draft', ['effective_from' => $date, ...$draft])
        ->call('save')->assertHasErrors($key);
    $this->assertDatabaseEmpty('nutrition_targets');
})->with([
    'all blank' => [[], 'target'],
    'zero' => [['protein_g' => '0'], 'draft.protein_g'],
    'negative' => [['calories_kcal' => '-1'], 'draft.calories_kcal'],
    'too high' => [['fat_g' => '10000.001'], 'draft.fat_g'],
    'too many decimals' => [['carbohydrates_g' => '15.0001'], 'draft.carbohydrates_g'],
    'nonfinite' => [['protein_g' => 'NaN'], 'draft.protein_g'],
    'scientific' => [['calories_kcal' => '2e3'], 'draft.calories_kcal'],
    'forged owner' => [['calories_kcal' => '2000', 'user_id' => 12], 'draft'],
]);

test('historical dates require confirmation and later same-day revisions replace the entire configuration', function () {
    $this->travelTo(Carbon::parse('2026-12-05T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $january = NutritionTarget::factory()->for($owner)->create(['effective_from' => '2026-01-01', 'protein_g' => '90']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')
        ->call('newRevision')->assertSet('draft.effective_from', '2026-12-04')
        ->set('draft.effective_from', '2026-12-05')->call('save')->assertHasErrors('draft.effective_from')
        ->set('draft.effective_from', '2026-03-01')->call('save')->assertHasErrors('draft.backdated_confirmed')
        ->set('draft.backdated_confirmed', true)->set('draft.effective_from', '2026-04-01')->assertSet('draft.backdated_confirmed', false)
        ->set('draft.backdated_confirmed', true)->set('draft.calories_kcal', '2100')->set('draft.protein_g', '')
        ->call('save')->assertHasNoErrors();

    $first = $owner->nutritionTargets()->getQuery()->effectiveOn('2026-04-01')->firstOrFail();
    $page->call('newRevision')->set('draft.effective_from', '2026-04-01')->assertSee('2100 kcal')
        ->set('draft.backdated_confirmed', true)->set('draft.calories_kcal', null)->set('draft.protein_g', '10000')
        ->call('save')->assertHasNoErrors();
    $latest = $owner->nutritionTargets()->getQuery()->effectiveOn('2026-04-01')->firstOrFail();
    expect($latest->id)->toBeGreaterThan($first->id)->and($latest->calories_kcal)->toBeNull()
        ->and($latest->protein_g)->toBe('10000.000')
        ->and($first->fresh()->calories_kcal)->toBe('2100.000')
        ->and($owner->nutritionTargets()->getQuery()->effectiveOn('2026-03-31')->firstOrFail()->id)->toBe($january->id)
        ->and($owner->nutritionTargets()->getQuery()->effectiveOn('2025-12-31')->first())->toBeNull();

    $owner->preferences()->update(['timezone' => 'Asia/Phnom_Penh']);
    expect($latest->fresh()->effective_from->toDateString())->toBe('2026-04-01');
    Livewire::actingAs($owner->fresh())->test('pages::fitness.nutrition-targets')
        ->call('newRevision')->assertSet('draft.effective_from', '2026-12-05');
});

test('explicit stopping writes an all-null revision and re-enabling leaves earlier history intact', function () {
    $owner = User::factory()->onboarded()->create();
    $day = $owner->preferences->localDate();
    $target = NutritionTarget::factory()->for($owner)->create(['effective_from' => $day->subDay()->toDateString()]);
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')
        ->call('stopTracking')->set('draft.calories_kcal', '5')->call('save')->assertHasErrors('draft')
        ->call('closeForm')->call('stopTracking')->set('draft.notes', 'Tracking paused')->call('save')
        ->assertHasNoErrors()->assertSee(['Target tracking is off.', 'Tracking paused', '2000 kcal']);

    $stop = $owner->nutritionTargets()->getQuery()->effectiveOn($day->toDateString())->firstOrFail();
    expect($stop->isStopped())->toBeTrue()
        ->and($owner->nutritionTargets()->getQuery()->effectiveOn($day->subDay()->toDateString())->firstOrFail()->id)->toBe($target->id);
    $this->actingAs($owner)->get(route('fitness.nutrition'))->assertDontSee('Target 2000 kcal');
    $this->get(route('fitness.nutrition', ['date' => $day->subDay()->toDateString()]))->assertSee('Target 2000 kcal');
    $page->call('newRevision')->assertSet('draft.calories_kcal', null)->set('draft.fat_g', '60')->call('save')->assertHasNoErrors();
    expect($owner->nutritionTargets()->count())->toBe(3)->and($stop->fresh()->isStopped())->toBeTrue();
});

test('creation retries are account-scoped and concurrent edits require explicit review without dropping draft values', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $today = $owner->preferences->localDate()->toDateString();
    $action = app(ManageNutritionTarget::class);
    $token = (string) Str::uuid();
    $draft = ['effective_from' => $today, 'calories_kcal' => '1200'];
    $stale = Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')
        ->call('newRevision')->set('draft.protein_g', '50');

    $first = $action->append($owner, $token, null, $draft);
    expect($action->append($owner, $token, null, $draft)->id)->toBe($first->id)
        ->and($action->append($other, $token, null, $draft)->user_id)->toBe($other->id);
    expect(fn () => NutritionTarget::factory()->for($owner)->create(['creation_token' => $token]))
        ->toThrow(UniqueConstraintViolationException::class);

    $stale->call('save')->assertHasErrors('target')->assertSet('draft.protein_g', '50')
        ->call('reviewLatest')->assertHasNoErrors()->assertSee('1200 kcal')
        ->assertSet('draft.protein_g', '50')->call('save')->assertHasNoErrors();
    expect($owner->nutritionTargets()->count())->toBe(2)
        ->and($owner->nutritionTargets()->getQuery()->effectiveOn($today)->firstOrFail()->protein_g)->toBe('50.000');
});

test('diary comparisons distinguish known zero, partial and unknown nutrients and empty days', function () {
    $owner = User::factory()->onboarded()->create();
    $today = $owner->preferences->localDate();
    NutritionTarget::factory()->for($owner)->create([
        'effective_from' => $today->subDay()->toDateString(), 'calories_kcal' => '100',
        'protein_g' => '35', 'carbohydrates_g' => '70', 'fat_g' => '15',
    ]);
    $entries = FoodDiaryEntry::factory()->for($owner)->state(['diary_date' => $today->toDateString()]);
    $entries->create(['calories_kcal' => '123.456', 'protein_g' => '0', 'carbohydrates_g' => null, 'fat_g' => '3.001']);
    $entries->create(['calories_kcal' => '0', 'protein_g' => '0', 'carbohydrates_g' => null, 'fat_g' => null]);

    $response = $this->actingAs($owner)->get(route('fitness.nutrition'))->assertSee([
        'Logged intake vs. target', 'Target 100 kcal', 'Target 35 g', 'Target 70 g', 'Target 15 g', 'Includes estimates',
        '123.456 kcal', '123.5% of target', '23.456 kcal above target', '0% of target', '35 g remaining', 'Unknown', 'Known subtotal · incomplete', '3.001 g',
    ])->assertSeeHtml('max="100" value="100"')->assertDontSee('11.999 g remaining');
    expect(substr_count($response->getContent(), '<progress '))->toBe(2);

    $this->get(route('fitness.nutrition', ['date' => $today->subDay()->toDateString()]))
        ->assertSee(['No food logged for this date.', 'Target 100 kcal'])->assertDontSeeHtml('<progress ')->assertDontSee('100 kcal remaining');
    $this->get(route('fitness.nutrition', ['date' => $today->subDays(2)->toDateString()]))
        ->assertSee('No food logged for this date.')->assertDontSee(['Logged intake vs. target', 'Target 100 kcal']);
});

test('historical edits, moved entries and deletion recalculate comparisons on each affected date', function () {
    $owner = User::factory()->onboarded()->create();
    $today = $owner->preferences->localDate();
    $prior = $today->subDay()->toDateString();
    NutritionTarget::factory()->for($owner)->create(['effective_from' => $prior, 'calories_kcal' => '100']);
    NutritionTarget::factory()->for($owner)->create(['effective_from' => $today->toDateString(), 'calories_kcal' => '200']);
    $entry = FoodDiaryEntry::factory()->for($owner)->create(['diary_date' => $prior]);

    $this->actingAs($owner)->get(route('fitness.nutrition', ['date' => $prior]))->assertSee('130% of target')->assertDontSee('Target 200 kcal');
    $history = Livewire::actingAs($owner)->test('pages::fitness.food-history')
        ->call('editEntry', $entry->id)->set('draft.quantity', '50')->call('saveEntry')->assertHasNoErrors();
    $this->get(route('fitness.nutrition', ['date' => $prior]))->assertSee('65% of target');

    $history->call('editEntry', $entry->id)->set('draft.diary_date', $today->toDateString())->call('saveEntry')->assertHasNoErrors();
    $this->get(route('fitness.nutrition', ['date' => $prior]))->assertDontSee('65% of target')->assertSee('No food logged for this date.');
    $this->get(route('fitness.nutrition'))->assertSee(['Target 200 kcal', '32.5% of target']);

    $history->call('confirmRemoval', $entry->id)->call('removeEntry')->assertHasNoErrors();
    $this->get(route('fitness.nutrition'))->assertSee(['Target 200 kcal', 'No food logged for this date.'])->assertDontSee('32.5% of target');
});

test('targets retain account isolation and remain directly accessible when their diary module is hidden', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $target = NutritionTarget::factory()->for($owner)->create(['notes' => 'Private nutrition goal']);
    $route = route('fitness.nutrition.targets');
    $this->get($route)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($route)->assertRedirect(route('onboarding.index'));
    $unverified = User::factory()->onboarded()->unverified()->create();
    $this->actingAs($unverified)->get($route)->assertRedirect(route('verification.notice'));
    app()->detectEnvironment(fn () => 'local');
    $this->get($route)->assertOk();

    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::FOOD_DIARY, false);
    $this->actingAs($owner)->get(route('fitness.index'))->assertDontSeeHtml('data-fitness-module="nutrition"');
    $this->get($route)->assertOk()->assertSee('Private nutrition goal');
    $stale = Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')->call('newRevision');
    Livewire::actingAs($other);
    $stale->call('save')->assertForbidden();
    $this->get($route)->assertOk()->assertDontSee('Private nutrition goal');

    expect(fn () => $target->forceFill(['protein_g' => '50'])->save())->toThrow(LogicException::class);
    expect(fn () => $target->delete())->toThrow(LogicException::class);
    $owner->delete();
    $this->assertModelMissing($target);
});

test('target history is paginated in effective date order with newest same-day revisions first', function () {
    $owner = User::factory()->onboarded()->create();
    $factory = NutritionTarget::factory()->for($owner);
    $factory->create(['effective_from' => '2024-01-01', 'notes' => 'Earliest revision']);
    $factory->count(10)->create(['effective_from' => '2024-01-02', 'notes' => 'Same date revision']);
    $factory->create(['effective_from' => '2024-01-02', 'notes' => 'Newest same-day revision']);
    Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')
        ->assertSeeInOrder(['Newest same-day revision', 'Same date revision'])->assertDontSee('Earliest revision')
        ->call('gotoPage', 2)->assertSeeInOrder(['Same date revision', 'Earliest revision'])->assertDontSee('Newest same-day revision');
});
