<?php

use App\Models\RecoveryEntry;
use App\Models\User;
use App\Support\MeasurementAnalytics;
use App\Support\RecoveryAnalytics;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Livewire\Livewire;

test('recovery analytics counts notes-only check-ins, explicit zero and recorded ratings separately', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $entries = RecoveryEntry::factory()->for($owner);
    $entries->create(['recovery_date' => '2026-12-05', 'sleep_duration_seconds' => 86400]);
    $entries->create(['recovery_date' => '2026-12-06', 'sleep_duration_seconds' => 18000, 'sleep_quality' => 5]);
    $entries->create(['recovery_date' => '2026-12-09', 'sleep_duration_seconds' => null, 'notes' => 'Notes only']);
    $entries->create(['recovery_date' => '2026-12-10', 'sleep_duration_seconds' => 28800, 'sleep_quality' => 4, 'energy' => 2]);
    $entries->create(['recovery_date' => '2026-12-11', 'sleep_duration_seconds' => null, 'notes' => 'A private note']);
    $entries->create(['recovery_date' => '2026-12-12', 'sleep_duration_seconds' => 0, 'energy' => 4, 'muscle_soreness' => 2]);
    $entries->create(['recovery_date' => '2026-12-13', 'sleep_duration_seconds' => null, 'sleep_quality' => 2, 'muscle_soreness' => 4]);
    $entries->create(['recovery_date' => '2026-12-14', 'sleep_duration_seconds' => 86400]);
    RecoveryEntry::factory()->for($other)->create(['recovery_date' => '2026-12-11', 'sleep_duration_seconds' => 86400, 'energy' => 5]);

    $period = ['start' => MeasurementAnalytics::civilDate('2026-12-10'), 'end' => MeasurementAnalytics::civilDate('2026-12-13')];
    $report = RecoveryAnalytics::report($owner, $period);
    expect($report['loggedDays'])->toBe(4)
        ->and($report['metrics'])->toBe([
            'sleep_duration_seconds' => ['average' => 14400.0, 'days' => 2],
            'sleep_quality' => ['average' => 3.0, 'days' => 2],
            'energy' => ['average' => 3.0, 'days' => 2],
            'muscle_soreness' => ['average' => 3.0, 'days' => 2],
        ]);
    $buckets = RecoveryAnalytics::trend($period, $report['byDate'], 'sleep_duration_seconds');
    expect(array_column($buckets, 'average'))->toBe([28800.0, null, 0.0, null]);

    $page = Livewire::actingAs($owner)->test('pages::fitness.recovery-analytics')
        ->set('rangeInput', ['preset' => 'custom', 'start' => '2026-12-10', 'end' => '2026-12-13'])
        ->assertHasNoErrors()
        ->assertSeeText(['4 h 0 min', '3.0 / 5', 'Recorded on 2 of 4 days', 'Logged on 4 of 4 days', '0 h 0 min',
            'Sleep duration trend', 'Sleep quality trend', 'Energy trend', 'Muscle soreness trend'])
        ->assertDontSeeText(['Preceding period', 'A private note', '24 h 0 min']);
    $document = HTMLDocument::createFromString($page->html(), LIBXML_NOERROR, 'UTF-8');
    $chart = $document->querySelector('svg[aria-labelledby^="recovery-sleep-duration-seconds-title"]');
    expect($chart->querySelectorAll('circle')->length)->toBe(2)
        ->and($chart->querySelectorAll('polyline')->length)->toBe(0);

    $page->set('comparePeriod', true)
        ->assertSeeText(['Preceding period', '06/12/2026', '09/12/2026', '5 h 0 min', '5.0 / 5',
            'Logged on 2 of 4 days', 'Recorded on 1 of 4 days', 'Not recorded', 'Recorded on 0 of 4 days']);
});

test('recovery analytics uses local today and preserves results until the custom range is valid', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $entries = RecoveryEntry::factory()->for($owner);
    $entries->create(['recovery_date' => '2026-12-13', 'sleep_duration_seconds' => 25200]);
    $entries->create(['recovery_date' => '2026-12-14', 'sleep_duration_seconds' => 86400]);

    Livewire::actingAs($owner)->test('pages::fitness.recovery-analytics')
        ->assertSeeText(['13/12/2026', '7 h 0 min'])->assertDontSeeText('24 h 0 min')
        ->set('rangeInput.preset', '7')->assertSeeText('07/12/2026')
        ->set('rangeInput.preset', 'custom')->assertSeeText('Enter both dates to apply the range.')
        ->set('rangeInput.start', '2025-12-13')->set('rangeInput.end', '2026-12-14')
        ->assertHasErrors('rangeInput.end')->assertSeeText('07/12/2026')
        ->set('rangeInput.end', '2026-12-13')->assertHasNoErrors()->assertSeeText('13/12/2025')
        ->set('rangeInput.start', '2025-12-12')->assertHasErrors('rangeInput.end')
        ->assertSeeText(['Choose a date range of 366 days or fewer.', '13/12/2025'])
        ->set('rangeInput.start', '2026-12-13')->set('rangeInput.end', '2026-12-12')
        ->assertHasErrors('rangeInput.end')->assertSeeText('The end date must be on or after the start date.')
        ->call('resetRange')->assertHasNoErrors()->assertSeeText('14/11/2026');
});

test('weekly recovery trends average contributing dates and preserve partial weeks and gaps', function () {
    $owner = User::factory()->onboarded()->create();
    $entries = RecoveryEntry::factory()->for($owner);
    $entries->create(['recovery_date' => '2026-10-31', 'energy' => 5, 'sleep_duration_seconds' => 86400]);
    $entries->create(['recovery_date' => '2026-11-01', 'energy' => 1, 'sleep_duration_seconds' => 0]);
    $entries->create(['recovery_date' => '2026-11-02', 'energy' => 2, 'sleep_duration_seconds' => 18000]);
    $entries->create(['recovery_date' => '2026-11-04', 'energy' => 3, 'sleep_duration_seconds' => null]);
    $entries->create(['recovery_date' => '2026-12-03', 'energy' => null, 'sleep_duration_seconds' => 25200]);
    $entries->create(['recovery_date' => '2026-12-04', 'energy' => 5, 'sleep_duration_seconds' => 86400]);

    $period = ['start' => MeasurementAnalytics::civilDate('2026-11-01'), 'end' => MeasurementAnalytics::civilDate('2026-12-03')];
    $report = RecoveryAnalytics::report($owner, $period);
    $sleep = RecoveryAnalytics::trend($period, $report['byDate'], 'sleep_duration_seconds');
    $energy = RecoveryAnalytics::trend($period, $report['byDate'], 'energy');
    expect($sleep[0]['start']->toDateString())->toBe('2026-11-01')
        ->and($sleep[5]['end']->toDateString())->toBe('2026-12-03')
        ->and(array_column($sleep, 'average'))->toBe([0.0, 18000.0, null, null, null, 25200.0])
        ->and(array_column($sleep, 'days'))->toBe([1, 1, 0, 0, 0, 1])
        ->and(array_column($energy, 'average'))->toBe([1.0, 2.5, null, null, null, null])
        ->and(array_column($energy, 'days'))->toBe([1, 2, 0, 0, 0, 0]);
});
