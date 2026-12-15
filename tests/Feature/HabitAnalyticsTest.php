<?php

use App\Models\Habit;
use App\Models\HabitCompletion;
use App\Models\HabitScheduleWindow;
use App\Models\User;
use App\Support\HabitAnalytics;
use App\Support\MeasurementAnalytics;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('daily rates exclude skipped and unfinished dates while completion totals preserve today', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Asia/Phnom_Penh'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $habit = Habit::factory()->for($owner)->withSchedule([
        'starts_at' => '2026-12-10 11:00:00', 'ends_at' => '2026-12-12 00:00:00', 'mode' => 'weekdays', 'weekdays' => [4, 5],
    ])->create(['name' => 'Read books', 'created_at' => '2026-12-10 11:00:00']);
    HabitScheduleWindow::factory()->for($habit)->create(['starts_at' => '2026-12-12 00:00:00', 'ends_at' => '2026-12-14 00:00:00', 'paused' => true]);
    HabitScheduleWindow::factory()->for($habit)->create(['starts_at' => '2026-12-14 00:00:00']);
    foreach (['2026-12-10', '2026-12-15'] as $date) {
        HabitCompletion::factory()->for($habit)->create(['local_date' => $date]);
    }
    $private = Habit::factory()->for($other)->withSchedule()->create(['name' => 'Secret habit']);

    $page = Livewire::actingAs($owner)->test('pages::habit-analytics')
        ->assertSeeText(['Read books', '33%', '1 of 3 scheduled days', 'Habit trends'])->assertDontSeeText('Secret habit');
    // One of the three due dates is complete. Today's completed date adds to the raw count only.
    $totals = $page->get('report')['totals'];
    expect($totals)->toMatchArray(['completions' => 2, 'scheduled' => 3, 'dailyDone' => 1, 'weeklyTarget' => 0]);
    $page->set('habitInput', (string) $private->id)->assertHasErrors('habitInput');
});

test('weekly scoring retains extra days, caps each target, and closes on habit-local Monday', function () {
    $owner = User::factory()->onboarded()->create();
    $habit = Habit::factory()->for($owner)->withSchedule([
        'starts_at' => '2026-12-04 22:00:00', 'ends_at' => '2026-12-07 15:00:00', 'mode' => 'weekly_target', 'weekly_target' => 7,
    ])->create(['timezone' => 'America/Los_Angeles', 'created_at' => '2026-12-04 22:00:00']);
    HabitScheduleWindow::factory()->for($habit)->create([
        'starts_at' => '2026-12-07 15:00:00', 'ends_at' => '2026-12-14 15:00:00', 'mode' => 'weekly_target', 'weekly_target' => 2,
    ]);
    HabitScheduleWindow::factory()->for($habit)->create(['starts_at' => '2026-12-14 15:00:00', 'mode' => 'weekly_target', 'weekly_target' => 2]);
    foreach (['2026-12-04', '2026-12-05', '2026-12-06', '2026-12-07', '2026-12-08', '2026-12-09'] as $date) {
        HabitCompletion::factory()->for($habit)->create(['local_date' => $date]);
    }
    Habit::factory()->for($owner)->withSchedule(['starts_at' => '2026-12-14 08:00:00', 'mode' => 'weekly_target', 'weekly_target' => 2])
        ->create(['created_at' => '2026-12-14 08:00:00']);
    $period = ['start' => MeasurementAnalytics::civilDate('2026-12-06'), 'end' => MeasurementAnalytics::civilDate('2026-12-20')];
    $zone = 'Asia/Phnom_Penh';
    $report = fn (string $now) => HabitAnalytics::report($owner->habits()->get(), $period, CarbonImmutable::parse($now, $zone));

    expect($report('2026-12-14 14:59:59')['totals'])
        ->toMatchArray(['completions' => 4, 'weeklyDays' => 3, 'weeklyCredited' => 3, 'weeklyTarget' => 3, 'weeksMet' => 1, 'weeks' => 1]);
    expect($report('2026-12-14 15:00:00')['totals'])
        ->toMatchArray(['weeklyDays' => 6, 'weeklyCredited' => 5, 'weeklyTarget' => 5, 'weeksMet' => 2, 'weeks' => 2]);
    $totals = $report('2026-12-21 15:00:00')['totals'];
    expect($totals)->toMatchArray(['weeklyDays' => 6, 'weeklyCredited' => 5, 'weeklyTarget' => 9, 'weeksMet' => 2, 'weeks' => 4])
        ->and(HabitAnalytics::percentage($totals['weeklyCredited'], $totals['weeklyTarget']))->toBe(56);
});

test('analytics uses bounded custom ranges and equal preceding comparisons', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $habit = Habit::factory()->for($owner)->withSchedule(['starts_at' => '2026-12-01 00:00:00'])->create(['created_at' => '2026-12-01 00:00:00']);
    HabitCompletion::factory()->for($habit)->create(['local_date' => '2026-12-09']);
    $page = Livewire::actingAs($owner)->test('pages::habit-analytics')
        ->set('rangeInput.preset', 'custom')->assertSet('rangePending', 'incomplete')
        ->set('rangeInput.start', '2026-12-12')->set('rangeInput.end', '2026-12-15')
        ->set('comparePeriod', true)->assertSeeText(['Selected period', 'Preceding period', '1 of 4 scheduled days'])
        ->assertSet('rangePending', false);
    expect($page->get('precedingPeriod')['start']->toDateString())->toBe('2026-12-08')
        ->and($page->get('precedingReport')['totals']['completions'])->toBe(1)
        ->and($page->get('report')['totals']['completions'])->toBe(0);
    $page->set('rangeInput.start', '2025-12-01')->assertHasErrors('rangeInput.end')
        ->assertSet('range.start', '2026-12-12');
    $this->actingAs(User::factory()->onboarded()->create());
    $page->call('resetRange')->assertForbidden();
});
