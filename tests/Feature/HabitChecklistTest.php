<?php

use App\Actions\ManageHabit;
use App\Models\Habit;
use App\Models\HabitCompletion;
use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\HabitCalendar;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('the checklist includes only owned habits eligible today and separates weekly targets', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11 09:00', 'Asia/Phnom_Penh'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $mine = Habit::factory()->for($owner);
    $daily = $mine->withSchedule()->create(['name' => 'Read']);
    $due = $mine->withSchedule(['mode' => 'weekdays', 'weekdays' => [5]])->create(['name' => 'Stretch']);
    $weekly = $mine->withSchedule(['mode' => 'weekly_target', 'weekly_target' => 7])->create(['name' => 'Practice Khmer']);
    $mine->withSchedule(['mode' => 'weekdays', 'weekdays' => [1]])->create(['name' => 'Monday only']);
    $mine->withSchedule(['paused' => true])->create(['status' => 'paused', 'name' => 'Paused habit']);
    $mine->withSchedule(['ends_at' => HabitCalendar::now()])->create(['status' => 'archived', 'name' => 'Archived habit']);
    $mine->withSchedule(['starts_at' => HabitCalendar::now()->addSecond()])->create(['name' => 'Future habit']);
    Habit::factory()->for($other)->withSchedule()->create(['name' => 'Other account']);
    HabitCompletion::factory()->for($daily)->create(['local_date' => '2026-12-11']);
    $url = route('habits.index');

    $response = $this->actingAs($owner)->get($url)->assertOk()->assertSee(route('habits.manage'))
        ->assertSeeTextInOrder(['Daily & weekday habits', '1 of 2 completed', 'Read', 'Stretch', 'Weekly targets', 'Practice Khmer', '0 of 3 days completed'])
        ->assertDontSeeText(['Monday only', 'Paused habit', 'Archived habit', 'Future habit', 'Other account']);
    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    $input = $document->querySelector('input[data-habit-id="'.$daily->id.'"]');
    expect($input->getAttribute('x-on:change'))->toBe('change($el)')
        ->and($input->getAttribute('x-effect'))->toBe('syncCheckbox($el)')
        ->and($input->hasAttribute('checked'))->toBeTrue();

    $checklist = Livewire::actingAs($owner)->test('pages::habit-checklist');
    expect(array_keys($checklist->get('controls')))->toBe([$daily->id, $due->id, $weekly->id]);
    $this->get(route('habits.manage'))->assertOk()->assertSeeText(['Manage habits', 'New habit'])->assertSee($url);
});

test('checking and undoing use one dated row and keep the revision after an undo', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 09:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $habit = Habit::factory()->for($owner)->withSchedule()->create(['name' => 'Read']);
    $window = $habit->scheduleWindows()->sole()->id;
    $id = $habit->id;
    $date = '2026-12-15';
    $page = Livewire::actingAs($owner)->test('pages::habit-checklist');
    $stale = Livewire::test('pages::habit-checklist');

    $page->call('saveCompletion', $id, $date, $window, 0, false)->assertReturned(['revision' => 0]);
    $this->assertDatabaseEmpty('habit_completions');
    $page->call('saveCompletion', $id, $date, $window, 0, true)
        ->assertReturned(['revision' => 1])->assertSet("controls.$id.checked", true)->assertSeeText('1 of 1 completed');
    $saved = $habit->completions()->sole();
    expect($saved->completed_at->toDateTimeString())->toBe('2026-12-15 09:00:00');

    $conflict = ['error' => 'This check-in changed elsewhere. Review the saved state and try again.'];
    $stale->call('saveCompletion', $id, $date, $window, 0, true)->assertReturned($conflict)->assertSet("controls.$id.checked", true);
    $this->travel(1)->minute();
    $page->call('saveCompletion', $id, $date, $window, 1, true)->assertReturned(['revision' => 1]);
    expect($saved->fresh()->completed_at->equalTo($saved->completed_at))->toBeTrue();

    $page->call('saveCompletion', $id, $date, $window, 1, false)
        ->assertReturned(['revision' => 2])->assertSet("controls.$id.checked", false);
    $stale->call('saveCompletion', $id, $date, $window, 0, true)->assertReturned($conflict)->assertSet("controls.$id.revision", 2);
    expect($saved->fresh()->completed_at)->toBeNull()
        ->and($saved->fresh()->revision)->toBe(2);

    $page->call('saveCompletion', $id, $date, $window, 2, true)
        ->assertReturned(['revision' => 3])->assertSet("controls.$id.checked", true);
    expect($habit->completions()->sole()->id)->toBe($saved->id);
    expect($habit->fresh()->revision)->toBe(0);
});

test('weekly targets count distinct days in the local week and allow completion beyond the target', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $habit = Habit::factory()->for($owner)->withSchedule(['mode' => 'weekly_target', 'weekly_target' => 1])->create();
    $window = $habit->scheduleWindows()->sole()->id;
    HabitCompletion::factory()->for($habit)->create(['local_date' => '2026-12-06']);
    Livewire::actingAs($owner)->test('pages::habit-checklist')->assertSeeText('0 of 1 days completed')
        ->call('saveCompletion', $habit->id, '2026-12-11', $window, 0, true)
        ->assertReturned(['revision' => 1])->assertSeeText('1 of 1 days completed');
    $this->travel(1)->day();
    Livewire::test('pages::habit-checklist')->assertSeeText('1 of 1 days completed')
        ->call('saveCompletion', $habit->id, '2026-12-12', $window, 0, true)
        ->assertReturned(['revision' => 1])->assertSeeText('2 of 1 days completed')
        ->call('saveCompletion', $habit->id, '2026-12-12', $window, 1, false)
        ->assertReturned(['revision' => 2])->assertSeeText('1 of 1 days completed');
    $this->travel(2)->days();
    Livewire::test('pages::habit-checklist')->assertSeeText('0 of 1 days completed');
    $this->assertDatabaseCount('habit_completions', 3);
});

test('checklists use the fixed habit timezone and reject a queued submission after midnight', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14T07:59:59Z'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'Asia/Phnom_Penh']);
    $habit = Habit::factory()->for($owner)->withSchedule()->create(['timezone' => 'America/Los_Angeles']);
    $id = $habit->id;
    $window = $habit->scheduleWindows()->sole()->id;
    $page = Livewire::actingAs($owner)->test('pages::habit-checklist')
        ->assertSeeText(['14/12/2026', '13/12/2026', 'America/Los_Angeles'])->assertSet("controls.$id.date", '2026-12-13');
    $page->call('saveCompletion', $id, '2026-12-13', $window, 0, true)->assertReturned(['revision' => 1]);

    $this->travel(1)->second();
    $page->call('saveCompletion', $id, '2026-12-13', $window, 1, false)
        ->assertReturned(['error' => 'The habit date or schedule changed. Review the refreshed checklist.'])
        ->assertSet("controls.$id.date", '2026-12-14')->assertSet("controls.$id.checked", false);
    $page->call('saveCompletion', $id, '2026-12-14', $window, 0, true)->assertReturned(['revision' => 1]);
    expect($habit->completions()->whereNotNull('completed_at')->orderBy('local_date')->get()
        ->map(fn (HabitCompletion $entry): string => $entry->local_date->toDateString())->all())->toBe(['2026-12-13', '2026-12-14']);
});

test('a submitted check-in must match an eligible current schedule and use an explicit boolean state', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $habit = Habit::factory()->for($owner)->withSchedule()->create();
    $old = $habit->scheduleWindows()->sole();
    $mine = Habit::factory()->for($owner);
    $skipped = $mine->withSchedule(['mode' => 'weekdays', 'weekdays' => [1]])->create();
    $paused = $mine->withSchedule(['paused' => true])->create(['status' => 'paused']);
    $archived = $mine->withSchedule(['ends_at' => HabitCalendar::now()])->create(['status' => 'archived']);
    $date = '2026-12-15';
    $error = ['error' => 'The habit date or schedule changed. Review the refreshed checklist.'];
    $page = Livewire::actingAs($owner)->test('pages::habit-checklist');
    $action = app(ManageHabit::class);
    $action->changeStatus($owner, $habit->id, 0, 'paused');
    $action->changeStatus($owner, $habit->id, 1, 'active');
    $current = $habit->scheduleWindows()->effectiveAt(HabitCalendar::now())->sole();
    $page->call('saveCompletion', $habit->id, $date, $old->id, 0, true)->assertReturned($error)
        ->assertSet("controls.$habit->id.scheduleId", $current->id);
    foreach ([$skipped, $paused, $archived] as $invalid) {
        $page->call('saveCompletion', $invalid->id, $date, $invalid->scheduleWindows()->sole()->id, 0, true)->assertReturned($error);
    }

    $page->call('saveCompletion', $habit->id, $date, $current->id, 0, 'false')->assertStatus(422);
    $this->assertDatabaseEmpty('habit_completions');
});

test('checklist reads and writes require owner authorization even when visibility is disabled', function () {
    $url = route('habits.index');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertRedirect(route('onboarding.index'));
    $this->actingAs(User::factory()->onboarded()->unverified()->create())->get($url)->assertRedirect(route('verification.notice'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $habit = Habit::factory()->for($owner)->withSchedule()->create(['name' => 'Owned task']);
    $foreign = Habit::factory()->for($other)->withSchedule()->create(['name' => 'Foreign task']);
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::HABITS, false);
    $this->actingAs($owner)->get($url)->assertOk()->assertSeeText('Owned task')->assertDontSeeText('Foreign task');

    $page = Livewire::actingAs($owner)->test('pages::habit-checklist');
    $date = $page->get('controls')[$habit->id]['date'];
    Livewire::test('pages::habit-checklist')->call('saveCompletion', $foreign->id, $date, $foreign->scheduleWindows()->sole()->id, 0, true)->assertNotFound();
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'recordCompletion' ? false : null);
    $window = $habit->scheduleWindows()->sole()->id;
    Livewire::test('pages::habit-checklist')->call('saveCompletion', $habit->id, $date, $window, 0, true)->assertForbidden();
    expect(fn () => $page->set('controls', []))->toThrow(CannotUpdateLockedPropertyException::class);
    Livewire::actingAs($other);
    $page->call('saveCompletion', $habit->id, $date, $window, 0, true)->assertForbidden();
    $this->assertDatabaseEmpty('habit_completions');
});

test('empty checklist and its management link render in Khmer', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $this->actingAs($owner)->get(route('habits.index'))->assertOk()->assertSeeHtml('<html lang="km"')
        ->assertSeeText(['គ្រប់គ្រងទម្លាប់', 'មិនមានទម្លាប់ដែលត្រូវអនុវត្តថ្ងៃនេះទេ។', 'មិនមានគោលដៅប្រចាំសប្តាហ៍ដែលកំពុងអនុវត្តទេ។']);
});
