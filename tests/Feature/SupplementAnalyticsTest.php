<?php

use App\Models\Supplement;
use App\Models\SupplementIntake;
use App\Models\SupplementScheduleWindow;
use App\Models\User;
use App\Support\MeasurementAnalytics;
use App\Support\SupplementAnalytics;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('supplement consistency uses closed local dates, saved schedule versions and archive-day exclusions', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16T01:00:00Z'));
    $owner = User::factory()->onboarded()->create();
    $west = Supplement::factory()->for($owner)->create(['name' => 'West coast', 'unit' => 'g', 'timezone' => 'America/Los_Angeles']);
    $old = SupplementScheduleWindow::factory()->for($west)->create(['starts_on' => '2026-12-13', 'ends_on' => '2026-12-15']);
    $new = SupplementScheduleWindow::factory()->for($west)->create(['slot_key' => $old->slot_key, 'starts_on' => '2026-12-15']);
    SupplementIntake::factory()->planned($old)->create(['local_date' => '2026-12-14', 'amount' => '0.100']);
    SupplementIntake::factory()->planned($new)->create(['local_date' => '2026-12-15', 'amount' => '0.200']);
    SupplementIntake::factory()->for($west)->create(['local_date' => '2026-12-15', 'amount' => '0.300']);

    $archived = Supplement::factory()->for($owner)->create(['name' => 'Archived product', 'unit' => 'mg', 'archived_at' => '2026-12-15 14:00:00']);
    SupplementScheduleWindow::factory()->for($archived)->create(['starts_on' => '2026-12-13', 'ends_on' => '2026-12-15']);
    $recorded = SupplementScheduleWindow::factory()->for($archived)->create(['starts_on' => '2026-12-13', 'ends_on' => '2026-12-15', 'weekdays' => [2]]);
    SupplementScheduleWindow::factory()->for($archived)->create(['starts_on' => '2026-12-13', 'ends_on' => '2026-12-15', 'weekdays' => [2]]);
    SupplementScheduleWindow::factory()->for($archived)->create(['starts_on' => '2026-12-13', 'ends_on' => '2026-12-15', 'paused' => true]);
    SupplementIntake::factory()->planned($recorded)->create(['local_date' => '2026-12-15', 'amount' => '1.250']);

    $period = ['start' => MeasurementAnalytics::civilDate('2026-12-13'), 'end' => MeasurementAnalytics::civilDate('2026-12-16')];
    $report = SupplementAnalytics::report($owner->supplements()->orderBy('name')->get(), $period, now()->toImmutable());
    expect($report['totals'])->toBe(['recorded' => 3, 'unplanned' => 1, 'eligible' => 5, 'closedRecorded' => 2]);
    expect(SupplementAnalytics::percentage($report['totals']))->toBe(40);
    expect($report['trend'][1]['counts'])->toBe(['recorded' => 3, 'unplanned' => 1, 'eligible' => 3, 'closedRecorded' => 2]);
    expect((string) $report['products'][0]['amounts']['mg'])->toBe('1.250');
    expect((string) $report['products'][1]['amounts']['g'])->toBe('0.600');

    $this->travelTo(CarbonImmutable::parse('2026-12-16T08:00:00Z'));
    $report = SupplementAnalytics::report($west->newCollection([$west]), $period, now()->toImmutable());
    expect($report['totals'])->toBe(['recorded' => 2, 'unplanned' => 1, 'eligible' => 3, 'closedRecorded' => 2]);
    expect($report['trend'][1]['counts'])->toBe(['recorded' => 2, 'unplanned' => 1, 'eligible' => 2, 'closedRecorded' => 2]);
});

test('analytics reuses bounded custom ranges and compares a preceding period while keeping missing amounts distinct from zero', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00', 'Asia/Phnom_Penh'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $product = Supplement::factory()->for($owner)->create(['name' => 'Own supplement']);
    $window = SupplementScheduleWindow::factory()->for($product)->create(['starts_on' => '2026-12-08']);
    SupplementIntake::factory()->planned($window)->create(['local_date' => '2026-12-09']);
    $empty = Supplement::factory()->for($owner)->create(['name' => 'Unscheduled supplement']);
    $foreign = Supplement::factory()->for($other)->create(['name' => 'Foreign supplement']);
    SupplementIntake::factory()->for($foreign)->create();

    $page = Livewire::actingAs($owner)->test('pages::fitness.supplement-analytics')
        ->assertDontSeeText('Foreign supplement')->set('rangeInput.preset', 'custom')->assertSet('rangePending', 'incomplete')
        ->set('rangeInput.start', '2026-12-12')->set('rangeInput.end', '2026-12-15')
        ->set('supplementInput', (string) $product->id)->set('comparePeriod', true)
        ->assertSeeText(['Selected period', 'Preceding period', '0%', '1 of 4 eligible slots recorded', 'No recorded amounts.', 'Supplement trends']);
    expect($page->get('precedingPeriod')['start']->toDateString())->toBe('2026-12-08');
    expect($page->get('report')['totals']['eligible'])->toBe(4);
    expect($page->get('precedingReport')['totals']['recorded'])->toBe(1);
    $page->set('rangeInput.start', '2025-12-01')->assertHasErrors('rangeInput.end')->assertSet('range.start', '2026-12-12');
    $page->set('supplementInput', (string) $foreign->id)->assertHasErrors('supplementInput');
    $page->set('supplementInput', (string) $empty->id)->assertSeeText('No eligible slots on closed dates.');
    $page->assertDontSeeHtml('id="supplement-consistency-title"')->assertDontSeeHtml('<ui-progress');
    expect(SupplementAnalytics::percentage($page->get('report')['totals']))->toBeNull();
    expect($page->get('report')['products'][0]['amounts'])->toBe([]);
});

test('the weekly chart weights eligible slots, separates gaps from zero, and follows the supplement filter', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $daily = Supplement::factory()->for($owner)->create(['name' => 'Daily supplement', 'unit' => 'g']);
    $occasional = Supplement::factory()->for($owner)->create(['name' => 'Occasional supplement', 'unit' => 'mg']);
    $scheduled = SupplementScheduleWindow::factory()->for($daily)->create(['starts_on' => '2026-11-23', 'ends_on' => '2026-11-30']);
    $resumed = SupplementScheduleWindow::factory()->for($daily)->create(['starts_on' => '2026-12-07', 'slot_key' => $scheduled->slot_key]);
    $single = SupplementScheduleWindow::factory()->for($occasional)->create(['starts_on' => '2026-11-23', 'ends_on' => '2026-11-24']);
    SupplementIntake::factory()->planned($single)->create(['local_date' => '2026-11-23', 'amount' => '10']);
    SupplementIntake::factory()->planned($resumed)->create(['local_date' => '2026-12-07', 'amount' => '2.5']);

    $page = Livewire::actingAs($owner)->test('pages::fitness.supplement-analytics')
        ->set('rangeInput.preset', 'custom')->set('rangeInput.start', '2026-11-23')->set('rangeInput.end', '2026-12-15');

    $page->assertSeeText(['Weekly recording consistency · All supplements', 'View weekly values', '13%', '1 of 8 eligible slots recorded', '10 mg', '2.5 g'])
        ->assertSeeHtml('id="supplement-consistency-title"')
        ->assertSeeHtml('y="38" text-anchor="end" fill="currentColor" font-size="17">100</text>')
        ->assertSeeHtml('y="228" text-anchor="end" fill="currentColor" font-size="17">0</text>')
        ->assertSeeHtml('wire:key="supplement-consistency-reading-2026-11-23"')
        ->assertDontSeeHtml('wire:key="supplement-consistency-reading-2026-11-30"')
        ->assertSeeHtml('wire:key="supplement-consistency-reading-2026-12-14"')
        ->assertDontSeeHtml('wire:key="supplement-consistency-line-0"')
        ->assertSeeHtml('wire:key="supplement-consistency-line-1"')
        ->assertSeeHtml('aria-valuetext="1 of 16 eligible slots recorded"')
        ->assertSeeHtml('aria-valuetext="1 of 1 eligible slots recorded"');

    $page->set('supplementInput', (string) $occasional->id)
        ->assertSeeText(['Weekly recording consistency · Occasional supplement', '100%', '10 mg'])
        ->assertDontSeeText(['13%', '2.5 g'])
        ->assertDontSeeHtml('wire:key="supplement-consistency-reading-2026-12-14"')
        ->assertDontSeeHtml('<polyline');

    $page->set('supplementInput', '')->assertSeeText('13%');
});
