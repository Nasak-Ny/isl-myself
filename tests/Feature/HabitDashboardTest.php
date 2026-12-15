<?php

use App\Models\Habit;
use App\Models\HabitCompletion;
use App\Models\HabitScheduleWindow;
use App\Models\User;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

test('overview renders a compact interactive checklist with account-scoped totals and separate weekly progress', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16T01:00:00Z'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $daily = Habit::factory()->for($owner)->withSchedule(['starts_at' => '2026-12-12 00:00:00']);
    $read = $daily->create(['name' => 'A Read <chapter>', 'timezone' => 'America/Los_Angeles']);
    foreach (['B Stretch', 'C Write', 'D Meditate'] as $name) {
        $daily->create(['name' => $name]);
    }
    $last = $daily->create(['name' => 'E Practice']);
    HabitCompletion::factory()->for($last)->create(['local_date' => '2026-12-16']);
    $weekly = Habit::factory()->for($owner)->withSchedule(['starts_at' => '2026-12-13 00:00:00', 'mode' => 'weekly_target', 'weekly_target' => 2])
        ->create(['name' => 'Call family']);
    HabitCompletion::factory()->for($weekly)->create(['local_date' => '2026-12-14']);
    Habit::factory()->for($other)->withSchedule()->create(['name' => 'Private foreign habit']);

    DB::enableQueryLog();
    $response = $this->actingAs($owner)->get(route('dashboard'))->assertOk();
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => preg_match('/\b(habits|habit_schedule_windows|habit_completions)\b/', $sql) === 1);
    DB::disableQueryLog();
    expect($queries)->toHaveCount(3);

    $response->assertSeeText(["Today's habits", '1 of 5 completed', 'Showing 4 of 5 in this group', '1 of 2 days completed', 'Call family'])
        ->assertDontSeeText(['E Practice', 'Private foreign habit'])
        ->assertSee('A Read <chapter>')->assertDontSeeHtml('A Read <chapter>');
    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    $card = $document->querySelector('[aria-labelledby="overview-habits-heading"]');
    expect($card->querySelector('a')->getAttribute('href'))->toBe(route('habits.index'))
        ->and($card->querySelector('[data-habit-id="'.$read->id.'"]')->getAttribute('x-on:change'))->toBe('change($el)')
        ->and($card->querySelector('time')->getAttribute('datetime'))->toBe('2026-12-15');

    $id = $read->id;
    $window = $read->scheduleWindows()->sole()->id;
    $date = '2026-12-15';
    $overview = Livewire::test('pages::habit-checklist', ['overview' => true])->assertSet("controls.$id.date", $date);
    $stale = Livewire::test('pages::habit-checklist', ['overview' => true]);
    $overview->call('saveCompletion', $id, $date, $window, 0, true)->assertReturned(['revision' => 1])
        ->assertSeeText(['2 of 5 completed', '1 of 2 days completed']);
    $stale->call('saveCompletion', $id, $date, $window, 0, false)
        ->assertReturned(['error' => 'This check-in changed elsewhere. Review the saved state and try again.'])
        ->assertSet("controls.$id.checked", true);
    $overview->call('saveCompletion', $id, $date, $window, 1, false)->assertReturned(['revision' => 2])
        ->assertSeeText(['1 of 5 completed', '1 of 2 days completed']);
    $completion = $read->completions()->sole();
    expect($completion->local_date->toDateString())->toBe($date)
        ->and($completion->revision)->toBe(2)->and($completion->completed_at)->toBeNull();
    $weeklyWindow = $weekly->scheduleWindows()->sole()->id;
    $overview->call('saveCompletion', $weekly->id, '2026-12-16', $weeklyWindow, 0, true)->assertReturned(['revision' => 1])
        ->assertSeeText(['1 of 5 completed', '2 of 2 days completed']);
});

test('journal uses the selected civil date and saved eligibility for archived and rescheduled habits', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15T01:00:00Z'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $habits = Habit::factory()->for($owner);
    $archived = $habits->withSchedule(['starts_at' => '2026-12-09 00:00:00', 'ends_at' => '2026-12-13 15:00:00'])
        ->create(['name' => 'Archived swim', 'status' => 'archived', 'archived_at' => '2026-12-13 15:00:00', 'created_at' => '2026-12-09 00:00:00']);
    HabitCompletion::factory()->for($archived)->create(['local_date' => '2026-12-12']);
    $changed = $habits->withSchedule(['starts_at' => '2026-12-08 00:00:00', 'ends_at' => '2026-12-14 00:00:00'])
        ->create(['name' => 'Rescheduled read', 'created_at' => '2026-12-08 00:00:00']);
    HabitScheduleWindow::factory()->for($changed)->create(['starts_at' => '2026-12-14 00:00:00', 'mode' => 'weekdays', 'weekdays' => [2]]);
    $weekly = $habits->withSchedule(['starts_at' => '2026-12-08 00:00:00', 'mode' => 'weekly_target', 'weekly_target' => 2])
        ->create(['name' => 'Flexible walk', 'created_at' => '2026-12-08 00:00:00']);
    HabitCompletion::factory()->for($weekly)->create(['local_date' => '2026-12-12']);
    $differentZone = $habits->withSchedule(['starts_at' => '2026-12-14 15:00:00'])
        ->create(['name' => 'West Coast stretch', 'timezone' => 'America/Los_Angeles', 'created_at' => '2026-12-14 15:00:00']);
    HabitCompletion::factory()->for($differentZone)->create(['local_date' => '2026-12-14']);
    Habit::factory()->for($other)->withSchedule(['starts_at' => '2026-12-01 00:00:00'])
        ->create(['name' => 'Private diary habit', 'created_at' => '2026-12-01 00:00:00']);

    DB::enableQueryLog();
    $response = $this->actingAs($owner)->get(route('journal.index', ['date' => '2026-12-12']))->assertOk()
        ->assertSeeText(['No journal entry for this date.', 'Archived swim', 'Rescheduled read', '1 of 2 completed', 'Flexible walk'])
        ->assertDontSeeText(['Private diary habit', 'West Coast stretch']);
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => preg_match('/\b(habits|habit_schedule_windows|habit_completions)\b/', $sql) === 1);
    DB::disableQueryLog();
    expect($queries)->toHaveCount(3);
    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    $card = $document->querySelector('[data-daily-activity="habits"]');
    expect($card->textContent)->toContain('Not recorded', 'Weekly targets')
        ->and($card->querySelector('input'))->toBeNull()
        ->and($card->querySelector('a')->getAttribute('href'))->toBe(route('habits.history'));

    $this->get(route('journal.index', ['date' => '2026-12-14']))->assertSeeText(['West Coast stretch', 'America/Los_Angeles', '1 of 1 completed'])
        ->assertDontSeeText(['Rescheduled read', 'Archived swim']);
    $this->get(route('journal.index', ['date' => '2026-12-15']))->assertSeeText(['Rescheduled read', '0 of 1 completed'])
        ->assertDontSeeText('West Coast stretch');
    $this->get(route('journal.index', ['date' => '2026-12-07']))->assertSeeText('No habit activity on this date.');
    $this->assertDatabaseEmpty('journal_entries');
});

test('hidden or unauthorized habits produce no habit queries on either workspace surface', function (string $restriction) {
    $owner = User::factory()->onboarded()->create();
    Habit::factory()->for($owner)->withSchedule()->create(['name' => 'Private hidden habit']);
    if ($restriction === 'hidden') {
        app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::HABITS, false);
    } else {
        Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && $arguments === [Habit::class] ? false : null);
    }
    DB::enableQueryLog();
    $this->actingAs($owner)->get(route('dashboard'))->assertOk()
        ->assertDontSeeHtml('id="overview-habits-heading"')->assertDontSeeText('Private hidden habit');
    $this->get(route('journal.index'))->assertOk()
        ->assertDontSeeHtml('data-daily-activity="habits"')->assertDontSeeText('Private hidden habit');
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($queries->filter(fn (string $sql): bool => preg_match('/\b(habits|habit_schedule_windows|habit_completions)\b/', $sql) === 1))->toBeEmpty();
})->with(['hidden', 'unauthorized']);

test('an open overview cannot save after hiding habits and the full checklist stays available', function () {
    $owner = User::factory()->onboarded()->create();
    $habit = Habit::factory()->for($owner)->withSchedule()->create();
    $component = Livewire::actingAs($owner)->test('pages::habit-checklist', ['overview' => true]);
    $control = $component->get('controls')[$habit->id];
    $registry = app(FeatureRegistry::class);
    $registry->setVisibility($owner, FeatureRegistry::HABITS, false);

    DB::enableQueryLog();
    $component->call('saveCompletion', $habit->id, $control['date'], $control['scheduleId'], 0, true)->assertNotFound();
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($queries->filter(fn (string $sql): bool => preg_match('/\b(habits|habit_schedule_windows|habit_completions)\b/', $sql) === 1))->toBeEmpty();
    $this->assertDatabaseEmpty('habit_completions');
    $this->get(route('habits.index'))->assertOk()->assertSeeText($habit->name);
    $registry->setVisibility($owner, FeatureRegistry::HABITS, true);
    $this->get(route('dashboard'))->assertOk()->assertSeeText($habit->name);
});

test('overview check-ins reject foreign habits and accounts switched in an open tab', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $ownHabit = Habit::factory()->for($owner)->withSchedule()->create();
    $private = Habit::factory()->for($other)->withSchedule()->create();
    $ownWindow = $ownHabit->scheduleWindows()->sole()->id;
    $foreignWindow = $private->scheduleWindows()->sole()->id;
    $date = now()->toDateString();

    Livewire::actingAs($owner)->test('pages::habit-checklist', ['overview' => true])
        ->call('saveCompletion', $private->id, $date, $foreignWindow, 0, true)->assertNotFound();
    $stale = Livewire::test('pages::habit-checklist', ['overview' => true]);
    $this->actingAs($other);
    $stale->call('saveCompletion', $ownHabit->id, $date, $ownWindow, 0, true)->assertForbidden();
    $this->assertDatabaseEmpty('habit_completions');
});

test('both summaries render useful empty states in Khmer', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSeeText('ទម្លាប់ថ្ងៃនេះ')
        ->assertSeeHtml('aria-labelledby="overview-habits-heading"')->assertDontSeeHtml('data-habit-id=');
    $this->get(route('journal.index'))->assertOk()->assertSeeText('មិនមានសកម្មភាពទម្លាប់នៅថ្ងៃនេះទេ។');
});
