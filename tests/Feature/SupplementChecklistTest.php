<?php

use App\Actions\ManageSupplement;
use App\Actions\RecordSupplementIntake;
use App\Models\Supplement;
use App\Models\SupplementIntake;
use App\Models\SupplementScheduleWindow;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('the primary supplement checklist logs an adjusted planned amount against the saved schedule', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15T01:00:00Z'));
    $owner = User::factory()->onboarded()->create();
    $supplement = Supplement::factory()->for($owner)->create(['name' => 'Renamed product', 'unit' => 'scoop', 'timezone' => 'America/Los_Angeles']);
    $morning = SupplementScheduleWindow::factory()->for($supplement)->create([
        'supplement_name' => 'Saved product name', 'label' => 'Morning', 'amount' => '0.500', 'weekdays' => [1],
    ]);
    $evening = SupplementScheduleWindow::factory()->for($supplement)->create(['label' => 'Evening']);
    SupplementScheduleWindow::factory()->for($supplement)->create(['label' => 'Tuesday slot', 'weekdays' => [2]]);

    $this->actingAs($owner)->get(route('fitness.supplements'))->assertOk()
        ->assertSee(route('fitness.supplements.manage'))
        ->assertSeeText(['Planned intakes', 'Unplanned intakes', 'Morning', 'Evening', '0 of 2 recorded', 'Planned 0.5 scoop', '14/12/2026'])
        ->assertDontSeeText(['Tuesday slot', 'America/Los_Angeles']);
    $this->get(route('fitness.supplements.manage'))->assertOk()->assertSeeText('Manage supplements');
    $page = Livewire::test('pages::fitness.supplement-checklist')->call('openPlanned', $supplement->id, $morning->id, '2026-12-14', 0)
        ->assertDispatched('modal-show', name: 'log-supplement-intake')->assertSet('draft.amount', '0.5');
    $page->set('draft.amount', '0.1234')->call('saveIntake')->assertHasErrors('draft.amount');
    $this->assertDatabaseEmpty('supplement_intakes');
    $page->set('draft.amount', '0.625')->call('saveIntake')->assertHasNoErrors()
        ->assertSet('editorBaseline', null)->assertSeeText(['1 of 2 recorded', 'Recorded 0.625 scoop']);
    $saved = $supplement->intakes()->sole();
    expect($saved->only(['schedule_window_id', 'slot_key', 'supplement_name', 'unit', 'amount', 'revision']))->toBe([
        'schedule_window_id' => $morning->id, 'slot_key' => $morning->slot_key, 'supplement_name' => 'Saved product name',
        'unit' => 'scoop', 'amount' => '0.625', 'revision' => 1,
    ]);
    expect($saved->local_date->toDateString())->toBe('2026-12-14');
    expect($saved->scheduleWindow->amount)->toBe('0.500');

    $page->call('openPlanned', $supplement->id, $evening->id, '2026-12-14', 0)->call('saveIntake')->assertHasNoErrors()
        ->assertSeeText('2 of 2 recorded');
    $this->assertDatabaseCount('supplement_intakes', 2);
});

test('planned undo keeps a single dated row and stale saves and undo requests cannot overwrite it', function () {
    $owner = User::factory()->onboarded()->create();
    $supplement = Supplement::factory()->for($owner)->create();
    $window = SupplementScheduleWindow::factory()->for($supplement)->create();
    $date = $supplement->localDate()->toDateString();
    $winner = Livewire::actingAs($owner)->test('pages::fitness.supplement-checklist')->call('openPlanned', $supplement->id, $window->id, $date, 0);
    $stale = Livewire::test('pages::fitness.supplement-checklist')->call('openPlanned', $supplement->id, $window->id, $date, 0);
    $winner->call('saveIntake')->assertHasNoErrors()->assertSeeText('1 of 1 recorded');
    $stale->call('saveIntake')->assertHasErrors('intake');
    $intake = $supplement->intakes()->sole();

    $winner->call('undoIntake', $supplement->id, $intake->id, $date, 1)->assertHasNoErrors()->assertSeeText('0 of 1 recorded');
    expect($intake->fresh()->only(['recorded_at', 'amount', 'revision', 'schedule_window_id']))->toBe([
        'recorded_at' => null, 'amount' => null, 'revision' => 2, 'schedule_window_id' => $window->id,
    ]);
    $stale->call('saveIntake')->assertHasErrors('intake');
    $winner->call('openPlanned', $supplement->id, $window->id, $date, 2)->set('draft.amount', '0.25')
        ->call('saveIntake')->assertHasNoErrors()->assertSeeText('Recorded 0.25 capsule');
    $winner->call('undoIntake', $supplement->id, $intake->id, $date, 1)->assertHasErrors('intake');
    expect($supplement->intakes()->sole()->id)->toBe($intake->id);
    expect($intake->fresh()->revision)->toBe(3);
});

test('paused products keep unplanned logging and repeated submissions preserve their original result', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 08:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $supplement = Supplement::factory()->for($owner)->create(['schedule_paused' => true, 'default_amount' => '3.000', 'unit' => 'g']);
    SupplementScheduleWindow::factory()->for($supplement)->create(['paused' => true, 'label' => 'Paused slot']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.supplement-checklist')
        ->assertSeeText('No planned intakes today.')->assertDontSeeText('Paused slot')->call('openUnplanned')
        ->call('saveIntake')->assertHasErrors('draft.supplement_id')
        ->set('draft.supplement_id', (string) $supplement->id)->assertSet('draft.amount', '3');
    $source = $page->get('editorBaseline')['source'];
    $page->set('draft.amount', '2.500')->call('saveIntake')->assertHasNoErrors()
        ->assertSeeText(['No planned intakes today.', 'Recorded 2.5 g']);
    $first = $supplement->intakes()->sole();
    $action = app(RecordSupplementIntake::class);
    $retry = fn () => $action->logUnplanned($owner, $supplement->id, $source['date'], $source['revision'], $source['token'], '2.5');
    expect($retry()->id)->toBe($first->id);
    expect($retry()->revision)->toBe(1);
    expect($supplement->fresh()->unit_locked)->toBeTrue();

    $page->call('openUnplanned')->set('draft.supplement_id', (string) $supplement->id)->set('draft.amount', '2.5')
        ->call('saveIntake')->assertHasNoErrors();
    $this->assertDatabaseCount('supplement_intakes', 2);
    expect($supplement->intakes()->whereNotNull('slot_key')->count())->toBe(0);
    $page->call('undoIntake', $supplement->id, $first->id, $source['date'], 1)->assertHasNoErrors();
    expect($first->fresh()->recorded_at)->toBeNull();
    expect($retry)->toThrow(ValidationException::class);
    expect($supplement->intakes()->whereNotNull('recorded_at')->count())->toBe(1);
});

test('midnight and weekday eligibility follow the supplement date and reject forms opened on the previous day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15T07:59:59Z'));
    $owner = User::factory()->onboarded()->create();
    $supplement = Supplement::factory()->for($owner)->create(['timezone' => 'America/Los_Angeles']);
    $monday = SupplementScheduleWindow::factory()->for($supplement)->create([
        'starts_on' => '2026-12-14', 'ends_on' => '2026-12-15', 'weekdays' => [1], 'label' => 'Monday plan',
    ]);
    $tuesday = SupplementScheduleWindow::factory()->for($supplement)->create([
        'slot_key' => $monday->slot_key, 'starts_on' => '2026-12-15', 'weekdays' => [2], 'label' => 'Tuesday plan',
    ]);
    $wrongWeekday = SupplementScheduleWindow::factory()->for($supplement)->create(['starts_on' => '2026-12-14', 'weekdays' => [3]]);
    $page = Livewire::actingAs($owner)->test('pages::fitness.supplement-checklist')->assertSeeText('Monday plan')
        ->assertDontSeeText('Tuesday plan')->call('openPlanned', $supplement->id, $monday->id, '2026-12-14', 0);
    $unplanned = Livewire::test('pages::fitness.supplement-checklist')->call('openUnplanned')->set('draft.supplement_id', (string) $supplement->id);
    $action = app(RecordSupplementIntake::class);
    expect(fn () => $action->logPlanned($owner, $supplement->id, $wrongWeekday->id, '2026-12-14', 0, '1'))->toThrow(ValidationException::class);
    expect(fn () => $action->logPlanned($owner, $supplement->id, $tuesday->id, '2026-12-14', 0, '1'))->toThrow(ValidationException::class);

    $this->travel(1)->second();
    $page->call('saveIntake')->assertHasErrors('intake')->assertSeeText('Tuesday plan');
    $unplanned->call('saveIntake')->assertHasErrors('intake');
    $this->assertDatabaseEmpty('supplement_intakes');
    $page->call('closeEditor')->call('openPlanned', $supplement->id, $tuesday->id, '2026-12-15', 0)
        ->call('saveIntake')->assertHasNoErrors()->assertSeeText('1 of 1 recorded');
    expect($supplement->intakes()->sole()->schedule_window_id)->toBe($tuesday->id);
});

test('archive-day completions stay visible and unchecked or archived rows cannot be written', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 09:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $supplement = Supplement::factory()->for($owner)->create(['name' => 'Archived product']);
    $complete = SupplementScheduleWindow::factory()->for($supplement)->create(['label' => 'Completed slot']);
    SupplementScheduleWindow::factory()->for($supplement)->create(['label' => 'Unchecked slot']);
    $logged = SupplementIntake::factory()->planned($complete)->create();
    SupplementIntake::factory()->for($supplement)->create(['amount' => '2.000']);
    app(ManageSupplement::class)->changeStatus($owner, $supplement->id, 0, 'archive');

    $this->actingAs($owner)->get(route('fitness.supplements'))->assertOk()
        ->assertSeeText(['Archived product', 'Completed slot', '1 of 1 recorded', 'Recorded 2 capsule'])
        ->assertDontSeeText(['Unchecked slot', 'Log unplanned intake', 'Undo']);
    Livewire::test('pages::fitness.supplement-checklist')->call('undoIntake', $supplement->id, $logged->id, '2026-12-15', 1)->assertForbidden();
    Livewire::test('pages::fitness.supplement-checklist')->call('openPlanned', $supplement->id, $complete->id, '2026-12-15', 1)->assertForbidden();
    expect($logged->fresh()->recorded_at)->not->toBeNull();
});

test('stale product details and forged or switched-account requests leave records untouched', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $own = Supplement::factory()->for($owner)->create(['name' => 'Own product']);
    $foreign = Supplement::factory()->for($other)->create(['name' => 'Foreign product']);
    $ownWindow = SupplementScheduleWindow::factory()->for($own)->create();
    $foreignWindow = SupplementScheduleWindow::factory()->for($foreign)->create();
    $date = $own->localDate()->toDateString();
    $this->get(route('fitness.supplements'))->assertRedirect(route('login'));
    $this->actingAs($owner)->get(route('fitness.supplements'))->assertOk()->assertDontSeeText('Foreign product');
    Livewire::test('pages::fitness.supplement-checklist')->call('openPlanned', $foreign->id, $foreignWindow->id, $date, 0)->assertNotFound();
    Livewire::test('pages::fitness.supplement-checklist')->call('openUnplanned')->set('draft.supplement_id', (string) $foreign->id)->assertNotFound();

    $page = Livewire::test('pages::fitness.supplement-checklist')->call('openUnplanned')->set('draft.supplement_id', (string) $own->id);
    $own->forceFill(['name' => 'Changed name', 'revision' => 1])->save();
    $page->call('saveIntake')->assertHasErrors('intake');
    $page->call('closeEditor')->call('openPlanned', $own->id, $ownWindow->id, $date, 0);
    $this->actingAs($other);
    $page->call('saveIntake')->assertForbidden();
    $this->assertDatabaseEmpty('supplement_intakes');
});

test('the checklist and intake amount render in Khmer with compact units', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $supplement = Supplement::factory()->for($owner)->create(['unit' => 'scoop']);
    $window = SupplementScheduleWindow::factory()->for($supplement)->create(['amount' => '0.500']);

    $this->actingAs($owner)->get(route('fitness.supplements'))->assertOk()
        ->assertSeeText(['ការទទួលទានដែលបានគ្រោង', '0.5 ស្លាបព្រាវាស់']);
    Livewire::test('pages::fitness.supplement-checklist')
        ->call('openPlanned', $supplement->id, $window->id, $supplement->localDate()->toDateString(), 0)
        ->assertSeeText('បរិមាណដែលបានទទួលទាន (ស្លាបព្រាវាស់)');
});
