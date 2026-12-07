<?php

use App\Actions\ManageNutritionTarget;
use App\Models\BodyMeasurement;
use App\Models\FitnessProfile;
use App\Models\FoodDiaryEntry;
use App\Models\NutritionTarget;
use App\Models\User;
use App\Models\UserProfile;
use App\Support\FeatureRegistry;
use App\Support\NutritionEstimation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

function nutritionEstimateDraft(array $overrides = []): array
{
    return array_replace([
        'age' => '30', 'height' => '180', 'weight' => '85', 'coefficient' => 'male',
        'activity_level' => 'moderately_active', 'eligible' => true, 'objective' => 'maintenance',
        'resistance_training' => false,
    ], $overrides);
}

test('prefill uses local completed age, visible owner records, units and the latest available weight', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07T00:30:00Z'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->create(['timezone' => 'America/Los_Angeles', 'measurement_system' => 'imperial']);
    UserProfile::factory()->for($owner)->create(['date_of_birth' => '1996-12-07', 'gender' => 'female']);
    FitnessProfile::factory()->for($owner)->create(['height_cm' => '177.8', 'activity_level' => 'lightly_active']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-12-05', 'weight_kg' => '85']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-12-06', 'weight_kg' => null]);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-12-07', 'weight_kg' => '140']);
    BodyMeasurement::factory()->create(['measurement_date' => '2026-12-06', 'weight_kg' => '110']);

    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')->call('openEstimate')
        ->assertSet('estimateDraft.age', '29')->assertSet('estimateUnits', 'imperial')->assertSet('estimateDraft.height', '70')
        ->assertSet('estimateDraft.activity_level', 'lightly_active')->assertSet('estimateDraft.weight', '187.393')
        ->assertSet('estimateWeightDate', '2026-12-05')->assertSet('estimateDraft.coefficient', '')->assertSet('estimateDraft.objective', '');
    $this->travel(1)->days();
    $page->call('closeForm')->call('openEstimate')->assertSet('estimateDraft.age', '30');
});

test('hidden source modules do not cause fitness profile or body measurement queries', function (string $feature, string $field, string $table) {
    $owner = User::factory()->onboarded()->create();
    FitnessProfile::factory()->for($owner)->create(['height_cm' => '178']);
    BodyMeasurement::factory()->for($owner)->create(['weight_kg' => '87']);
    app(FeatureRegistry::class)->setVisibility($owner, $feature, false);

    DB::enableQueryLog();
    try {
        $defaults = app(NutritionEstimation::class)->defaults($owner);
        $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($defaults['draft'][$field])->toBe('')->and($queries)->not->toContain($table);
})->with([
    'fitness profile' => [FeatureRegistry::FITNESS_PROFILE, 'height', 'fitness_profiles'],
    'body progress' => [FeatureRegistry::BODY_PROGRESS, 'weight', 'body_measurements'],
    'health and fitness' => [FeatureRegistry::HEALTH_FITNESS, 'weight', 'body_measurements'],
]);

test('the calculator validates explicit input and declines missing or failed eligibility confirmation', function (array $changes, string $field) {
    $owner = User::factory()->onboarded()->create();
    $estimation = app(NutritionEstimation::class);

    try {
        $estimation->review($owner, nutritionEstimateDraft($changes), 'metric');
        $this->fail('Expected validation failure.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
})->with([
    'underage' => [['age' => '18'], 'estimateDraft.age'],
    'overage' => [['age' => '79'], 'estimateDraft.age'],
    'nonfinite' => [['weight' => 'NaN'], 'estimateDraft.weight'],
    'scientific' => [['weight' => '8.5e1'], 'estimateDraft.weight'],
    'precision' => [['weight' => '85.0001'], 'estimateDraft.weight'],
    'height bounds' => [['height' => '99.999'], 'estimateDraft.height'],
    'weight bounds' => [['weight' => '500.001'], 'estimateDraft.weight'],
    'invalid activity' => [['activity_level' => 'active'], 'estimateDraft.activity_level'],
    'coefficient absent' => [['coefficient' => ''], 'estimateDraft.coefficient'],
    'objective absent' => [['objective' => ''], 'estimateDraft.objective'],
    'invalid objective' => [['objective' => 'bulk'], 'estimateDraft.objective'],
    'no eligibility confirmation' => [['eligible' => false], 'estimation'],
    'forged confirmation' => [['eligible' => 'true'], 'estimateDraft.eligible'],
    'muscle gain without resistance training' => [['objective' => 'muscle_gain'], 'estimation'],
    'forged screening field' => [['pregnancy' => false], 'estimateDraft'],
    'forged output' => [['calories_kcal' => '1'], 'estimateDraft'],
]);

test('an editable age cannot bypass an unsupported account birth date, and manual targets remain available', function (string $birthDate) {
    $this->travelTo(CarbonImmutable::parse('2026-12-07T00:30:00Z'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->create(['timezone' => 'America/Los_Angeles']);
    UserProfile::factory()->for($owner)->create(['date_of_birth' => $birthDate]);
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')->call('openEstimate')
        ->set('estimateDraft', nutritionEstimateDraft())->call('reviewInformation')->assertHasErrors('estimation')->assertSet('estimateStep', 1);
    $page->call('closeForm')->call('newRevision')->set('draft.calories_kcal', '1560')->call('save')->assertHasNoErrors();
    expect($owner->nutritionTargets()->sole())->source_type->toBe('manual');
})->with(['turns 19 tomorrow locally' => '2007-12-07', 'already 79 locally' => '1947-12-06']);

test('imperial values use exact canonical decimals for BMI screening', function () {
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->create(['measurement_system' => 'imperial']);
    $estimation = app(NutritionEstimation::class);
    $draft = nutritionEstimateDraft(['height' => '70.866', 'weight' => '178.573', 'objective' => 'fat_loss']);

    expect(fn () => $estimation->review($owner, $draft, 'imperial'))->toThrow(ValidationException::class);
    $review = $estimation->review($owner, array_replace($draft, ['weight' => '178.574']), 'imperial');
    expect($review['calculation']['inputs'])->toMatchArray(['height_cm' => '179.99964', 'weight_kg' => '80.99980388038']);
});

test('the permitted age range includes both endpoints when the other inputs qualify', function (string $age) {
    $owner = User::factory()->onboarded()->create();
    $review = app(NutritionEstimation::class)->review($owner, nutritionEstimateDraft(['age' => $age]), 'metric');

    expect($review['calculation']['inputs']['age'])->toBe((int) $age);
})->with(['minimum' => '19', 'maximum' => '78']);

test('the explicit preview saves reviewed estimated values and exposes owner-only calculation details', function () {
    $owner = User::factory()->onboarded()->create();
    $yesterday = $owner->preferences->localDate()->subDay()->toDateString();
    $manual = NutritionTarget::factory()->for($owner)->create(['effective_from' => $yesterday]);
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')->call('openEstimate')
        ->set('estimateDraft', nutritionEstimateDraft())->call('reviewInformation')->assertHasNoErrors()->assertSet('estimateStep', 2)
        ->call('previewEstimate')->assertHasNoErrors()->assertSet('estimateStep', 3)
        ->assertSee(['1830 kcal', '2840 kcal', 'Apply estimated targets']);
    expect($owner->nutritionTargets()->count())->toBe(1);

    $page->call('applyEstimate')->assertHasNoErrors()->assertSet('estimateDraft', [])->assertSet('estimateReview', null)
        ->assertSee(['Estimated', 'Manual', 'Calculation details']);
    $saved = $owner->nutritionTargets()->latest('id')->firstOrFail();
    expect($saved->source_type)->toBe('estimated')->and($saved->calories_kcal)->toBe('2840.000')
        ->and($saved->estimation_snapshot)->toMatchArray(['calculator_version' => 1, 'safety_policy_version' => 1])
        ->not->toHaveKeys(['eligible', 'resistance_training', 'pregnancy'])
        ->and($saved->estimation_snapshot['inputs'])->toBe([
            'age' => 30, 'height_cm' => '180', 'weight_kg' => '85', 'coefficient' => 'male', 'activity_level' => 'moderately_active',
        ])->and($saved->toArray())->not->toHaveKey('estimation_snapshot')
        ->and($manual->fresh()->estimation_snapshot)->toBeNull();

    $page->call('stopTracking')->call('save')->assertHasNoErrors();
    $stop = $owner->nutritionTargets()->latest('id')->firstOrFail();
    expect($stop->isStopped())->toBeTrue()->and($stop->source_type)->toBe('manual')->and($stop->estimation_snapshot)->toBeNull();
    $this->actingAs(User::factory()->onboarded()->create())->get(route('fitness.nutrition.targets'))
        ->assertOk()->assertDontSeeText(['Calculation details', '2840 kcal']);
});

test('edits invalidate a preview and editing outputs hands them to the manual revision editor', function () {
    $owner = User::factory()->onboarded()->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')->call('openEstimate')
        ->set('estimateDraft', nutritionEstimateDraft())->call('reviewInformation')->call('previewEstimate')->assertHasNoErrors();

    $page->set('estimateDraft.weight', '86')->assertSet('estimateReview', null)
        ->call('applyEstimate')->assertHasErrors('estimation')->call('editEstimate')->call('previewEstimate')->assertHasNoErrors()
        ->call('editEstimateAsManual')->assertHasNoErrors()->assertSet('draft.calories_kcal', '2850')
        ->set('draft.calories_kcal', '2900')->call('save')->assertHasNoErrors();
    $saved = $owner->nutritionTargets()->sole();
    expect($saved->source_type)->toBe('manual')->and($saved->estimation_snapshot)->toBeNull()->and($saved->calories_kcal)->toBe('2900.000');
});

test('estimated saves reject altered previews and revised eligibility, and keep owner-scoped idempotency', function () {
    $owner = User::factory()->onboarded()->create();
    $estimation = app(NutritionEstimation::class);
    $action = app(ManageNutritionTarget::class);
    $draft = nutritionEstimateDraft();
    $review = $estimation->review($owner, $draft, 'metric');
    $forged = $review;
    $forged['calculation']['outputs']['calories_kcal'] = '1';
    $token = (string) Str::uuid();

    expect(fn () => $action->appendEstimated($owner, $token, null, $draft, 'metric', $forged))->toThrow(ValidationException::class)
        ->and(fn () => $action->append($owner, $token, null, [
            'calories_kcal' => '1600', 'effective_from' => $review['date'], 'source_type' => 'estimated', 'estimation_snapshot' => $forged,
        ]))->toThrow(ValidationException::class)
        ->and(fn () => $action->appendEstimated($owner, $token, null, array_replace($draft, ['eligible' => false]), 'metric', $review))->toThrow(ValidationException::class);
    $this->assertDatabaseEmpty('nutrition_targets');
    $saved = $action->appendEstimated($owner, $token, null, $draft, 'metric', $review);
    expect($action->appendEstimated($owner, $token, null, $draft, 'metric', $review)->id)->toBe($saved->id);
    expect(fn () => $action->appendEstimated($owner, (string) Str::uuid(), null, $draft, 'metric', $review))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('nutrition_targets', 1);
});

test('estimated applications require a fresh review after local midnight and after a competing revision', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 23:58:00', 'America/Los_Angeles'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->create(['timezone' => 'America/Los_Angeles']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')->call('openEstimate')
        ->set('estimateDraft', nutritionEstimateDraft())->call('reviewInformation')->call('previewEstimate')
        ->assertSet('estimateReview.date', '2026-12-07');
    $this->travel(3)->minutes();

    $page->call('applyEstimate')->assertHasErrors('estimation');
    $this->assertDatabaseEmpty('nutrition_targets');
    NutritionTarget::factory()->for($owner)->create(['effective_from' => '2026-12-08']);
    $page->call('editEstimate')->call('previewEstimate')->assertSet('estimateReview.date', '2026-12-08')
        ->call('applyEstimate')->assertHasErrors('target')
        ->call('reviewLatestEstimate')->call('previewEstimate')->call('applyEstimate')->assertHasNoErrors();
    expect($owner->nutritionTargets()->latest('id')->firstOrFail()->effective_from->toDateString())->toBe('2026-12-08');
});

test('birth date is checked again before saving and a locked preview cannot be assigned by the browser', function () {
    $owner = User::factory()->onboarded()->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.nutrition-targets')->call('openEstimate')
        ->set('estimateDraft', nutritionEstimateDraft())->call('reviewInformation')->call('previewEstimate')->assertHasNoErrors();

    UserProfile::factory()->for($owner)->create(['date_of_birth' => now()->subYears(16)->toDateString()]);
    $page->call('applyEstimate')->assertHasErrors('estimation');
    expect(fn () => $page->set('estimateReview', ['date' => '2026-12-01']))->toThrow(CannotUpdateLockedPropertyException::class);
    $this->assertDatabaseEmpty('nutrition_targets');
});

test('an open estimation cannot be applied after changing accounts', function () {
    $first = User::factory()->onboarded()->create();
    $second = User::factory()->onboarded()->create();
    $page = Livewire::actingAs($first)->test('pages::fitness.nutrition-targets')->call('openEstimate')
        ->set('estimateDraft', nutritionEstimateDraft())->call('reviewInformation')->call('previewEstimate');

    Livewire::actingAs($second);
    $page->call('applyEstimate')->assertForbidden();
    $this->assertDatabaseEmpty('nutrition_targets');
});

test('historical comparisons still use the persisted revision across nutrition and dashboard surfaces', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $previous = NutritionTarget::factory()->for($owner)->create(['effective_from' => '2026-12-06', 'calories_kcal' => '1900']);
    FoodDiaryEntry::factory()->for($owner)->create(['diary_date' => '2026-12-06', 'calories_kcal' => '600']);
    $draft = nutritionEstimateDraft();
    $review = app(NutritionEstimation::class)->review($owner, $draft, 'metric');
    app(ManageNutritionTarget::class)->appendEstimated($owner, (string) Str::uuid(), $previous->id, $draft, 'metric', $review);
    FoodDiaryEntry::factory()->for($owner)->create(['diary_date' => '2026-12-07', 'calories_kcal' => '550']);

    foreach (['fitness.nutrition', 'journal.index'] as $name) {
        $this->actingAs($owner)->get(route($name, ['date' => '2026-12-06']))->assertOk()
            ->assertSeeText('Target 1900 kcal')->assertDontSeeText('Target 2840 kcal');
        $this->get(route($name))->assertOk()->assertSeeText('Target 2840 kcal')->assertDontSeeText('Mifflin');
    }
    foreach (['dashboard', 'fitness.index'] as $name) {
        $this->get(route($name))->assertOk()->assertSeeText('Target 2840 kcal')->assertDontSeeText('Mifflin');
    }
    $this->get(route('fitness.nutrition.analytics'))->assertOk()->assertSeeText(['Matched average target', '2370 kcal', '24.3%'])
        ->assertDontSeeText('Mifflin');
});
