<?php

use App\Actions\ManageHabit;
use App\Models\Habit;
use App\Models\HabitCompletion;
use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\HabitCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('an owner can create a private habit with each supported schedule', function (array $draft, array $schedule, string $label) {
    $this->travelTo(CarbonImmutable::parse('2026-12-11 18:00', 'America/Los_Angeles'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);

    Livewire::actingAs($owner)->test('pages::habits')->call('newHabit')
        ->assertDispatched('modal-show', name: 'edit-habit')
        ->set('draft', ['name' => '  Reading  ', 'description' => "A private note\nabout reading.", 'category' => '  Learning  ', ...$draft])
        ->call('saveHabit')->assertHasNoErrors()->assertSet('editorBaseline', null)
        ->assertSeeText(['Reading', 'Learning', $label, 'America/Los_Angeles']);
    $habit = $owner->habits()->sole();
    expect($habit->only(['name', 'description', 'category', 'status', 'timezone', 'revision']))->toBe([
        'name' => 'Reading', 'description' => "A private note\nabout reading.", 'category' => 'Learning',
        'status' => 'active', 'timezone' => 'America/Los_Angeles', 'revision' => 0,
    ]);
    expect($habit->scheduleWindows()->sole()->settings())->toBe($schedule);
    $this->assertDatabaseEmpty('habit_completions');
})->with([
    'daily' => [['mode' => 'daily'], ['mode' => 'daily', 'weekdays' => null, 'weekly_target' => null], 'Daily'],
    'weekday' => [
        ['mode' => 'weekdays', 'weekdays' => [7 => true, 2 => true, 4 => false]],
        ['mode' => 'weekdays', 'weekdays' => [2, 7], 'weekly_target' => null], 'Tuesday, Sunday',
    ],
    'weekly' => [
        ['mode' => 'weekly_target', 'weekly_target' => '7'],
        ['mode' => 'weekly_target', 'weekdays' => null, 'weekly_target' => 7], 'Adjusted target this week is 3 days.',
    ],
]);

test('invalid habit fields preserve the draft and do not create partial records', function (array $draft, string $error) {
    $owner = User::factory()->onboarded()->create();
    Livewire::actingAs($owner)->test('pages::habits')->call('newHabit')
        ->set('draft', array_replace(['name' => 'Reading', 'mode' => 'daily'], $draft))
        ->call('saveHabit')->assertHasErrors($error)->assertSet('editorBaseline.id', null);
    $this->assertDatabaseEmpty('habits');
    $this->assertDatabaseEmpty('habit_schedule_windows');
})->with([
    'blank name' => [['name' => " \u{00A0} "], 'draft.name'],
    'long category' => [['category' => str_repeat('a', Habit::CATEGORY_LIMIT + 1)], 'draft.category'],
    'unknown mode' => [['mode' => 'hourly'], 'draft.mode'],
    'no weekdays' => [['mode' => 'weekdays', 'weekdays' => [1 => false]], 'draft.weekdays'],
    'unknown weekday' => [['mode' => 'weekdays', 'weekdays' => [8 => true]], 'draft.weekdays'],
    'invalid flag' => [['mode' => 'weekdays', 'weekdays' => [1 => 'on']], 'draft.weekdays.1'],
    'weekly target zero' => [['mode' => 'weekly_target', 'weekly_target' => 0], 'draft.weekly_target'],
    'weekly target over seven' => [['mode' => 'weekly_target', 'weekly_target' => 8], 'draft.weekly_target'],
    'injected ownership and timezone' => [['user_id' => 999, 'timezone' => 'UTC'], 'draft'],
]);

test('habit schedule edits replace pending changes and take effect at Monday midnight in the fixed timezone', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-07 18:00', 'America/New_York'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/New_York']);
    $draft = ['name' => 'Walk', 'mode' => 'daily'];
    $action = app(ManageHabit::class);
    $token = (string) Str::uuid();
    $action->save($owner, $draft, null, null, $token);
    $action->save($owner, $draft, null, null, $token);
    $habit = $owner->habits()->sole();
    $dayOne = $habit->scheduleWindows()->sole();
    $owner->preferences()->update(['timezone' => 'Asia/Phnom_Penh']);

    $page = Livewire::actingAs($owner->fresh())->test('pages::habits')->call('editHabit', $habit->id)
        ->set('draft.mode', 'weekdays')->set('draft.weekdays.1', true)->call('saveHabit')
        ->assertHasNoErrors()->assertSeeText('Monday starts on 09/03/2026.');
    $firstPending = $habit->scheduleWindows()->latest('id')->firstOrFail();
    expect($firstPending->starts_at->toISOString())->toBe('2026-03-09T04:00:00.000000Z')
        ->and($dayOne->fresh()->ends_at->equalTo($firstPending->starts_at))->toBeTrue();
    $page->call('editHabit', $habit->id)->set('draft.mode', 'daily')->call('saveHabit')->assertHasNoErrors();
    expect($dayOne->fresh()->ends_at)->toBeNull();
    expect($habit->scheduleWindows()->count())->toBe(1);
    $page->call('editHabit', $habit->id)->set('draft.mode', 'weekly_target')->set('draft.weekly_target', '4')
        ->call('saveHabit')->assertHasNoErrors()->assertSeeText('4 days per week starts on 09/03/2026.');
    $this->assertModelMissing($firstPending);

    $this->travelTo(CarbonImmutable::parse('2026-03-09T03:59:59Z'));
    expect($habit->scheduleWindows()->effectiveAt(HabitCalendar::now())->sole()->mode)->toBe('daily');
    $this->travelTo(CarbonImmutable::parse('2026-03-09T04:00:00Z'));
    expect($habit->scheduleWindows()->effectiveAt(HabitCalendar::now())->sole()->mode)->toBe('weekly_target')
        ->and($habit->fresh()->timezone)->toBe('America/New_York');
    $this->assertModelExists($dayOne);
});

test('pause resume archive and restore preserve historical windows and completion dates', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $habit = Habit::factory()->for($owner)->withSchedule(['mode' => 'weekly_target', 'weekly_target' => 7])->create(['name' => 'Practice']);
    $completion = HabitCompletion::factory()->for($habit)->create(['local_date' => '2026-12-08']);
    $current = $habit->scheduleWindows()->sole();
    $page = Livewire::actingAs($owner)->test('pages::habits')->assertSeeText('Adjusted target this week is 6 days.');
    $this->travel(10)->minutes();
    $page->call('changeStatus', $habit->id, 0, 'paused')->assertHasNoErrors()->assertSeeText('Paused');
    expect($current->fresh()->ends_at->equalTo(HabitCalendar::now()))->toBeTrue();
    expect($habit->scheduleWindows()->effectiveAt(HabitCalendar::now())->sole()->paused)->toBeTrue();

    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00', 'Asia/Phnom_Penh'));
    $page->call('changeStatus', $habit->id, 1, 'active')->assertHasNoErrors()->assertSeeText('Adjusted target this week is 5 days.');
    $page->call('editHabit', $habit->id)->set('draft.mode', 'daily')->call('saveHabit')->assertHasNoErrors();
    $pending = $habit->scheduleWindows()->where('starts_at', '>', HabitCalendar::now())->sole();
    $page->call('confirmArchive', $habit->id, 3)->assertDispatched('modal-show', name: 'archive-habit')
        ->call('cancelArchive')->assertSet('pendingArchive', null);
    expect($habit->fresh()->status)->toBe('active');

    $this->travel(5)->minutes();
    $page->call('confirmArchive', $habit->id, 3)->call('archiveHabit')->assertHasNoErrors()
        ->assertDontSeeText('Practice')->set('status', 'archived')->assertSeeText(['Practice', '7 days per week']);
    $this->assertModelMissing($pending);
    expect($habit->fresh()->archived_at->equalTo(HabitCalendar::now()))->toBeTrue();
    expect($habit->scheduleWindows()->effectiveAt(HabitCalendar::now())->exists())->toBeFalse();
    Livewire::test('pages::habits')->call('editHabit', $habit->id)->assertForbidden();

    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Asia/Phnom_Penh'));
    $page->call('changeStatus', $habit->id, 4, 'active')->assertHasNoErrors()->set('status', 'current')
        ->assertSeeText(['Practice', 'Adjusted target this week is 4 days.']);
    expect($habit->fresh()->only(['status', 'archived_at', 'revision']))->toBe(['status' => 'active', 'archived_at' => null, 'revision' => 5]);
    expect($habit->scheduleWindows()->count())->toBe(4);
    expect($completion->fresh()->local_date->toDateString())->toBe('2026-12-08');
});

test('stale editors and archive confirmations cannot change a newer habit revision', function () {
    $owner = User::factory()->onboarded()->create();
    $habit = Habit::factory()->for($owner)->withSchedule()->create(['name' => 'Original']);
    $winning = Livewire::actingAs($owner)->test('pages::habits')->call('editHabit', $habit->id);
    $staleEditor = Livewire::test('pages::habits')->call('editHabit', $habit->id);
    $staleArchive = Livewire::test('pages::habits')->call('confirmArchive', $habit->id, 0);

    $winning->set('draft.name', 'New name')->call('saveHabit')->assertHasNoErrors();
    $staleEditor->set('draft.name', 'Stale name')->call('saveHabit')->assertHasErrors('habit')->assertSet('draft.name', 'Stale name');
    $staleArchive->call('archiveHabit')->assertHasErrors('statusAction');
    expect($habit->fresh()->only(['name', 'status', 'revision']))->toBe(['name' => 'New name', 'status' => 'active', 'revision' => 1]);
    expect($habit->scheduleWindows()->count())->toBe(1);
});

test('a queued schedule starts while paused and resumes without reopening the elapsed window', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 21:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $habit = Habit::factory()->for($owner)->withSchedule()->create();
    $page = Livewire::actingAs($owner)->test('pages::habits')->call('editHabit', $habit->id)
        ->set('draft.mode', 'weekdays')->set('draft.weekdays.1', true)->call('saveHabit')->assertHasNoErrors();
    $page->call('changeStatus', $habit->id, 1, 'paused')->assertHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2026-12-14 06:00', 'Asia/Phnom_Penh'));
    $paused = $habit->scheduleWindows()->effectiveAt(HabitCalendar::now())->sole();
    expect($paused->settings())->toBe(['mode' => 'weekdays', 'weekdays' => [1], 'weekly_target' => null])
        ->and($paused->paused)->toBeTrue();

    $page->call('changeStatus', $habit->id, 2, 'active')->assertHasNoErrors();
    $resumed = $habit->scheduleWindows()->effectiveAt(HabitCalendar::now())->sole();
    expect($resumed->settings())->toBe($paused->settings())
        ->and($resumed->paused)->toBeFalse()
        ->and($paused->fresh()->ends_at->equalTo($resumed->starts_at))->toBeTrue();
});

test('habit filters page owner records and combine literal search with status', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    Habit::factory()->for($owner)->withSchedule()->count(12)->create(['name' => 'B habit']);
    Habit::factory()->for($owner)->withSchedule()->create(['name' => 'Z habit', 'category' => '50% learning', 'status' => 'paused']);
    Habit::factory()->for($owner)->withSchedule()->create(['name' => 'Archived habit', 'category' => '50% learning', 'status' => 'archived']);
    Habit::factory()->for($other)->withSchedule()->create(['name' => 'Foreign habit', 'category' => '50% learning']);

    Livewire::actingAs($owner)->test('pages::habits')->assertSeeText('Habits found: 13')->assertDontSeeText('Z habit')
        ->call('setPage', 2)->assertSeeText('Z habit')->assertDontSeeText('B habit')
        ->set('search', '%')->assertSet('paginators.page', 1)->assertSeeText('Habits found: 1')
        ->assertDontSeeText(['Foreign habit', 'Archived habit', 'B habit'])
        ->set('status', 'archived')->assertSeeText('Archived habit')->assertDontSeeText('Z habit')
        ->set('status', 'invalid')->assertHasErrors('status')->assertSeeText('Archived habit')
        ->call('clearFilters')->assertHasNoErrors()->assertSeeText('Habits found: 13');
});

test('habit access follows workspace eligibility and rejects foreign records and stale account state', function () {
    $url = route('habits.manage');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertRedirect(route('onboarding.index'));
    $this->actingAs(User::factory()->onboarded()->unverified()->create())->get($url)->assertRedirect(route('verification.notice'));
    app()->detectEnvironment(fn (): string => 'local');
    $this->get($url)->assertOk();
    app()->detectEnvironment(fn (): string => 'testing');

    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $foreign = Habit::factory()->for($other)->withSchedule()->create(['name' => 'Private foreign habit']);
    $this->actingAs($owner)->get($url)->assertOk()->assertDontSeeText('Private foreign habit');
    Livewire::actingAs($owner)->test('pages::habits')->call('editHabit', $foreign->id)->assertNotFound();
    Livewire::test('pages::habits')->call('changeStatus', $foreign->id, 0, 'paused')->assertNotFound();
    Livewire::test('pages::habits')->call('confirmArchive', $foreign->id, 0)->assertNotFound();
    $page = Livewire::test('pages::habits')->call('newHabit')->set('draft.name', 'Owner draft');
    expect(fn () => $page->set('editorBaseline.id', $foreign->id))->toThrow(CannotUpdateLockedPropertyException::class);
    Livewire::actingAs($other);
    $page->call('saveHabit')->assertForbidden();
    expect($foreign->fresh()->status)->toBe('active');
    $this->assertDatabaseCount('habits', 1);
});

test('habits visibility auto-saves independently of journal and keeps direct access and records', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $habit = Habit::factory()->for($owner)->withSchedule()->create(['name' => 'My habit']);
    $url = route('habits.index');
    $journal = route('journal.index');
    $this->actingAs($owner)->get(route('habits.manage'))->assertOk()->assertSeeText(['ទម្លាប់', 'ទម្លាប់ថ្មី', 'ស្វែងរកទម្លាប់', 'My habit']);
    $this->get(route('modules.edit'))->assertSeeHtml('data-module-toggle="habits"');

    $page = Livewire::actingAs($owner)->test('pages::settings.modules')->assertSet('visibility.habits', true);
    $sidebar = Livewire::test('workspace-sidebar-domains')->assertSeeHtml([$url, $journal]);
    $page->call('saveVisibility', FeatureRegistry::HABITS, false)->assertReturned(true)
        ->assertDispatchedTo('workspace-sidebar-domains', 'module-visibility-saved')->assertSet('visibility.daily_journal', true);
    $sidebar->dispatch('module-visibility-saved')->assertDontSeeHtml($url)->assertSeeHtml($journal);
    $this->get($url)->assertOk()->assertSeeText('My habit');
    $page->call('saveVisibility', FeatureRegistry::DAILY_JOURNAL, false)->assertReturned(true)
        ->call('saveVisibility', FeatureRegistry::HABITS, true)->assertReturned(true);
    $sidebar->dispatch('module-visibility-saved')->assertSeeHtml($url)->assertDontSeeHtml($journal);
    expect($habit->fresh()->status)->toBe('active');
});

test('account export includes owned archived habit records and deletion cascades through both child tables', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Phnom_Penh'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $habit = Habit::factory()->for($owner)->withSchedule(['mode' => 'weekdays', 'weekdays' => [1, 3],
        'ends_at' => HabitCalendar::now()])->create(['name' => 'Own archive', 'status' => 'archived', 'archived_at' => HabitCalendar::now(), 'revision' => 2]);
    $foreign = Habit::factory()->for($other)->withSchedule()->create(['name' => 'Foreign private habit']);
    $completion = HabitCompletion::factory()->for($habit)->create(['local_date' => '2026-12-12', 'completed_at' => null, 'revision' => 2]);
    $foreignCompletion = HabitCompletion::factory()->for($foreign)->create();
    $schedule = $habit->scheduleWindows()->sole();
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::HABITS, false);

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $export = $this->post(route('account-data.export'))->assertDownload()->streamedContent();
    $section = json_decode($export, true, flags: JSON_THROW_ON_ERROR)['sections']['habits'];
    expect($section['habits'])->toHaveCount(1);
    expect($section['habits'][0])->toMatchArray(['id' => $habit->id, 'status' => 'archived', 'archived_at' => '2026-12-14T03:00:00Z'])
        ->not->toHaveKeys(['user_id', 'revision', 'creation_token']);
    expect($section['schedule_windows'][0])->toMatchArray(['id' => $schedule->id, 'weekdays' => [1, 3], 'starts_at' => '2026-12-14T03:00:00Z']);
    expect($section['completions'][0])->toMatchArray(['id' => $completion->id, 'local_date' => '2026-12-12', 'completed_at' => null])
        ->not->toHaveKey('revision');
    expect($export)->not->toContain('Foreign private habit');

    $this->post(route('account-data.delete'), ['password' => 'password', 'acknowledge' => '1'])->assertStatus(303);
    $this->assertModelMissing($habit);
    $this->assertModelMissing($schedule);
    $this->assertModelMissing($completion);
    $this->assertModelExists($foreign);
    $this->assertModelExists($foreignCompletion);
});
