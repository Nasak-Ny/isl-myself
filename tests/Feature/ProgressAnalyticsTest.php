<?php

use App\Actions\ManageBodyMeasurement;
use App\Actions\SaveBodyMeasurement;
use App\Models\BodyMeasurement;
use App\Models\FitnessGoalTarget;
use App\Models\FitnessPhase;
use App\Models\Goal;
use App\Models\User;
use App\Models\UserPreference;
use App\Support\FeatureRegistry;
use App\Support\FitnessGoalProgress;
use App\Support\MeasurementAnalytics;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('body progress links to analytics with separate empty states for measurements goals and phases', function () {
    $owner = User::factory()->onboarded()->create();
    $this->actingAs($owner)->get(route('fitness.body-progress'))->assertOk()->assertSee(route('fitness.body-progress.analytics'));
    $this->get(route('fitness.body-progress.analytics'))->assertOk()
        ->assertSeeText(['Progress Analytics', 'Return to Body Progress', 'Measurement History', 'No readings are available for this analysis period.'])
        ->assertDontSeeHtml('id="measurement-trend-title"');
    Livewire::test('pages::fitness.progress-analytics')->call('selectSection', 'goals')->assertSeeText('You have no fitness goals to analyze.')
        ->call('selectSection', 'phases')->assertSeeText('You have no fitness phases to analyze.');
});

test('trend presets are inclusive and end on the users current local date', function (string $preset, string $start) {
    $this->travelTo(CarbonImmutable::parse('2026-06-15T00:30:00+07:00'));
    $owner = User::factory()->onboarded()->create();
    UserPreference::factory()->for($owner)->create(['timezone' => 'America/Los_Angeles']);
    Livewire::actingAs($owner)->test('pages::fitness.progress-analytics')->assertSet('trend.preset', '30')
        ->set('trendFilters.preset', $preset)->assertHasNoErrors()->assertSeeText($start.' – 14/06/2026');
})->with([
    ['7', '08/06/2026'], ['14', '01/06/2026'], ['30', '16/05/2026'], ['90', '17/03/2026'], ['365', '15/06/2025'],
]);

test('trends use only saved owner readings for the selected field and convert at display', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:00'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $preferences = UserPreference::factory()->for($owner)->create(['measurement_system' => 'imperial']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-10', 'waist_cm' => '76.2']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-02', 'waist_cm' => '81.28']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-04']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-05-01', 'waist_cm' => '99']);
    BodyMeasurement::factory()->for($other)->create(['measurement_date' => '2026-06-07', 'waist_cm' => '127']);
    Livewire::actingAs($owner)->test('pages::fitness.progress-analytics')
        ->set('trendFilters.field', 'waist_cm')->assertHasNoErrors()
        ->assertSeeText(['32 in', '30 in', '-2 in', '-6.25%', '31 in'])
        ->assertSeeHtmlInOrder(['wire:key="measurement-trend-reading-2026-06-02"', 'wire:key="measurement-trend-reading-2026-06-10"'])
        ->assertDontSeeHtml(['wire:key="measurement-trend-reading-2026-06-04"', 'wire:key="measurement-trend-reading-2026-06-07"']);
    $preferences->update(['measurement_system' => 'metric']);
    $owner->unsetRelation('preferences');
    Livewire::test('pages::fitness.progress-analytics')->set('trendFilters.field', 'waist_cm')
        ->assertSeeText(['81.28 cm', '76.2 cm', '-5.08 cm', '78.74 cm']);
});

test('a single observation has a data point and insufficient data for change', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:00'));
    $owner = User::factory()->onboarded()->create();
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-02', 'neck_cm' => '38.10']);
    Livewire::actingAs($owner)->test('pages::fitness.progress-analytics')
        ->set('trendFilters.field', 'neck_cm')->assertHasNoErrors()
        ->assertSeeText(['38.1 cm', 'At least two readings are needed to calculate change.'])
        ->assertSeeHtml('wire:key="measurement-trend-reading-2026-06-02"')->assertDontSeeHtml('<polyline');
});

test('invalid and excessive ranges and unsupported fields preserve the applied filters', function () {
    $owner = User::factory()->onboarded()->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.progress-analytics')->set('trendFilters.preset', 'custom')
        ->assertHasNoErrors()->assertSet('trend.preset', '30')->assertSeeText('Enter both dates to apply the range.')
        ->assertSeeHtml('wire:model.live.change="trendFilters.start"')
        ->set('trendFilters.start', '2024-02-29')->assertHasNoErrors()
        ->set('trendFilters.end', '2025-03-01')
        ->assertHasErrors(['trendFilters.end'])->assertSeeText('Choose a date range of 366 days or fewer.')->assertSet('trend.preset', '30');
    $page->set('trendFilters.end', '2025-02-28')->assertHasNoErrors()->assertSeeText('29/02/2024 – 28/02/2025');
    $page->set('trendFilters.end', '2024-02-28')->assertHasErrors(['trendFilters.end'])
        ->assertSeeText('The end date must be on or after the start date.');
    $page->set('trendFilters.end', '2024-02-30')->assertHasErrors(['trendFilters.end']);
    $page->set('trendFilters.end', '2024-03-01')->set('trendFilters.field', 'notes')->assertHasErrors(['trendFilters.field'])->assertSet('trend.field', 'weight_kg');
    $page->set('trendFilters.field', 'waist_cm')->set('trendFilters.end', null)
        ->assertHasNoErrors()->assertSeeText('Enter both dates to apply the range.')
        ->set('trendFilters.preset', '14')->assertHasNoErrors()->assertSet('trend.preset', '14')->assertSet('trend.field', 'waist_cm')
        ->assertDontSeeText('Showing results for the last valid filters.');
});

test('goal selection and custom dates update the historical chart as soon as the range is valid', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-14 10:00:00'));
    $owner = User::factory()->onboarded()->create();
    $weight = Goal::factory()->for($owner)->create(['title' => 'Weight goal', 'kind' => 'body_weight', 'start_date' => '2026-06-01']);
    FitnessGoalTarget::factory()->for($weight)->create(['effective_from' => '2026-06-01', 'target_value' => '72']);
    $manual = Goal::factory()->for($owner)->create(['title' => 'Manual goal']);

    Livewire::actingAs($owner)->withQueryParams(['tab' => 'goals'])->test('pages::fitness.progress-analytics')
        ->set('goalFilters.id', (string) $weight->id)->assertSeeText('Historical target evaluation')
        ->set('goalFilters.preset', 'custom')->assertHasNoErrors()->assertSet('goal.preset', '30')
        ->set('goalFilters.end', '2026-06-09')->assertHasNoErrors()->assertSeeText('Enter both dates to apply the range.')
        ->set('goalFilters.start', '2026-06-10')->assertHasErrors('goalFilters.end')->assertSet('goal.preset', '30')
        ->set('goalFilters.start', '2026-06-04')->assertHasNoErrors()->assertSeeText('04/06/2026 – 09/06/2026')
        ->set('goalFilters.preset', '7')->assertHasNoErrors()->assertSeeText('08/06/2026 – 14/06/2026')
        ->set('goalFilters.id', (string) $manual->id)->assertSeeText('Custom goals are evaluated manually.')
        ->assertDontSeeText('Historical target evaluation');
});

test('current goal progress resets at each revision and historical readings use the target effective that day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:00'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $goal = Goal::factory()->for($owner)->create(['kind' => 'body_weight', 'start_date' => '2026-06-04', 'title' => 'Weight goal', 'target_date' => '2026-06-12']);
    $initial = FitnessGoalTarget::factory()->for($goal)->create(['effective_from' => '2026-06-04', 'target_value' => '65']);
    FitnessGoalTarget::factory()->for($goal)->create(['effective_from' => '2026-06-09', 'target_value' => '85']);
    $revised = FitnessGoalTarget::factory()->for($goal)->create(['effective_from' => '2026-06-09', 'comparison' => 'at_most', 'target_value' => '69']);
    $range = FitnessGoalTarget::factory()->for($goal)->create([
        'effective_from' => '2026-06-12', 'comparison' => 'range', 'target_value' => '67', 'target_upper_value' => '70',
    ]);
    $original = $goal->refresh()->getRawOriginal();
    foreach ([3 => '63', 4 => '64', 8 => '66', 9 => '70', 10 => '68', 16 => '69'] as $day => $value) {
        BodyMeasurement::factory()->for($owner)->create(['measurement_date' => sprintf('2026-06-%02d', $day), 'weight_kg' => $value]);
    }
    BodyMeasurement::factory()->for($other)->create(['measurement_date' => '2026-06-14', 'weight_kg' => '70']);

    $page = Livewire::actingAs($owner)->withQueryParams(['tab' => 'goals', 'goal' => $goal->id])
        ->test('pages::fitness.progress-analytics')->assertSet('section', 'goals')
        ->assertSeeText(['Between 67 and 70 kg', 'No readings are available for the current target version.', 'No target effective on this date.'])
        ->assertSeeHtml('id="goal-history-title"')->assertSeeHtml('<rect')
        ->assertDontSeeText('At least 85 kg');

    $period = MeasurementAnalytics::preset($owner->preferences->localDate(), 30);
    $history = FitnessGoalProgress::history($goal, $period, MeasurementAnalytics::readings($owner, 'weight_kg', $period));
    expect(array_map(fn (array $segment) => [$segment['start']->toDateString(), $segment['end']->toDateString(), $segment['target']->id], $history['segments']))
        ->toBe([
            ['2026-06-04', '2026-06-08', $initial->id], ['2026-06-09', '2026-06-11', $revised->id], ['2026-06-12', '2026-06-15', $range->id],
        ])
        ->and(array_map(fn (array $reading) => $reading['evaluation']['state'] ?? null, $history['readings']))
        ->toBe([null, 'unreached', 'reached', 'unreached', 'reached']);

    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-13', 'weight_kg' => '69']);
    $page->call('$refresh')->assertSeeText(['Baseline reading', '69 kg · 13/06/2026', 'Within range'])
        ->assertDontSeeHtml('<progress');
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-14', 'weight_kg' => '72']);
    $page->call('$refresh')->assertSeeText(['72 kg · 14/06/2026', 'Above range', '2 kg remaining'])
        ->assertDontSeeHtml('<progress');
    expect($goal->refresh()->getRawOriginal())->toBe($original);
    $this->assertDatabaseCount('fitness_goal_targets', 4);
});

test('goal cards display meaningful numeric progress and preserve lifecycle while historical and custom goals stay separate', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:00'));
    $owner = User::factory()->onboarded()->create();
    $active = Goal::factory()->for($owner)->create(['kind' => 'body_weight', 'start_date' => '2026-06-01', 'title' => 'Build weight']);
    $paused = Goal::factory()->for($owner)->create(['kind' => 'waist_circumference', 'status' => 'paused', 'start_date' => '2026-06-01', 'title' => 'Waist target']);
    $completed = Goal::factory()->for($owner)->create(['kind' => 'body_weight', 'status' => 'completed', 'start_date' => '2026-06-01', 'title' => 'Previous goal']);
    $future = Goal::factory()->for($owner)->create(['kind' => 'body_weight', 'start_date' => '2026-06-16', 'title' => 'Future start']);
    $custom = Goal::factory()->for($owner)->create(['title' => 'Manual goal']);
    foreach ([$active, $completed, $future] as $goal) {
        FitnessGoalTarget::factory()->for($goal)->create(['effective_from' => $goal->start_date, 'target_value' => '70']);
    }
    FitnessGoalTarget::factory()->for($paused)->create(['effective_from' => '2026-06-01', 'comparison' => 'at_most', 'target_value' => '80']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-01', 'weight_kg' => '60', 'waist_cm' => '86']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-12', 'weight_kg' => '70', 'waist_cm' => '83']);

    $this->actingAs($owner)->get(route('fitness.goals'))->assertOk()
        ->assertSeeText(['Target reached on latest reading', '0 kg remaining', '100%', 'Target history', 'Goal analytics']);
    Livewire::test('pages::fitness.goals')->call('filter', 'paused')
        ->assertSeeText(['Waist target', 'Not yet reached', '3 cm remaining', '50%']);
    $this->get(route('fitness.body-progress.analytics', ['tab' => 'goals', 'goal' => $completed->id]))
        ->assertOk()->assertSeeText(['This goal is shown for historical review.', 'Historical target evaluation'])
        ->assertDontSeeText('Target reached on latest reading');
    $this->get(route('fitness.body-progress.analytics', ['tab' => 'goals', 'goal' => $future->id]))
        ->assertOk()->assertSeeText('No target is effective today.');
    $this->get(route('fitness.body-progress.analytics', ['tab' => 'goals', 'goal' => $custom->id]))
        ->assertOk()->assertSeeText('Custom goals are evaluated manually.')->assertDontSeeText('Historical target evaluation');
    expect($active->refresh()->status)->toBe('active')->and($active->completed_at)->toBeNull()
        ->and($paused->refresh()->status)->toBe('paused')->and($paused->completed_at)->toBeNull();
});

test('phase analytics compare independent half-open periods and exclude future dates from the active phase', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-14 10:00:00'));
    $owner = User::factory()->onboarded()->create();
    $closed = FitnessPhase::factory()->for($owner)->ended('2026-06-08')->create(['start_date' => '2026-06-04', 'title' => 'Earlier block']);
    $zero = FitnessPhase::factory()->for($owner)->ended('2026-06-08')->create(['start_date' => '2026-06-08', 'title' => 'Same day']);
    $active = FitnessPhase::factory()->for($owner)->create(['start_date' => '2026-06-08', 'title' => 'Current block']);
    foreach ([2 => '61', 4 => '64', 7 => '65', 8 => '70', 14 => '72', 15 => '75'] as $day => $value) {
        BodyMeasurement::factory()->for($owner)->create(['measurement_date' => sprintf('2026-06-%02d', $day), 'weight_kg' => $value]);
    }
    $page = Livewire::actingAs($owner)->withQueryParams(['tab' => 'phases', 'phase' => $active->id])
        ->test('pages::fitness.progress-analytics')->set('phaseFilters.second', (string) $closed->id)->assertHasNoErrors()
        ->assertSeeText(['08/06/2026 – 14/06/2026', '04/06/2026 – 07/06/2026', '+2 kg', '+1 kg'])
        ->assertSeeHtml(['wire:key="phase-first-reading-2026-06-08"', 'wire:key="phase-second-reading-2026-06-07"'])
        ->assertDontSeeHtml(['wire:key="phase-first-reading-2026-06-15"', 'wire:key="phase-second-reading-2026-06-08"']);
    $page->set('phaseFilters.second', (string) $zero->id)->assertHasNoErrors()
        ->assertSeeText('There are no calendar days to analyze in this phase.');
    $page->call('selectSection', 'trends')->set('trendFilters.phase', (string) $closed->id)->assertHasNoErrors()
        ->assertSeeText('04/06/2026 – 07/06/2026')->assertDontSeeHtml('wire:key="measurement-trend-reading-2026-06-08"');
});

test('long phases require a valid bounded period chosen within their civil boundaries', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-14 10:00:00'));
    $owner = User::factory()->onboarded()->create();
    $phase = FitnessPhase::factory()->for($owner)->create(['start_date' => '2024-01-01']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-07']);
    $page = Livewire::actingAs($owner)->withQueryParams(['tab' => 'phases', 'phase' => $phase->id])
        ->test('pages::fitness.progress-analytics')->assertSeeText('This phase spans more than 366 days.')
        ->assertDontSeeHtml('id="phase-first-title"');
    $page->set('phaseFilters.firstStart', '2026-06-05')->assertHasNoErrors()
        ->assertSeeText('Enter both dates to apply the range.')->assertDontSeeHtml('id="phase-first-title"');
    $page->set('phaseFilters.firstEnd', '2026-06-15')->assertHasErrors(['phaseFilters.firstEnd'])
        ->assertSeeText('Choose analysis dates inside the selected phase.');
    $page->set('phaseFilters.firstEnd', '2026-06-12')->assertHasNoErrors()
        ->assertSeeText(['05/06/2026 – 12/06/2026', 'At least two readings are needed to calculate change.'])
        ->assertSeeHtml('wire:key="phase-first-reading-2026-06-07"');
});

test('replacing or removing a phase clears only its own optional range', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-14 10:00:00'));
    $owner = User::factory()->onboarded()->create();
    $prior = FitnessPhase::factory()->for($owner)->ended('2026-06-08')->create(['start_date' => '2026-06-01']);
    $active = FitnessPhase::factory()->for($owner)->create(['start_date' => '2026-06-08']);
    $older = FitnessPhase::factory()->for($owner)->ended('2026-06-01')->create(['start_date' => '2026-05-20']);

    Livewire::actingAs($owner)->withQueryParams(['tab' => 'phases', 'phase' => $active->id])
        ->test('pages::fitness.progress-analytics')
        ->set('phaseFilters.firstStart', '2026-06-09')->set('phaseFilters.firstEnd', '2026-06-12')
        ->set('phaseFilters.second', (string) $prior->id)
        ->set('phaseFilters.secondStart', '2026-06-02')->set('phaseFilters.secondEnd', '2026-06-07')
        ->assertHasNoErrors()->assertSeeText(['09/06/2026 – 12/06/2026', '02/06/2026 – 07/06/2026'])
        ->set('phaseFilters.second', $active->id)->assertHasErrors('phaseFilters.second')
        ->assertSet('phases.second', (string) $prior->id)
        ->set('phaseFilters.second', (string) $older->id)->assertHasNoErrors()
        ->assertSet('phaseFilters.secondStart', null)->assertSet('phaseFilters.secondEnd', null)
        ->assertSeeText(['09/06/2026 – 12/06/2026', '20/05/2026 – 31/05/2026'])
        ->set('phaseFilters.secondStart', '2026-05-22')->assertHasNoErrors()->assertSeeText('Enter both dates to apply the range.')
        ->set('phaseFilters.second', '')->assertHasNoErrors()->assertSet('phases.second', null)
        ->assertSet('phaseFilters.secondStart', null)->assertSet('phaseFilters.secondEnd', null)
        ->set('phaseFilters.first', (string) $prior->id)->assertHasNoErrors()
        ->assertSet('phaseFilters.firstStart', null)->assertSet('phaseFilters.firstEnd', null)
        ->assertSeeText('01/06/2026 – 07/06/2026')->assertDontSeeText('09/06/2026 – 12/06/2026');
});

test('measurement edits date corrections and deletions are reflected in fresh analytics', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-14 10:00:00'));
    $owner = User::factory()->onboarded()->create();
    $phase = FitnessPhase::factory()->for($owner)->create(['start_date' => '2026-06-08']);
    $record = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-09', 'weight_kg' => '65'])->refresh();
    $page = Livewire::actingAs($owner)->test('pages::fitness.progress-analytics')->assertSeeText('65 kg');

    app(SaveBodyMeasurement::class)->execute($owner, '2026-06-09', 'metric', ['weight_kg' => '70.00'], null, $record->id, $record->snapshot());
    $page->call('$refresh')->assertSeeText('70 kg')->assertDontSeeText('65 kg');
    app(ManageBodyMeasurement::class)->correctDate($owner, $record->id, $record->refresh()->snapshot(), '2026-06-07');
    $page->call('$refresh')->assertSeeHtml('wire:key="measurement-trend-reading-2026-06-07"')
        ->assertDontSeeHtml('wire:key="measurement-trend-reading-2026-06-09"');
    $page->set('trendFilters.phase', (string) $phase->id)->assertHasNoErrors()
        ->assertSeeText('No readings are available for this analysis period.');
    app(ManageBodyMeasurement::class)->delete($owner, $record->id, $record->refresh()->snapshot());
    $page->set('trendFilters.phase', null)->assertHasNoErrors()
        ->assertSeeText('No readings are available for this analysis period.')->assertDontSeeHtml('id="measurement-trend-title"');
});

test('analytics rejects guests and accounts with incomplete onboarding', function () {
    $this->get(route('fitness.body-progress.analytics'))->assertRedirect(route('login'));
    Livewire::test('pages::fitness.progress-analytics')->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('fitness.body-progress.analytics'))->assertRedirect(route('onboarding.index'));
    Livewire::test('pages::fitness.progress-analytics')->assertForbidden();
});

test('unverified users can view analytics only through the local development bypass', function (string $environment) {
    $this->actingAs(User::factory()->onboarded()->unverified()->create());
    app()->detectEnvironment(fn (): string => $environment);

    if ($environment === 'local') {
        $this->get(route('fitness.body-progress.analytics'))->assertOk();
        Livewire::test('pages::fitness.progress-analytics')->call('selectSection', 'goals')->assertStatus(200);
    } else {
        $this->get(route('fitness.body-progress.analytics'))->assertRedirect(route('verification.notice'));
        Livewire::test('pages::fitness.progress-analytics')->assertForbidden();
    }
})->with(['local', 'staging', 'production']);

test('analytics denies foreign goal and phase identifiers in deep links and filter submissions', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $local = FitnessPhase::factory()->for($owner)->create();
    $goal = Goal::factory()->for($other)->create(['title' => 'Private goal']);
    $phase = FitnessPhase::factory()->for($other)->create(['title' => 'Private phase']);
    $this->actingAs($owner)->get(route('fitness.body-progress.analytics', ['tab' => 'goals', 'goal' => $goal->id]))->assertNotFound();
    $this->get(route('fitness.body-progress.analytics', ['tab' => 'phases', 'phase' => $phase->id]))->assertNotFound();
    $this->get(route('fitness.body-progress.analytics'))->assertOk()->assertDontSeeText(['Private phase', 'Private goal']);
    Livewire::test('pages::fitness.progress-analytics')->set('trendFilters.phase', (string) $phase->id)->assertNotFound();
    Livewire::test('pages::fitness.progress-analytics')->call('selectSection', 'goals')
        ->set('goalFilters.id', (string) $goal->id)->assertNotFound();
    Livewire::test('pages::fitness.progress-analytics')->call('selectSection', 'phases')
        ->set('phaseFilters.first', (string) $phase->id)->assertNotFound();
    Livewire::test('pages::fitness.progress-analytics')->call('selectSection', 'phases')
        ->set('phaseFilters.second', (string) $phase->id)->assertNotFound();
    Livewire::test('pages::fitness.progress-analytics')->call('selectSection', 'phases')
        ->set('phaseFilters.second', (string) $local->id)->assertHasErrors(['phaseFilters.second']);
});

test('a mounted analytics page rejects requests after switching accounts', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.progress-analytics');
    Livewire::actingAs($other);
    $page->call('selectSection', 'goals')->assertForbidden();
});

test('analytics links and goal summaries honor Body Progress visibility while the owned route stays available in Khmer', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $goal = Goal::factory()->for($owner)->create(['kind' => 'body_weight']);
    FitnessGoalTarget::factory()->for($goal)->create();
    BodyMeasurement::factory()->for($owner)->create();
    $goalLink = str_replace('&', '&amp;', route('fitness.body-progress.analytics', ['tab' => 'goals', 'goal' => $goal->id]));
    $phaseLink = route('fitness.body-progress.analytics', ['tab' => 'phases']);

    $this->actingAs($owner)->get(route('fitness.goals'))->assertOk()->assertSeeHtml($goalLink)->assertSeeHtml('data-goal-progress');
    $this->get(route('fitness.phases'))->assertOk()->assertSee($phaseLink);
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::BODY_PROGRESS, false);
    $this->get(route('fitness.goals'))->assertOk()->assertDontSeeHtml($goalLink)->assertDontSeeHtml('data-goal-progress');
    $this->get(route('fitness.phases'))->assertOk()->assertDontSee($phaseLink);
    $this->get(route('fitness.body-progress.analytics'))->assertOk()->assertSeeHtml('<html lang="km"')
        ->assertSeeText(['ការវិភាគវឌ្ឍនភាព', 'និន្នាការរង្វាស់', 'ត្រូវការរង្វាស់យ៉ាងតិចពីរដើម្បីគណនាការប្រែប្រួល។']);
});
