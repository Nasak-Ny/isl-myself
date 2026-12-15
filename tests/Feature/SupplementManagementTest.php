<?php

use App\Actions\ManageSupplement;
use App\Models\Supplement;
use App\Models\SupplementIntake;
use App\Models\SupplementScheduleWindow;
use App\Models\User;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Livewire\Livewire;

function supplementDraft(array $changes = []): array
{
    return array_replace([
        'name' => 'Private supplement', 'unit' => 'scoop', 'default_amount' => '0.125',
        'slots' => [
            'morning' => ['slot_key' => null, 'label' => 'Morning', 'amount' => '0.125', 'mode' => 'daily'],
            'evening' => ['slot_key' => null, 'label' => 'Evening', 'amount' => '1.250', 'mode' => 'weekdays', 'weekdays' => [5 => true, 2 => true, 3 => false]],
        ],
    ], $changes);
}

test('the supplement editor creates multiple daily and selected-weekday slots in the saved account timezone', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16T01:00:00Z'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $this->actingAs($owner)->get(route('fitness.supplements.manage'))->assertOk()->assertSeeText('Add a supplement to manage its intake schedule.');
    $page = Livewire::test('pages::fitness.supplements')->call('newSupplement')->assertDispatched('modal-show', name: 'edit-supplement')
        ->assertDontSeeText('America/Los_Angeles')
        ->set('draft.name', 'Private product')->set('draft.unit', 'mcg')->set('draft.default_amount', '0.125')
        ->call('addSlot');
    $keys = array_keys($page->get('draft')['slots']);
    $page->set("draft.slots.{$keys[0]}.label", 'Morning')->call('addSlot');
    $keys = array_keys($page->get('draft')['slots']);
    $page->set("draft.slots.{$keys[1]}.label", 'Evening')->set("draft.slots.{$keys[1]}.amount", '1.250')
        ->set("draft.slots.{$keys[1]}.mode", 'weekdays')->set("draft.slots.{$keys[1]}.weekdays.5", true)
        ->set("draft.slots.{$keys[1]}.weekdays.2", true)->call('addSlot');
    $keys = array_keys($page->get('draft')['slots']);
    $page->call('removeSlot', $keys[2])->call('saveSupplement')->assertHasNoErrors()
        ->assertSeeText(['Private product', 'Morning', 'Evening', 'Tuesday, Friday', '0.125 mcg', '1.25 mcg'])
        ->assertDontSeeText(['America/Los_Angeles', '1.250', 'Pending schedule changes']);

    $product = $owner->supplements()->sole();
    expect($product->only(['name', 'default_amount', 'unit', 'unit_locked', 'timezone']))->toBe([
        'name' => 'Private product', 'default_amount' => '0.125', 'unit' => 'mcg', 'unit_locked' => true, 'timezone' => 'America/Los_Angeles',
    ]);
    $windows = $product->scheduleWindows()->effectiveOn('2026-12-15')->orderBy('id')->get();
    expect($windows)->toHaveCount(2);
    expect($windows[0]->weekdays)->toBeNull();
    expect($windows[1]->weekdays)->toBe([2, 5]);
    expect($windows[1]->amount)->toBe('1.250');
    expect($windows[1]->slot_key)->not->toBe($windows[0]->slot_key);
    $this->assertDatabaseEmpty('supplement_intakes');
    $page->call('editSupplement', $product->id)->assertSet("draft.slots.{$windows[1]->slot_key}.amount", '1.25')
        ->assertDontSeeText('America/Los_Angeles');
});

test('malformed amounts, units and schedules leave the database unchanged', function (array $changes, string $error) {
    $owner = User::factory()->onboarded()->create();
    Livewire::actingAs($owner)->test('pages::fitness.supplements')->call('newSupplement')
        ->set('draft', supplementDraft($changes))->call('saveSupplement')->assertHasErrors($error);
    $this->assertDatabaseEmpty('supplements');
    $this->assertDatabaseEmpty('supplement_schedule_windows');
})->with([
    'zero' => [['default_amount' => '0'], 'draft.default_amount'],
    'over precision' => [['default_amount' => '0.1234'], 'draft.default_amount'],
    'overflow' => [['default_amount' => '10000000'], 'draft.default_amount'],
    'unknown unit' => [['unit' => 'oz'], 'draft.unit'],
    'invalid weekday' => [['slots' => ['evening' => ['slot_key' => null, 'label' => 'Evening', 'amount' => '1', 'mode' => 'weekdays', 'weekdays' => [8 => true]]]], 'draft.slots.evening.weekdays'],
    'no weekdays' => [['slots' => ['evening' => ['slot_key' => null, 'label' => 'Evening', 'amount' => '1', 'mode' => 'weekdays', 'weekdays' => [1 => false]]]], 'draft.slots.evening.weekdays'],
    'invalid slot amount' => [['slots' => ['morning' => ['slot_key' => null, 'label' => 'Morning', 'amount' => '-1', 'mode' => 'daily']]], 'draft.slots.morning.amount'],
]);

test('a saved unit is editable until its first schedule or intake and retried creation uses one product', function () {
    $owner = User::factory()->onboarded()->create();
    $action = app(ManageSupplement::class);
    $token = (string) Str::uuid();
    $draft = supplementDraft(['slots' => [], 'unit' => 'g', 'default_amount' => '3.000']);
    $product = $action->save($owner, $draft, null, null, $token);
    expect($action->save($owner, $draft, null, null, $token)->id)->toBe($product->id);
    $page = Livewire::actingAs($owner)->test('pages::fitness.supplements')->assertSeeText('3 g')->assertDontSeeText('3.000')
        ->call('editSupplement', $product->id)->assertSet('draft.default_amount', '3')
        ->set('draft.unit', 'mg')->call('saveSupplement')->assertHasNoErrors();
    $intake = SupplementIntake::factory()->for($product->fresh())->create();
    $page->call('editSupplement', $product->id)->assertSet('editorBaseline.unitLocked', true)
        ->set('draft.unit', 'tablet')->call('saveSupplement')->assertHasErrors('draft.unit');
    expect($product->fresh()->unit)->toBe('mg');
    expect($intake->fresh()->unit)->toBe('mg');
    $this->assertDatabaseCount('supplements', 1);
});

test('edits replace an unpublished revision at the supplement-local midnight and preserve past amounts and names', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16T01:00:00Z'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $action = app(ManageSupplement::class);
    $product = $action->save($owner, supplementDraft(), null, null, (string) Str::uuid());
    $original = $product->scheduleWindows()->oldest('id')->firstOrFail();
    $intake = SupplementIntake::factory()->planned($original)->create(['local_date' => '2026-12-15', 'amount' => '0.250']);
    $owner->preferences()->updateOrCreate([], ['timezone' => 'Asia/Phnom_Penh']);
    $page = Livewire::actingAs($owner->fresh())->test('pages::fitness.supplements')->call('editSupplement', $product->id);
    $key = $original->slot_key;
    $page->set('draft.name', 'Renamed product')->set("draft.slots.$key.amount", '0.500')->call('saveSupplement')->assertHasNoErrors();
    $page->call('editSupplement', $product->id)->set("draft.slots.$key.amount", '0.750')->call('saveSupplement')
        ->assertHasNoErrors()->assertSeeHtmlInOrder([
            'Current intake slots', '0.125 scoop', 'Pending schedule changes', 'Schedule changes on 16/12/2026.', '0.75 scoop',
        ]);

    expect($product->fresh()->timezone)->toBe('America/Los_Angeles');
    expect($original->fresh()->ends_on->toDateString())->toBe('2026-12-16');
    expect($original->fresh()->amount)->toBe('0.125');
    expect($intake->fresh()->supplement_name)->toBe('Private supplement');
    expect($intake->fresh()->amount)->toBe('0.250');
    $this->assertDatabaseCount('supplement_schedule_windows', 4);
    $this->travelTo(CarbonImmutable::parse('2026-12-16T08:00:00Z'));
    $active = $product->scheduleWindows()->effectiveOn($product->localDate()->toDateString())->where('slot_key', $key)->sole();
    expect($active->snapshot())->toMatchArray(['amount' => '0.750', 'supplement_name' => 'Renamed product']);
    $this->get(route('fitness.supplements.manage'))->assertOk()->assertSeeText('0.75 scoop')->assertDontSeeText('Pending schedule changes');
    $page->call('editSupplement', $product->id)->set('draft.unit', 'tablet')->call('saveSupplement')->assertHasErrors('draft.unit');
});

test('the pending section hides a reversed pause and shows when all current slots will be removed', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $product = app(ManageSupplement::class)->save($owner, supplementDraft(['default_amount' => '0.500']), null, null, (string) Str::uuid());
    $id = $product->id;
    $page = Livewire::actingAs($owner)->test('pages::fitness.supplements')->assertSeeText('0.5 scoop')
        ->assertDontSeeText('Pending schedule changes');
    $page->call('changeStatus', $id, 0, 'pause')->assertSeeText(['Pending schedule changes', 'Pauses on 16/12/2026.']);
    $page->call('changeStatus', $id, 1, 'resume')->assertDontSeeText('Pending schedule changes');
    $page->call('editSupplement', $id)->set('draft.slots', [])->call('saveSupplement')->assertHasNoErrors()
        ->assertSeeHtmlInOrder(['Current intake slots', 'Morning', 'Pending schedule changes', 'Schedule changes on 16/12/2026.', 'No intake slots after this change.']);
});

test('pausing and resuming are effective next local day and archive removes only unchecked archive-day opportunities', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $action = app(ManageSupplement::class);
    $product = $action->save($owner, supplementDraft(), null, null, (string) Str::uuid());
    $id = $product->id;
    $page = Livewire::actingAs($owner)->test('pages::fitness.supplements');
    $page->call('changeStatus', $id, 0, 'pause')->assertHasNoErrors()->assertSeeText('Pauses on 16/12/2026.');
    expect($product->scheduleWindows()->effectiveOn('2026-12-15')->where('paused', false)->count())->toBe(2);
    expect($product->scheduleWindows()->effectiveOn('2026-12-16')->where('paused', true)->count())->toBe(2);
    $this->travel(1)->day();
    $page->call('changeStatus', $id, 1, 'resume')->assertHasNoErrors()->assertSeeText('Resumes on 17/12/2026.');
    expect($product->scheduleWindows()->effectiveOn('2026-12-16')->where('paused', true)->count())->toBe(2);
    $this->travel(1)->day();
    $completedWindow = $product->scheduleWindows()->effectiveOn('2026-12-17')->where('label', 'Morning')->sole();
    $intake = SupplementIntake::factory()->planned($completedWindow)->create(['local_date' => '2026-12-17']);
    $page->call('confirmArchive', $id, 2)->assertDispatched('modal-show', name: 'archive-supplement')
        ->call('archiveSupplement')->assertHasNoErrors()->assertDontSeeText($product->name);
    expect($product->scheduleWindows()->effectiveOn('2026-12-17')->count())->toBe(0);
    expect($product->scheduleWindows()->effectiveOn('2026-12-16')->count())->toBe(2);
    expect($intake->fresh()->scheduleWindow->id)->toBe($completedWindow->id);
    expect($intake->fresh()->amount)->toBe('1.000');

    $page->set('status', 'archived')->assertSeeText($product->name);
    Livewire::test('pages::fitness.supplements')->call('editSupplement', $id)->assertForbidden();
    $page->call('changeStatus', $id, 3, 'restore')->assertHasNoErrors();
    expect($product->scheduleWindows()->effectiveOn('2026-12-17')->count())->toBe(0);
    $restored = $product->scheduleWindows()->effectiveOn('2026-12-18')->where('slot_key', $completedWindow->slot_key)->sole();
    expect($restored->id)->not->toBe($completedWindow->id);
    expect($restored->paused)->toBeFalse();
    $this->assertDatabaseCount('supplement_intakes', 1);
});

test('stale editors and foreign slot keys cannot modify the saved plan', function () {
    $owner = User::factory()->onboarded()->create();
    $action = app(ManageSupplement::class);
    $product = $action->save($owner, supplementDraft(), null, null, (string) Str::uuid());
    $id = $product->id;
    $winner = Livewire::actingAs($owner)->test('pages::fitness.supplements')->call('editSupplement', $id);
    $stale = Livewire::test('pages::fitness.supplements')->call('editSupplement', $id);
    $staleArchive = Livewire::test('pages::fitness.supplements')->call('confirmArchive', $id, 0);
    $winner->set('draft.name', 'Winning change')->call('saveSupplement')->assertHasNoErrors();
    $stale->set('draft.name', 'Losing change')->call('saveSupplement')->assertHasErrors('supplement');
    $staleArchive->call('archiveSupplement')->assertHasErrors('statusAction');
    $winner->call('editSupplement', $id);
    $key = array_key_first($winner->get('draft')['slots']);
    $winner->set("draft.slots.$key.slot_key", (string) Str::uuid())->call('saveSupplement')->assertHasErrors('draft.slots');
    expect($product->fresh()->name)->toBe('Winning change');
    expect($product->fresh()->revision)->toBe(1);
    expect($product->fresh()->archived_at)->toBeNull();
});

test('module visibility is opt-in and supplement management isolates private accounts', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $product = Supplement::factory()->for($owner)->create(['name' => 'Own product']);
    $private = Supplement::factory()->for($other)->create(['name' => 'Foreign supplement']);
    $url = route('fitness.supplements');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertRedirect(route('onboarding.index'));
    $this->actingAs($owner)->get(route('dashboard'))->assertDontSeeHtml('href="'.$url.'"');
    $this->get(route('fitness.supplements.manage'))->assertOk()->assertSeeText('Own product')->assertDontSeeText('Foreign supplement');
    Livewire::test('pages::settings.modules')->assertSet('visibility.supplements', false)
        ->call('saveVisibility', FeatureRegistry::SUPPLEMENTS, true)->assertReturned(true);
    $this->get(route('dashboard'))->assertSeeHtml('href="'.$url.'"');
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::HEALTH_FITNESS, false);
    $this->get(route('dashboard'))->assertDontSeeHtml('href="'.$url.'"');
    $this->get(route('fitness.supplements.manage'))->assertOk()->assertSeeText('Own product');
    Livewire::test('pages::fitness.supplements')->call('editSupplement', $private->id)->assertNotFound();
    Livewire::test('pages::fitness.supplements')->call('changeStatus', $private->id, 0, 'pause')->assertNotFound();
    $open = Livewire::test('pages::fitness.supplements')->call('editSupplement', $product->id);
    $this->actingAs($other);
    $open->call('saveSupplement')->assertForbidden();
    expect($product->fresh()->revision)->toBe(0);
});

test('the supplement unit selector is localized in Khmer', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    Supplement::factory()->for($owner)->create(['unit' => 'scoop', 'default_amount' => '0.500']);
    $this->actingAs($owner)->get(route('fitness.supplements.manage'))->assertOk()->assertSeeText(['អាហារបំប៉នថ្មី', '0.5 ស្លាបព្រាវាស់', 'វគ្គទទួលទានបច្ចុប្បន្ន']);
    Livewire::test('pages::fitness.supplements')->call('newSupplement')->assertSeeText(['មីក្រូក្រាម (mcg)', 'មីលីលីត្រ (ml)']);
});

test('planned uniqueness, retry tokens and same-supplement references are enforced in storage', function () {
    $products = Supplement::factory()->count(2)->create();
    $window = SupplementScheduleWindow::factory()->for($products[0])->create();
    $first = SupplementIntake::factory()->planned($window)->create();
    expect(fn () => SupplementIntake::factory()->planned($window)->create(['local_date' => $first->local_date->toDateString()]))
        ->toThrow(QueryException::class);
    expect(fn () => SupplementIntake::factory()->planned($window)->create(['supplement_id' => $products[1]->id]))
        ->toThrow(QueryException::class);
    $unplanned = SupplementIntake::factory()->for($products[0])->create(['local_date' => $first->local_date->toDateString()]);
    SupplementIntake::factory()->for($products[0])->create(['local_date' => $first->local_date->toDateString()]);
    expect(fn () => SupplementIntake::factory()->for($products[0])->create(['creation_token' => $unplanned->creation_token]))
        ->toThrow(QueryException::class);
    $this->assertDatabaseCount('supplement_intakes', 3);
});

test('account export and deletion include archived supplements, their schedules and intake snapshots', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Phnom_Penh'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $action = app(ManageSupplement::class);
    $product = $action->save($owner, supplementDraft(), null, null, (string) Str::uuid());
    $window = $product->scheduleWindows()->firstOrFail();
    $intake = SupplementIntake::factory()->planned($window)->create(['amount' => '0.875']);
    $action->changeStatus($owner, $product->id, 0, 'archive');
    $otherProduct = Supplement::factory()->for($other)->create(['name' => 'Private foreign snapshot']);
    $otherWindow = SupplementScheduleWindow::factory()->for($otherProduct)->create();
    $otherIntake = SupplementIntake::factory()->planned($otherWindow)->create();

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $export = $this->post(route('account-data.export'))->assertDownload()->streamedContent();
    $section = json_decode($export, true, flags: JSON_THROW_ON_ERROR)['sections']['supplements'];
    expect($section['supplements'])->toHaveCount(1);
    expect($section['supplements'][0])->toMatchArray(['default_amount' => '0.125', 'unit' => 'scoop', 'archived_at' => '2026-12-15T03:00:00Z'])
        ->not->toHaveKeys(['creation_token', 'revision']);
    expect($section['schedule_windows'][0])->toMatchArray(['id' => $window->id, 'starts_on' => '2026-12-15', 'ends_on' => '2026-12-15']);
    expect($section['intakes'][0])->toMatchArray(['schedule_window_id' => $window->id, 'amount' => '0.875', 'local_date' => '2026-12-15'])
        ->not->toHaveKeys(['creation_token', 'revision']);
    expect($export)->not->toContain('Private foreign snapshot');

    $this->post(route('account-data.delete'), ['password' => 'password', 'acknowledge' => '1'])->assertStatus(303);
    $this->assertModelMissing($product);
    $this->assertModelMissing($window);
    $this->assertModelMissing($intake);
    $this->assertModelExists($otherProduct);
    $this->assertModelExists($otherWindow);
    $this->assertModelExists($otherIntake);
});
