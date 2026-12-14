<?php

use App\Actions\ManageRecoveryEntry;
use App\Models\RecoveryEntry;
use App\Models\User;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('an owner can log one recovery check-in, clear ratings separately and confirm deletion', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.recovery')
        ->assertSet('recoveryDate', '2026-12-14')
        ->assertSeeText(['Sleep duration', 'Sleep quality', 'Energy', 'Muscle soreness', 'Very poor', 'Very high']);

    $notes = "Two naps\n\n<em>Plain note</em>";
    $page->set('draft', [
        'hours' => '7', 'minutes' => '05', 'sleep_quality' => '4', 'energy' => '3', 'muscle_soreness' => '2', 'notes' => $notes,
    ])->call('saveEntry')->assertHasNoErrors()->assertSet('editorBaseline', null)
        ->assertSeeText(['7 h 5 min', '4 · Good', '3 · Moderate', '2 · Mild'])
        ->assertSeeHtml('&lt;em&gt;Plain note&lt;/em&gt;')->assertDontSeeHtml('<em>Plain note</em>');
    $entry = $owner->recoveryEntries()->sole();
    expect($entry->only(['sleep_duration_seconds', 'sleep_quality', 'energy', 'muscle_soreness', 'notes', 'revision']))
        ->toBe(['sleep_duration_seconds' => 25500, 'sleep_quality' => 4, 'energy' => 3, 'muscle_soreness' => 2, 'notes' => $notes, 'revision' => 0]);

    $this->travel(2)->minutes();
    $page->call('editEntry')->assertSet('draft.minutes', 5)->set('draft.energy', '')
        ->call('saveEntry')->assertHasNoErrors()->assertSeeText(['Not recorded', '4 · Good', '2 · Mild']);
    $saved = $entry->fresh();
    expect($saved->energy)->toBeNull()->and($saved->sleep_quality)->toBe(4)->and($saved->muscle_soreness)->toBe(2)
        ->and($saved->sleep_duration_seconds)->toBe(25500)->and($saved->revision)->toBe(1)
        ->and($saved->created_at->toDateTimeString())->toBe($entry->created_at->toDateTimeString())
        ->and($saved->recovery_date->toDateString())->toBe('2026-12-14');

    $page->call('confirmRemoval')->assertSeeText('Delete the check-in for 14/12/2026?')
        ->assertDispatched('modal-show', name: 'remove-recovery-entry')
        ->call('cancelRemoval')->assertSet('pendingRemoval', null);
    $this->assertModelExists($entry);
    $page->call('confirmRemoval')->call('removeEntry')->assertHasNoErrors()->assertSeeText('No recovery check-in for this date.');
    $this->assertModelMissing($entry);
});

test('explicit zero sleep and notes-only check-ins keep different saved values', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    Livewire::actingAs($owner)->test('pages::fitness.recovery')
        ->set('draft.hours', '0')->call('saveEntry')->assertHasNoErrors()->assertSeeText('0 h 0 min')
        ->call('editEntry')->assertSet('draft.hours', 0)->assertSet('draft.minutes', null);
    Livewire::withQueryParams(['date' => '2026-12-13'])->test('pages::fitness.recovery')
        ->set('draft.notes', 'Quiet day')->call('saveEntry')->assertHasNoErrors()
        ->assertSeeText(['Not recorded', 'Quiet day'])->assertDontSeeText('0 h 0 min');

    $entries = $owner->recoveryEntries()->orderBy('recovery_date')->get();
    expect($entries->pluck('sleep_duration_seconds')->all())->toBe([null, 0])
        ->and($entries->pluck('notes')->all())->toBe(['Quiet day', null]);
});

test('recovery rejects invalid inputs and empty check-ins without altering saved data', function (array $draft, string $field) {
    $owner = User::factory()->onboarded()->create();
    $entry = RecoveryEntry::factory()->for($owner)->create()->refresh();

    Livewire::actingAs($owner)->test('pages::fitness.recovery')->call('editEntry')
        ->set('draft', $draft)->call('saveEntry')->assertHasErrors($field);
    expect($entry->fresh()->getRawOriginal())->toBe($entry->getRawOriginal());
})->with([
    'whitespace only' => [['notes' => " \u{00A0}\n\t"], 'entry'],
    'sleep over 24 hours' => [['hours' => '24', 'minutes' => '1'], 'draft.minutes'],
    'negative hours' => [['hours' => '-1'], 'draft.hours'],
    'fractional minutes' => [['minutes' => '1.5'], 'draft.minutes'],
    'minutes outside a clock hour' => [['minutes' => '60'], 'draft.minutes'],
    'quality above scale' => [['sleep_quality' => '6'], 'draft.sleep_quality'],
    'energy below scale' => [['energy' => '0'], 'draft.energy'],
    'noninteger rating' => [['muscle_soreness' => '2.5'], 'draft.muscle_soreness'],
    'boolean rating' => [['energy' => true], 'draft.energy'],
    'oversized notes' => [['notes' => str_repeat('a', RecoveryEntry::NOTES_LIMIT + 1)], 'draft.notes'],
    'injected date' => [['notes' => 'Valid note', 'recovery_date' => '2026-12-01'], 'draft'],
]);

test('date navigation enforces local today and the lower bound and keeps previously saved dates fixed', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $preferences = $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);

    $this->actingAs($owner)->get(route('fitness.recovery'))->assertOk()
        ->assertSeeHtml('datetime="2026-12-13"')->assertSee(route('fitness.recovery', ['date' => '2026-12-12']));
    $this->get(route('fitness.recovery', ['date' => '2026-12-12']))->assertSee(route('fitness.recovery', ['date' => '2026-12-13']));

    foreach (['2026-02-30', '0999-12-31', '2026-12-14', ['2026-12-13']] as $date) {
        Livewire::withQueryParams(['date' => $date])->test('pages::fitness.recovery')
            ->assertSet('recoveryDate', '2026-12-13')->assertHasErrors('recoveryDate');
    }
    expect(fn () => app(ManageRecoveryEntry::class)->save($owner, '2026-12-14', ['hours' => 1], null, null))
        ->toThrow(ValidationException::class, 'Choose today or an earlier date.');

    Livewire::withQueryParams(['date' => RecoveryEntry::EARLIEST_DATE])->test('pages::fitness.recovery')
        ->set('draft.hours', 24)->call('saveEntry')->assertHasNoErrors()->assertSeeText('24 h 0 min');
    expect($owner->recoveryEntries()->where('recovery_date', RecoveryEntry::EARLIEST_DATE)->sole()->sleep_duration_seconds)->toBe(86400);

    $preferences->update(['timezone' => 'Asia/Phnom_Penh']);
    Livewire::actingAs($owner->fresh())->withQueryParams([])->test('pages::fitness.recovery')->assertSet('recoveryDate', '2026-12-14')
        ->set('draft.energy', '3')->call('saveEntry')->assertHasNoErrors();
    $preferences->update(['timezone' => 'America/Los_Angeles']);
    Livewire::actingAs($owner->fresh())->withQueryParams(['date' => '2026-12-14'])->test('pages::fitness.recovery')
        ->assertSeeText('This saved entry is after your current local date.')
        ->call('editEntry')->set('draft.energy', '4')->call('saveEntry')->assertHasNoErrors();
    expect($owner->recoveryEntries()->where('recovery_date', '2026-12-14')->sole()->energy)->toBe(4);
});

test('competing creates and stale edits and removals cannot replace newer recovery data', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $first = Livewire::actingAs($owner)->test('pages::fitness.recovery')->set('draft.notes', 'First draft');
    $second = Livewire::test('pages::fitness.recovery')->set('draft.notes', 'Second draft');

    $first->call('saveEntry')->assertHasNoErrors();
    $second->call('saveEntry')->assertHasErrors('entry')->assertSet('draft.notes', 'Second draft');
    $entry = $owner->recoveryEntries()->sole();

    $this->travel(2)->minutes();
    $first->call('editEntry')->call('saveEntry')->assertHasNoErrors();
    expect($entry->fresh()->getRawOriginal())->toBe($entry->getRawOriginal());

    $edit = Livewire::test('pages::fitness.recovery')->call('editEntry')->set('draft.notes', 'Stale draft');
    $remove = Livewire::test('pages::fitness.recovery')->call('confirmRemoval');
    $first->call('editEntry')->set('draft.notes', 'New version')->call('saveEntry')->assertHasNoErrors();
    $edit->call('saveEntry')->assertHasErrors('entry')->assertSet('draft.notes', 'Stale draft');
    $remove->call('removeEntry')->assertHasErrors('removal');

    expect($entry->fresh()->notes)->toBe('New version');
    expect(fn () => RecoveryEntry::factory()->for($owner)->create(['recovery_date' => '2026-12-14']))
        ->toThrow(UniqueConstraintViolationException::class);

    $replacementDraft = Livewire::test('pages::fitness.recovery')->call('editEntry');
    $entry->delete();
    $replacement = RecoveryEntry::factory()->for($owner)->create(['notes' => 'Replacement']);
    $replacementDraft->set('draft.notes', 'Cannot replace new row')->call('saveEntry')->assertHasErrors('entry');
    expect($replacement->fresh()->notes)->toBe('Replacement');
});

test('recovery requires eligibility while keeping visibility independent of access and ownership', function () {
    $url = route('fitness.recovery');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertRedirect(route('onboarding.index'));
    $this->actingAs(User::factory()->onboarded()->unverified()->create())->get($url)->assertRedirect(route('verification.notice'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $foreign = RecoveryEntry::factory()->for($other)->create(['notes' => 'Another account check-in']);
    $this->actingAs($owner)->get(route('dashboard'))->assertDontSeeHtml('href="'.$url.'"');
    $this->get($url)->assertOk()->assertDontSeeText('Another account check-in');
    expect(Gate::forUser($owner)->inspect('update', $foreign)->status())->toBe(404);

    Livewire::test('pages::settings.modules')->assertSet('visibility.recovery', false)->call('saveVisibility', 'recovery', true)->assertReturned(true);
    $this->get(route('dashboard'))->assertSeeHtml('href="'.$url.'"');
    Livewire::test('pages::settings.modules')->call('saveVisibility', 'health_fitness', false)->assertReturned(true);
    expect(app(FeatureRegistry::class)->selectedFor($owner))->toHaveKey(FeatureRegistry::RECOVERY);
    $this->get(route('dashboard'))->assertDontSeeHtml('href="'.$url.'"');
    $this->get($url)->assertOk();

    $page = Livewire::test('pages::fitness.recovery')->set('draft.notes', 'Owner draft');
    expect(fn () => $page->set('ownerId', $other->id))->toThrow(CannotUpdateLockedPropertyException::class);
    expect(fn () => $page->set('recoveryDate', '2026-12-01'))->toThrow(CannotUpdateLockedPropertyException::class);
    expect(fn () => $page->set('editorBaseline.id', $foreign->id))->toThrow(CannotUpdateLockedPropertyException::class);
    Livewire::actingAs($other);
    $page->call('saveEntry')->assertForbidden();
    expect($foreign->fresh()->notes)->toBe('Another account check-in');
    $this->assertDatabaseCount('recovery_entries', 1);
});

test('account export includes hidden recovery values and account deletion cascades only owned check-ins', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Phnom_Penh'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $entry = RecoveryEntry::factory()->for($owner)->create([
        'recovery_date' => '2026-12-12', 'sleep_duration_seconds' => 0, 'sleep_quality' => null,
        'energy' => 1, 'muscle_soreness' => 2, 'notes' => 'Owned recovery note', 'revision' => 3,
    ]);
    $foreign = RecoveryEntry::factory()->for($other)->create(['recovery_date' => '2026-12-12', 'notes' => 'Foreign recovery note']);
    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $download = $this->post(route('account-data.export'))->assertDownload()->streamedContent();
    $entries = json_decode($download, true, flags: JSON_THROW_ON_ERROR)['sections']['recovery']['entries'];

    expect($entries)->toHaveCount(1);
    expect($entries[0])->toMatchArray([
        'id' => $entry->id, 'recovery_date' => '2026-12-12', 'sleep_duration_seconds' => 0, 'sleep_quality' => null,
        'energy' => 1, 'muscle_soreness' => 2, 'notes' => 'Owned recovery note', 'created_at' => '2026-12-14T03:00:00Z',
    ])->not->toHaveKeys(['user_id', 'revision']);
    expect($download)->not->toContain('Foreign recovery note');

    $this->post(route('account-data.delete'), ['password' => 'password', 'acknowledge' => '1'])->assertStatus(303);
    $this->assertModelMissing($entry);
    $this->assertModelExists($foreign);
});

test('recovery form and rating choices are localized in Khmer', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $this->actingAs($owner)->get(route('fitness.recovery'))->assertOk()
        ->assertSeeHtml('<html lang="km"')->assertSeeText(['ការស្តារកម្លាំង', 'គុណភាពដំណេក', 'ការឈឺសាច់ដុំ', 'មិនបានកត់ត្រា', 'ល្អណាស់']);
});
