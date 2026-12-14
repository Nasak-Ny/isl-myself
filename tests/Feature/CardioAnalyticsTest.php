<?php

use App\Models\CardioActivity;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Support\CardioAnalytics;
use App\Support\MeasurementAnalytics;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('cardio analytics separates types and weights rates by comparable distance and duration', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $factory = CardioActivity::factory()->for($owner)->state(['activity_date' => '2026-12-05']);
    $factory->create(['distance_metres' => 1000, 'duration_seconds' => 240]);
    $factory->create(['distance_metres' => 3000, 'duration_seconds' => 1200]);
    $factory->create(['distance_metres' => null, 'duration_seconds' => 600]);
    $factory->create(['activity_type' => 'walking', 'distance_metres' => 1000, 'duration_seconds' => 720]);
    $factory->create(['activity_type' => 'cycling', 'distance_metres' => 20000, 'duration_seconds' => 1800]);
    $factory->create(['activity_type' => 'cycling', 'distance_metres' => 10000, 'duration_seconds' => 1800]);
    $factory->create(['activity_type' => 'cycling', 'distance_metres' => null, 'duration_seconds' => 2700]);
    $factory->create(['activity_type' => 'other', 'distance_metres' => 0, 'duration_seconds' => 10]);
    $factory->create(['activity_type' => 'skipping_rope', 'activity_count' => 450, 'duration_seconds' => 300]);
    $factory->create(['activity_type' => 'skipping_rope', 'activity_count' => null, 'duration_seconds' => 60]);
    $factory->create(['activity_type' => 'boxing', 'activity_count' => null, 'duration_seconds' => 300, 'activity_date' => '2026-12-12']);
    $factory->create(['activity_type' => 'boxing', 'activity_count' => 4, 'duration_seconds' => 600, 'activity_date' => '2026-12-04']);
    $factory->for($other)->create(['distance_metres' => 99000, 'duration_seconds' => 3300]);
    WorkoutSession::factory()->for($owner)->completed()->create(['workout_date' => '2026-12-05']);

    $period = ['start' => MeasurementAnalytics::civilDate('2026-12-05'), 'end' => MeasurementAnalytics::civilDate('2026-12-12')];
    $report = CardioAnalytics::report($owner, $period);
    expect($report)->toMatchArray(['activities' => 11, 'activeDays' => 2, 'duration' => 9730])
        ->and($report['types']['running'])->toMatchArray(['distance' => 4000, 'distanceEntries' => 2, 'rateDuration' => 1440, 'rateEntries' => 2])
        ->and($report['types']['skipping_rope'])->toMatchArray(['count' => 450, 'countEntries' => 1])
        ->and($report['types']['boxing']['countEntries'])->toBe(0)
        ->and($report['types']['other'])->toMatchArray(['distance' => 0, 'distanceEntries' => 1, 'rateEntries' => 0]);

    Livewire::actingAs($owner)->test('pages::fitness.cardio-analytics')
        ->set('rangeInput', ['preset' => 'custom', 'start' => '2026-12-05', 'end' => '2026-12-12'])
        ->assertHasNoErrors()
        ->assertSeeText(['6:00 / km', '12:00 / km', '30.0 km/h', '0 km', '450', 'Recorded on 2 of 3 activities',
            'Recorded on 1 of 2 activities', 'Recorded on 0 of 1 activities', 'Not recorded', '2:42:10'])
        ->assertDontSeeText(['99 km', 'Preceding period'])
        ->set('comparePeriod', true)->assertSeeText(['27/11/2026', '04/12/2026', 'Preceding period', '0:10:00']);

    $owner->preferences()->updateOrCreate([], ['measurement_system' => 'imperial']);
    Livewire::actingAs($owner->fresh())->test('pages::fitness.cardio-analytics')
        ->set('rangeInput', ['preset' => 'custom', 'start' => '2026-12-05', 'end' => '2026-12-12'])
        ->assertSeeText(['9:39 / mi', '18.6 mph', '2.485 mi']);
});

test('cardio period controls use local today, preserve valid results and enforce the inclusive maximum', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    CardioActivity::factory()->for($owner)->create(['activity_date' => '2026-12-12', 'activity_type' => 'boxing']);
    CardioActivity::factory()->for($owner)->create(['activity_date' => '2026-12-11', 'activity_type' => 'cycling']);

    Livewire::actingAs($owner)->test('pages::fitness.cardio-analytics')
        ->assertSeeText(['12/11/2026', '11/12/2026', 'Cycling'])->assertDontSeeText('Boxing')
        ->set('rangeInput.preset', '7')->assertSeeText('05/12/2026')
        ->set('rangeInput.preset', 'custom')->assertSeeText('Enter both dates to apply the range.')
        ->set('rangeInput.start', '2025-12-11')->set('rangeInput.end', '2026-12-12')
        ->assertHasErrors('rangeInput.end')->assertSeeText('05/12/2026')
        ->set('rangeInput.end', '2026-12-11')->assertHasNoErrors()->assertSeeText('11/12/2025')
        ->set('rangeInput.start', '2025-12-10')->assertHasErrors('rangeInput.end')
        ->assertSeeText(['Choose a date range of 366 days or fewer.', '11/12/2025'])
        ->set('rangeInput.start', '2026-12-11')->set('rangeInput.end', '2026-12-10')
        ->assertHasErrors('rangeInput.end')->assertSeeText('The end date must be on or after the start date.')
        ->call('resetRange')->assertHasNoErrors()->assertSeeText('12/11/2026');
});

test('cardio duration trend retains gaps and only sums selected dates in partial weeks', function () {
    $owner = User::factory()->onboarded()->create();
    $factory = CardioActivity::factory()->for($owner);
    $factory->create(['activity_date' => '2026-10-31', 'duration_seconds' => 900]);
    $factory->create(['activity_date' => '2026-11-01', 'duration_seconds' => 135]);
    $factory->create(['activity_date' => '2026-11-02', 'duration_seconds' => 60]);
    $factory->create(['activity_date' => '2026-11-04', 'duration_seconds' => 120]);
    $factory->create(['activity_date' => '2026-12-03', 'duration_seconds' => 300]);
    $factory->create(['activity_date' => '2026-12-04', 'duration_seconds' => 900]);

    $period = ['start' => MeasurementAnalytics::civilDate('2026-11-01'), 'end' => MeasurementAnalytics::civilDate('2026-12-03')];
    $report = CardioAnalytics::report($owner, $period);
    $weekly = CardioAnalytics::durationTrend($period, $report['durationByDate']);
    expect(array_column($weekly, 'duration'))->toBe([135, 180, null, null, null, 300])
        ->and($weekly[0]['start']->toDateString())->toBe('2026-11-01')
        ->and($weekly[5]['end']->toDateString())->toBe('2026-12-03');

    $period['end'] = MeasurementAnalytics::civilDate('2026-11-04');
    $daily = CardioAnalytics::durationTrend($period, $report['durationByDate']);
    expect(array_column($daily, 'duration'))->toBe([135, 60, null, 120]);
});

test('cardio analytics protects both page loads and reactive reports and renders Khmer labels', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $other = User::factory()->onboarded()->create();

    $this->get(route('fitness.workouts.cardio.analytics'))->assertRedirect(route('login'));
    $this->actingAs($owner)->get(route('fitness.workouts.cardio.analytics'))->assertOk()
        ->assertSeeText(['វិភាគលំហាត់បេះដូង', 'មិនមានលំហាត់បេះដូងក្នុងរយៈពេលដែលបានជ្រើសទេ។']);
    $this->get(route('fitness.workouts.cardio.history'))->assertOk()->assertSeeText('ប្រវត្តិលំហាត់បេះដូង');

    $page = Livewire::test('pages::fitness.cardio-analytics');
    Livewire::actingAs($other);
    $page->set('comparePeriod', true)->assertForbidden();
});
