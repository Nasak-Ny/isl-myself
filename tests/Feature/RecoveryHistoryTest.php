<?php

use App\Models\RecoveryEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('recovery history filters inclusive civil dates and keeps the last valid results', function () {
    $owner = User::factory()->onboarded()->create();
    $entries = RecoveryEntry::factory()->for($owner);
    $entries->create(['recovery_date' => '2026-12-09', 'notes' => 'Earlier check-in']);
    $entries->create(['recovery_date' => '2026-12-10', 'notes' => 'Start check-in', 'sleep_duration_seconds' => 0]);
    $entries->create(['recovery_date' => '2026-12-12', 'notes' => 'End check-in', 'sleep_duration_seconds' => null, 'energy' => 3]);
    $entries->create(['recovery_date' => '2026-12-13', 'notes' => 'Later check-in']);

    Livewire::actingAs($owner)->test('pages::fitness.recovery-history')
        ->set('filterInput.from', '2026-12-10')
        ->assertSeeText('Later check-in')->assertDontSeeText('Earlier check-in')
        ->set('filterInput.to', '2026-12-12')
        ->assertSeeText(['Check-ins found: 2', 'Start check-in', 'End check-in', '0 h 0 min', 'Not recorded', '3 · Moderate'])
        ->assertDontSeeText('Later check-in')
        ->set('filterInput.from', '2026-12-13')->assertHasErrors('filterInput.to')
        ->assertSeeText(['Check-ins found: 2', 'Showing results for the last valid filters.'])
        ->set('filterInput.from', '0999-12-31')->assertHasErrors('filterInput.from')
        ->call('resetFilters')->assertHasNoErrors()
        ->assertSeeText(['Check-ins found: 4', 'Earlier check-in', 'Later check-in'])
        ->set('filterInput.to', '2026-12-08')->assertSeeText('No recovery check-ins match this view.');
});

test('recovery history paginates latest days first and links to the existing protected editor', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $entries = RecoveryEntry::factory()->for($owner);
    $first = $entries->create(['recovery_date' => '2026-12-01', 'notes' => '<em>First saved note</em>']);
    foreach (range(2, 13) as $day) {
        $entries->create(['recovery_date' => sprintf('2026-12-%02d', $day), 'notes' => "Day $day check-in"]);
    }
    $url = route('fitness.recovery', ['date' => '2026-12-01']);

    $this->actingAs($owner)->get(route('fitness.recovery'))
        ->assertSee(route('fitness.recovery.history'))->assertSee(route('fitness.recovery.analytics'));

    Livewire::actingAs($owner)->test('pages::fitness.recovery-history')
        ->assertSeeTextInOrder(['Day 13 check-in', 'Day 12 check-in', 'Day 2 check-in'])->assertDontSeeText('First saved note')
        ->call('setPage', 2)
        ->assertSee($url)->assertSeeHtml('&lt;em&gt;First saved note&lt;/em&gt;')
        ->assertDontSeeHtml('<em>First saved note</em>')->assertDontSeeText('Day 13 check-in')
        ->set('filterInput.from', '2026-12-12')->assertSet('paginators.page', 1)
        ->assertSeeText(['Check-ins found: 2', 'Day 12 check-in', 'Day 13 check-in']);

    $this->get($url)->assertOk()->assertSeeText(['Edit recovery check-in', 'Delete check-in'])->assertSee('workoutDraftGuard');
    Livewire::withQueryParams(['date' => '2026-12-01'])->test('pages::fitness.recovery')
        ->call('editEntry')->set('draft.notes', 'Corrected note')->call('saveEntry')
        ->assertHasNoErrors()->assertSeeText('Corrected note')
        ->call('confirmRemoval')->assertSeeText('Delete the check-in for 01/12/2026?')
        ->call('removeEntry')->assertHasNoErrors();

    $this->assertModelMissing($first);
    $this->get(route('fitness.recovery.history'))->assertSeeText('Check-ins found: 12')->assertDontSeeText('Corrected note');
});

test('recovery reports follow fitness access independently of visibility and reject stale accounts', function (string $name, string $component) {
    $url = route($name);
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $other = User::factory()->onboarded()->create();
    RecoveryEntry::factory()->for($other)->create(['notes' => 'Private foreign recovery note', 'sleep_duration_seconds' => 86400]);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertRedirect(route('onboarding.index'));

    $this->actingAs(User::factory()->onboarded()->unverified()->create())->get($url)->assertRedirect(route('verification.notice'));
    app()->detectEnvironment(fn (): string => 'local');
    $this->get($url)->assertOk();
    app()->detectEnvironment(fn (): string => 'testing');

    $this->actingAs($owner)->get($url)->assertOk()
        ->assertSeeText(['ប្រវត្តិការស្តារកម្លាំង', 'វិភាគការស្តារកម្លាំង'])
        ->assertDontSeeText(['Private foreign recovery note', '24 ម៉ោង 0 នាទី']);
    $page = Livewire::actingAs($owner)->test($component);
    Livewire::actingAs($other);
    $page->call('$refresh')->assertForbidden();
})->with([
    'history' => ['fitness.recovery.history', 'pages::fitness.recovery-history'],
    'analytics' => ['fitness.recovery.analytics', 'pages::fitness.recovery-analytics'],
]);
