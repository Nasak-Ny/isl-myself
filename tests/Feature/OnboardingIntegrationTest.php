<?php

use App\Models\BodyMeasurement;
use App\Models\Goal;
use App\Models\User;
use App\Models\UserPreference;
use App\Support\FeatureRegistry;
use App\Support\OnboardingStep;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

test('saving module choices skips disabled child steps and retains individual choices and existing records', function () {
    $owner = User::factory()->create(['onboarding_step' => OnboardingStep::Modules->value]);
    $registry = app(FeatureRegistry::class);
    $registry->setVisibility($owner, FeatureRegistry::FITNESS_GOALS, false);
    $goal = Goal::factory()->for($owner)->create();
    $measurement = BodyMeasurement::factory()->for($owner)->create();

    $page = Livewire::actingAs($owner)->test('pages::onboarding')
        ->assertSeeText('Step 4 of 6')
        ->assertSet('moduleSelections.fitness_goals', false)
        ->assertSet('moduleSelections.body_progress', true)
        ->set('moduleSelections.health_fitness', false)
        ->call('continueSetup')->assertHasNoErrors()
        ->assertSet('step', OnboardingStep::Summary->value)
        ->assertSeeText('Step 5 of 5')->assertSeeText('Daily Journal')
        ->assertDontSeeText('Record baseline measurements')->assertDontSeeText($goal->title);

    expect(array_keys($registry->visibleTo($owner)))->toBe([FeatureRegistry::DAILY_JOURNAL, FeatureRegistry::HABITS]);
    expect(isset($registry->selectedFor($owner)[FeatureRegistry::BODY_PROGRESS]))->toBeTrue();
    $this->assertModelExists($goal);
    $this->assertModelExists($measurement);

    $page->call('back')->assertSet('step', OnboardingStep::Modules->value)
        ->assertSet('moduleSelections.health_fitness', false)->assertSet('moduleSelections.fitness_goals', false)
        ->set('moduleSelections.daily_journal', false)
        ->call('skipStep')->assertSeeText('Daily Journal')
        ->call('complete')->assertRedirect(route('dashboard'));
    expect($owner->fresh()->hasCompletedOnboarding())->toBeTrue();
    expect(isset($registry->visibleTo($owner)[FeatureRegistry::DAILY_JOURNAL]))->toBeTrue();
});

test('module steps resume and backtrack around either hidden fitness module', function (string $hidden, OnboardingStep $remaining) {
    $owner = User::factory()->create(['onboarding_step' => OnboardingStep::Modules->value]);
    Livewire::actingAs($owner)->test('pages::onboarding')
        ->set('moduleSelections.'.$hidden, false)
        ->call('continueSetup')->assertSet('step', $remaining->value)->assertSeeText('Step 5 of 6');

    $this->actingAs($owner->fresh())->get(route('onboarding.index'))->assertOk()->assertSee('Step 5 of 6');
    Livewire::test('pages::onboarding')->assertSet('step', $remaining->value)
        ->call('skipStep')->assertSet('step', OnboardingStep::Summary->value)
        ->call('back')->assertSet('step', $remaining->value)
        ->call('back')->assertSet('step', OnboardingStep::Modules->value)
        ->assertSet('moduleSelections.'.$hidden, false);
    expect($owner->goals()->count())->toBe(0)->and($owner->bodyMeasurements()->count())->toBe(0);
})->with([
    'goal hidden' => [FeatureRegistry::FITNESS_GOALS, OnboardingStep::Measurements],
    'body progress hidden' => [FeatureRegistry::BODY_PROGRESS, OnboardingStep::Goal],
]);

test('an in-flight form skips a module hidden from settings and ignores the stale payload', function () {
    $owner = User::factory()->create(['onboarding_step' => OnboardingStep::Goal->value]);
    $stale = Livewire::actingAs($owner)->test('pages::onboarding')->assertSet('step', OnboardingStep::Goal->value);
    Livewire::test('pages::settings.modules')->call('saveVisibility', 'fitness_goals', false)->assertReturned(true);

    $stale->set('title', 'Stale form should not save')->call('continueSetup')
        ->assertSet('step', OnboardingStep::Measurements->value)->assertSeeText('Record baseline measurements');
    expect($owner->goals()->count())->toBe(0);
    $stale->call('skipStep')->assertSet('step', OnboardingStep::Summary->value);
});

test('setup saves a goal and baseline on the account local date and protects both against duplicate and revisited submissions', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08T23:30:00Z'));
    $owner = User::factory()->create(['onboarding_step' => OnboardingStep::Goal->value]);
    UserPreference::factory()->for($owner)->create(['timezone' => 'UTC', 'measurement_system' => 'imperial']);
    $this->actingAs($owner)->get(route('fitness.goals'))->assertRedirect(route('onboarding.index'));
    expect(Gate::forUser($owner)->allows('create', Goal::class))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('createDuringOnboarding', BodyMeasurement::class))->toBeFalse();

    $duplicateGoal = Livewire::test('pages::onboarding');
    $wizard = Livewire::test('pages::onboarding')
        ->set('title', 'Reach my first target')->set('kind', 'body_weight')->set('targetValue', '162.5')
        ->call('continueSetup')->assertHasNoErrors()->assertSet('step', OnboardingStep::Measurements->value)
        ->assertSeeText('Measurement date: 08/12/2026');
    $duplicateGoal->set('title', 'Duplicate goal')->call('continueSetup')->assertSet('step', OnboardingStep::Measurements->value);
    $goal = $owner->goals()->sole();
    expect($goal->title)->toBe('Reach my first target')
        ->and($goal->start_date->toDateString())->toBe('2026-12-08')
        ->and($goal->targets()->sole()->target_value)->toBe('73.71');

    $duplicateBaseline = Livewire::test('pages::onboarding');
    $wizard->set('values.weight_kg', '150')->set('values.waist_cm', '31.5')
        ->call('continueSetup')->assertHasNoErrors()->assertSet('step', OnboardingStep::Summary->value)
        ->assertSeeText('Reach my first target')->assertSeeText('Fitness goals')
        ->assertSeeText('Baseline measurements')->assertSeeText('08/12/2026')->assertSeeText('31.5 in');
    $duplicateBaseline->set('values.waist_cm', '40')->call('continueSetup')->assertSet('step', OnboardingStep::Summary->value);
    $measurement = $owner->bodyMeasurements()->sole();
    expect($measurement->weight_kg)->toBe('68.04')->and($measurement->waist_cm)->toBe('80.01');

    $this->travel(2)->days();
    $wizard->call('back')->assertSeeText('Your existing measurements are saved.')
        ->set('values.waist_cm', '42')->call('continueSetup')->assertHasNoErrors()
        ->call('back')->call('back')->assertSeeText('Your existing goal is saved.')
        ->set('title', 'Replacement title')->call('continueSetup')->assertHasNoErrors()
        ->call('continueSetup')->call('complete')->assertRedirect(route('dashboard'));
    expect($owner->goals()->sole()->title)->toBe('Reach my first target')
        ->and($owner->bodyMeasurements()->sole()->getRawOriginal())->toBe($measurement->getRawOriginal());
});

test('legacy summary and completed accounts retain their existing state and data', function () {
    $legacy = User::factory()->create(['onboarding_step' => 4]);
    $goal = Goal::factory()->for($legacy)->create(['title' => 'Keep my current goal'])->refresh();
    $measurement = BodyMeasurement::factory()->for($legacy)->create()->refresh();
    Livewire::actingAs($legacy)->test('pages::onboarding')->assertSet('step', 4)
        ->assertSeeText('Keep my current goal')->assertSeeText('Baseline measurements')
        ->call('complete')->assertRedirect(route('dashboard'));

    $completed = $legacy->fresh();
    $completedAt = $completed->onboarding_completed_at;
    $this->travel(1)->minute();
    $this->actingAs($completed)->get(route('onboarding.index'))->assertRedirect(route('dashboard'));
    expect($legacy->fresh()->onboarding_completed_at->equalTo($completedAt))->toBeTrue()
        ->and($legacy->fresh()->onboarding_step)->toBe(4)
        ->and($legacy->goals()->sole()->getRawOriginal())->toBe($goal->getRawOriginal())
        ->and($legacy->bodyMeasurements()->sole()->getRawOriginal())->toBe($measurement->getRawOriginal());
});

test('onboarding validates available modules, numeric targets and baseline fields before advancing', function () {
    $owner = User::factory()->create(['onboarding_step' => OnboardingStep::Modules->value]);
    $page = Livewire::actingAs($owner)->test('pages::onboarding')
        ->set('moduleSelections.daily_journal', '0')->call('continueSetup')->assertHasErrors('moduleSelections.daily_journal')
        ->set('moduleSelections.daily_journal', true)->set('moduleSelections.admin', true)
        ->call('continueSetup')->assertHasErrors('moduleSelections')->call('skipStep');
    expect($owner->featurePreferences()->count())->toBe(0);
    $page->set('title', 'Invalid target')->set('kind', 'waist_circumference')->set('targetValue', '801')
        ->call('continueSetup')->assertHasErrors('targetValue')->assertSet('step', OnboardingStep::Goal->value)
        ->call('skipStep')->call('continueSetup')->assertHasErrors('values')
        ->set('values.weight_kg', '0')->call('continueSetup')->assertHasErrors('values.weight_kg')
        ->set('values.chest_cm', '90')->call('continueSetup')->assertHasErrors('values')
        ->call('skipStep')->assertSet('step', OnboardingStep::Summary->value)
        ->assertSeeText('No goal added during setup.')->assertSeeText('No measurements added during setup.');
    expect($owner->goals()->count())->toBe(0)->and($owner->bodyMeasurements()->count())->toBe(0);
});

test('the onboarding creation abilities require current eligibility, the matching step and the mounted owner', function () {
    $owner = User::factory()->create(['onboarding_step' => OnboardingStep::Goal->value]);
    $other = User::factory()->create(['onboarding_step' => OnboardingStep::Goal->value]);
    $wizard = Livewire::actingAs($owner)->test('pages::onboarding')->set('title', 'Other owner attempt');
    Livewire::actingAs($other);
    $wizard->call('continueSetup')->assertForbidden();
    $this->assertDatabaseCount('goals', 0);

    $ineligible = User::factory()->withoutEligibilityAcknowledgement()->create(['onboarding_step' => OnboardingStep::Goal->value]);
    $this->actingAs($ineligible)->get(route('onboarding.index'))->assertRedirect(route('eligibility.show'));
    expect(Gate::forUser($ineligible)->allows('createDuringOnboarding', Goal::class))->toBeFalse();
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::FITNESS_GOALS, false);
    expect(Gate::forUser($owner)->allows('createDuringOnboarding', Goal::class))->toBeFalse();
});
