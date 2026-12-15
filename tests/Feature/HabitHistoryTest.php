<?php

use App\Actions\ManageHabit;
use App\Models\Habit;
use App\Models\HabitCompletion;
use App\Models\HabitScheduleWindow;
use App\Models\User;
use App\Support\HabitCalendar;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('history filters, paginates, and shows a calendar derived from historical schedules', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Phnom_Penh'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $habit = Habit::factory()->for($owner)->withSchedule(['starts_at' => '2026-11-15 10:00:00', 'ends_at' => '2026-12-14 00:00:00'])
        ->create(['name' => 'Morning notes', 'category' => 'Personal', 'created_at' => '2026-11-15 10:00:00']);
    HabitScheduleWindow::factory()->for($habit)->create(['starts_at' => '2026-12-14 00:00:00', 'mode' => 'weekdays', 'weekdays' => [2]]);
    HabitCompletion::factory()->for($habit)->create(['local_date' => '2026-12-13']);
    Habit::factory()->for($owner)->withSchedule()->create(['name' => 'Lunchtime walk', 'category' => 'Fitness']);
    $private = Habit::factory()->for($other)->withSchedule()->create(['name' => 'Private habit', 'category' => 'Private category']);

    $this->actingAs($owner)->get(route('habits.index'))->assertSee(route('habits.history'))->assertSee(route('habits.analytics'));
    $page = Livewire::test('pages::habit-history')->assertDontSeeText(['Private habit', 'Private category'])
        ->assertSeeText('Select one habit to see its completion calendar.')
        ->set('filterInput.category', 'Personal')->set('filterInput.habit', (string) $habit->id)
        ->assertSeeText(['Completion calendar', 'December 2026', 'Completed', 'Skipped', 'In progress', 'Not recorded', 'Dates found: 30']);

    $entries = $page->get('entries');
    expect($entries->perPage())->toBe(12)
        ->and(array_column(array_column(array_slice($entries->items(), 0, 4), 'day'), 'state'))
        ->toBe(['in_progress', 'skipped', 'completed', 'not_recorded']);
    $page->call('moveCalendar', -1)->assertSeeText('November 2026')
        ->call('setPage', 2)->assertDontSeeHtml('datetime="2026-12-13"');
    expect($page->get('entries')->currentPage())->toBe(2);
    $page->set('filterInput.start', '2026-12-13')->assertSeeText('Dates found: 3');
    expect($page->get('entries')->currentPage())->toBe(1);
    $page->set('filterInput.category', 'Fitness')->assertSeeText('No habit dates match these filters.')
        ->set('filterInput.habit', (string) $private->id)->assertHasErrors('filterInput.habit');
});

test('corrections use 30 habit-local dates, preserve cleared revisions, and reject stale tabs', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15T07:59:59Z'));
    $owner = User::factory()->onboarded()->create();
    $habit = Habit::factory()->for($owner)->withSchedule(['starts_at' => '2026-11-01 00:00:00'])
        ->create(['timezone' => 'America/Los_Angeles', 'created_at' => '2026-11-01 00:00:00']);
    $id = $habit->id;
    $date = '2026-11-15';
    $page = Livewire::actingAs($owner)->test('pages::habit-history');
    $page->call('openCorrection', $id, '2026-11-14')->assertHasErrors('checkIn')
        ->call('openCorrection', $id, '2026-12-15')->assertHasErrors('checkIn')
        ->call('openCorrection', $id, $date)->assertHasNoErrors()->assertSeeText('Mark complete?');
    $stale = Livewire::test('pages::habit-history')->call('openCorrection', $id, $date);
    $page->call('saveCorrection')->assertHasNoErrors()->assertSet('correction', null);
    $stale->call('saveCorrection')->assertHasErrors('checkIn');
    $page->call('openCorrection', $id, $date)->assertSeeText('Clear this completion?')
        ->call('saveCorrection')->assertHasNoErrors();
    $row = $habit->completions()->sole();
    expect($row->local_date->toDateString())->toBe($date)->and($row->completed_at)->toBeNull()->and($row->revision)->toBe(2);

    $page->call('openCorrection', $id, $date)->assertHasNoErrors();
    $this->travel(1)->second();
    $page->call('saveCorrection')->assertHasErrors('checkIn');
    $page->call('openCorrection', $id, '2026-12-15')->assertHasNoErrors()
        ->call('saveCorrection')->assertHasNoErrors();
    expect($habit->completions()->whereNotNull('completed_at')->sole()->local_date->toDateString())->toBe('2026-12-15');
});

test('pause and archival prevent stale corrections and history keeps gaps after restoration', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $habit = Habit::factory()->for($owner)->withSchedule()->create();
    $id = $habit->id;
    $manage = app(ManageHabit::class);
    $this->travel(1)->day();
    $page = Livewire::actingAs($owner)->test('pages::habit-history')->call('openCorrection', $id, '2026-12-09');
    $manage->changeStatus($owner, $id, 0, 'paused');
    $page->call('saveCorrection')->assertHasErrors('checkIn');
    $page->call('openCorrection', $id, '2026-12-09')->call('saveCorrection')->assertHasNoErrors();
    $this->travel(1)->day();
    $manage->changeStatus($owner, $id, 1, 'archived');
    $this->travel(2)->days();
    $page = Livewire::test('pages::habit-history')->assertSeeText(['Archived', 'Completed'])->assertDontSeeText('Correct check-in');
    $page->call('openCorrection', $id, '2026-12-09')->assertHasErrors('checkIn');
    $manage->changeStatus($owner, $id, 2, 'active');
    $history = Livewire::test('pages::habit-history')->get('entries');
    expect(array_column(array_column($history->items(), 'day'), 'state'))
        ->toBe(['in_progress', 'skipped', 'skipped', 'not_recorded', 'completed']);
    $this->travel(1)->second();
    $page->call('openCorrection', $id, '2026-12-12')->assertHasErrors('checkIn');
    $page->call('openCorrection', $id, '2026-12-13')->assertHasNoErrors();
    expect($habit->fresh()->scheduleWindows()->effectiveAt(HabitCalendar::now())->sole()->paused)->toBeFalse();
});

test('habit history protects guest, incomplete onboarding, foreign records, and stale account snapshots', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $habit = Habit::factory()->for($other)->withSchedule()->create();
    $this->get(route('habits.history'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('habits.history'))->assertRedirect(route('onboarding.index'));
    Livewire::actingAs($owner)->test('pages::habit-history')
        ->call('openCorrection', $habit->id, HabitCalendar::now()->toDateString())->assertNotFound();
    $page = Livewire::test('pages::habit-history');
    $this->actingAs($other);
    $page->call('resetFilters')->assertForbidden();
    $this->assertDatabaseEmpty('habit_completions');
});

test('habit history renders localized labels while preserving the saved habit name', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    Habit::factory()->for($owner)->withSchedule(['starts_at' => HabitCalendar::now()->subDay()])->create(['name' => 'Read novels']);
    $this->actingAs($owner)->get(route('habits.history'))->assertOk()
        ->assertSeeText(['ប្រវត្តិទម្លាប់', 'ប្រតិទិនបំពេញទម្លាប់', 'Read novels']);
});
