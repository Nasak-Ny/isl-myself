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

test('supplement history filters and paginates owned slots with saved labels and quantities', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00', 'Asia/Phnom_Penh'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $product = Supplement::factory()->for($owner)->create(['name' => 'Current product', 'unit' => 'scoop']);
    $old = SupplementScheduleWindow::factory()->for($product)->create([
        'starts_on' => '2026-11-25', 'ends_on' => '2026-12-15', 'supplement_name' => 'Saved product name', 'label' => 'Morning',
        'amount' => '0.500',
    ]);
    SupplementScheduleWindow::factory()->for($product)->create([
        'starts_on' => '2026-12-15', 'slot_key' => $old->slot_key, 'label' => 'Evening', 'amount' => '1.500',
    ]);
    SupplementIntake::factory()->planned($old)->create(['local_date' => '2026-12-14', 'amount' => '0.750']);
    SupplementIntake::factory()->for($product)->create(['local_date' => '2026-12-14', 'amount' => '0.125']);
    $foreign = Supplement::factory()->for($other)->create(['name' => 'Private foreign product']);
    SupplementScheduleWindow::factory()->for($foreign)->create(['starts_on' => '2026-11-25']);

    $this->actingAs($owner)->get(route('fitness.supplements'))->assertSee(route('fitness.supplements.history'))
        ->assertSee(route('fitness.supplements.analytics'));
    $this->get(route('fitness.supplements.history'))->assertOk()
        ->assertSeeText(['Evening', 'Saved product name', 'Morning', 'Planned 0.5 scoop', 'Recorded 0.75 scoop', 'Recorded 0.125 scoop'])
        ->assertDontSeeText('Private foreign product');

    $page = Livewire::test('pages::fitness.supplement-history')->assertSeeText('Intakes found: 23')->call('setPage', 2);
    expect($page->get('entries')->currentPage())->toBe(2);
    $page->set('filterInput.status', 'unplanned')->set('filterInput.supplement', (string) $product->id)
        ->set('filterInput.start', '2026-12-14')->set('filterInput.end', '2026-12-14')
        ->assertSeeText(['Intakes found: 1', 'Recorded 0.125 scoop'])->assertDontSeeText('Recorded 0.75 scoop');
    expect($page->get('entries')->currentPage())->toBe(1);
    $page->set('filterInput.end', '2026-12-13')->assertHasErrors('filterInput.end')
        ->assertSet('filters.end', '2026-12-14');
    $page->set('filterInput.supplement', (string) $foreign->id)->assertHasErrors('filterInput.supplement');
});

test('past corrections respect the last thirty supplement-local dates and reject stale revisions', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16T07:59:59Z'));
    $owner = User::factory()->onboarded()->create();
    $product = Supplement::factory()->for($owner)->create(['timezone' => 'America/Los_Angeles']);
    $window = SupplementScheduleWindow::factory()->for($product)->create(['starts_on' => '2026-11-01', 'amount' => '0.500']);
    $action = app(RecordSupplementIntake::class);
    $this->actingAs($owner);

    $page = Livewire::test('pages::fitness.supplement-history')->call('openCorrection', $product->id, '2026-11-15', $window->id, null, 0)
        ->assertHasErrors('intake')
        ->call('openCorrection', $product->id, '2026-11-16', $window->id, null, 0)
        ->assertHasNoErrors()->assertSet('draft.amount', '0.5');
    $page->set('draft.amount', '0.750')->call('saveCorrection')->assertHasNoErrors();
    $intake = $product->intakes()->sole();
    expect($intake->local_date->toDateString())->toBe('2026-11-16');
    expect($intake->scheduleWindow->amount)->toBe('0.500');
    $this->assertDatabaseCount('supplement_intakes', 1);

    $page->call('openCorrection', $product->id, '2026-11-16', $window->id, $intake->id, 1);
    $stale = Livewire::test('pages::fitness.supplement-history')->call('openCorrection', $product->id, '2026-11-16', $window->id, $intake->id, 1);
    $token = $intake->recorded_at;
    $page->set('draft.amount', '1.25')->call('saveCorrection')->assertHasNoErrors();
    expect($intake->fresh()->recorded_at->toIso8601String())->toBe($token->toIso8601String());
    $stale->call('undoCorrection')->assertHasErrors('intake');
    $page->call('openCorrection', $product->id, '2026-11-16', $window->id, $intake->id, 2);
    $this->travel(1)->second();
    $page->call('undoCorrection')->assertHasErrors('intake');
    expect($intake->fresh()->amount)->toBe('1.250');
    expect(fn () => $action->correctPlanned($owner, $product->id, $window->id, '2026-12-17', 0, '1'))->toThrow(ValidationException::class);

    $today = $action->correctPlanned($owner, $product->id, $window->id, '2026-12-16', 0, '1');
    $action->undoCorrection($owner, $product->id, $today->id, '2026-12-16', 1);
    expect($today->fresh()->only(['revision', 'recorded_at', 'amount']))->toBe(['revision' => 2, 'recorded_at' => null, 'amount' => null]);
});

test('archive-day history keeps recorded slots and rejects writes after archival or an account switch', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00', 'Asia/Phnom_Penh'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $product = Supplement::factory()->for($owner)->create();
    $completed = SupplementScheduleWindow::factory()->for($product)->create(['label' => 'Archive-day recorded']);
    SupplementScheduleWindow::factory()->for($product)->create(['label' => 'Archive-day unchecked']);
    $intake = SupplementIntake::factory()->planned($completed)->create();
    $date = '2026-12-16';
    $page = Livewire::actingAs($owner)->test('pages::fitness.supplement-history')->call('openCorrection', $product->id, $date, $completed->id, $intake->id, 1);
    $switched = Livewire::test('pages::fitness.supplement-history');
    app(ManageSupplement::class)->changeStatus($owner, $product->id, 0, 'archive');
    $page->call('saveCorrection')->assertForbidden();
    Livewire::test('pages::fitness.supplement-history')->assertSeeText(['Archive-day recorded', 'Archived'])
        ->assertDontSeeText(['Archive-day unchecked', 'Correct intake']);
    $this->actingAs($other);
    $switched->call('resetFilters')->assertForbidden();
    Livewire::test('pages::fitness.supplement-history')->call('openCorrection', $product->id, $date, $completed->id, $intake->id, 1)->assertNotFound();
    expect($intake->fresh()->revision)->toBe(1);
});

test('correcting or undoing a past unplanned intake preserves its identity and historical unit', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $product = Supplement::factory()->for($owner)->create(['unit' => 'mg']);
    $intake = SupplementIntake::factory()->for($product)->create(['local_date' => '2026-12-01', 'supplement_name' => 'Original name']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.supplement-history')
        ->call('openCorrection', $product->id, '2026-12-01', null, $intake->id, 1)->assertSeeText('Original name')
        ->set('draft.amount', '0.001')->call('saveCorrection')->assertHasNoErrors();
    expect($intake->fresh()->only(['supplement_name', 'unit', 'amount', 'schedule_window_id', 'revision']))
        ->toBe(['supplement_name' => 'Original name', 'unit' => 'mg', 'amount' => '0.001', 'schedule_window_id' => null, 'revision' => 2]);
    $page->call('openCorrection', $product->id, '2026-12-01', null, $intake->id, 2)
        ->call('undoCorrection')->assertHasNoErrors()->assertSeeText('No supplement intakes match these filters.');
    expect($intake->fresh()->revision)->toBe(3);
});

test('supplement reports render Khmer labels without translating saved product or slot names', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $product = Supplement::factory()->for($owner)->create(['name' => 'Sample supplement']);
    SupplementScheduleWindow::factory()->for($product)->create(['label' => 'Sample slot']);

    $this->actingAs($owner)->get(route('fitness.supplements.history'))->assertOk()
        ->assertSeeText(['ប្រវត្តិអាហារបំប៉ន', 'Sample supplement', 'Sample slot']);
    $this->get(route('fitness.supplements.analytics'))->assertOk()
        ->assertSeeText(['វិភាគអាហារបំប៉ន', 'អត្រាកត់ត្រាប្រចាំសប្តាហ៍', 'តាមអាហារបំប៉ន']);
});
