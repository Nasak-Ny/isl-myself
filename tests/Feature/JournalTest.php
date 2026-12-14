<?php

use App\Actions\ManageJournalEntry;
use App\Models\JournalEntry;
use App\Models\User;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('an owner can save plain Khmer text, edit it and confirm deletion', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 12:30:00'));
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $original = "  កំណត់ហេតុថ្ងៃនេះ\n\n  <img src=x onerror=alert(1)> **plain**  ";
    $this->actingAs($owner)->get(route('journal.index'))->assertOk()->assertSeeText('កំណត់ហេតុប្រចាំថ្ងៃ');
    $page = Livewire::actingAs($owner)->test('pages::journal.index')
        ->assertSet('journalDate', '2026-12-07');
    $this->assertDatabaseEmpty('journal_entries');

    $page->set('journalDraft.content', $original)->call('saveEntry')->assertHasNoErrors()
        ->assertSeeHtml('&lt;img src=x onerror=alert(1)&gt;')->assertDontSeeHtml('<img src=x onerror=alert(1)>')
        ->assertDispatched('toast-show')->assertSet('editorBaseline', null);
    $entry = $owner->journalEntries()->sole();
    expect($entry->content)->toBe($original)
        ->and($entry->revision)->toBe(0)
        ->and($entry->journal_date->toDateString())->toBe('2026-12-07');

    $this->travel(2)->minutes();
    $page->call('editEntry')->assertSet('journalDraft.content', $original)
        ->set('journalDraft.content', "  Changed\nLine two  ")->call('saveEntry')->assertHasNoErrors();

    $saved = $entry->fresh();
    expect($saved->content)->toBe("  Changed\nLine two  ")
        ->and($saved->revision)->toBe(1)
        ->and($saved->created_at->toDateTimeString())->toBe($entry->created_at->toDateTimeString())
        ->and($saved->journal_date->toDateString())->toBe('2026-12-07');

    $page->call('confirmRemoval', $entry->id)->assertDispatched('modal-show', name: 'remove-journal-entry');
    $this->assertModelExists($entry);
    $page->call('cancelRemoval')->assertSet('pendingRemoval', null)
        ->call('confirmRemoval', $entry->id)->call('removeEntry')->assertHasNoErrors();
    $this->assertModelMissing($entry);
});

test('another tab cannot replace an entry created for its open date and unchanged saves preserve the audit values', function () {
    $this->freezeTime();
    $owner = User::factory()->onboarded()->create();
    $first = Livewire::actingAs($owner)->test('pages::journal.index')->set('journalDraft.content', 'First tab');
    $second = Livewire::test('pages::journal.index')->set('journalDraft.content', 'Second tab');

    $first->call('saveEntry')->assertHasNoErrors();
    $second->call('saveEntry')->assertHasErrors('journal')->assertSet('journalDraft.content', 'Second tab');
    $entry = $owner->journalEntries()->sole();
    expect($entry->content)->toBe('First tab');
    $this->travel(2)->minutes();
    $first->call('editEntry')->call('saveEntry')->assertHasNoErrors()
        ->call('editEntry')->call('saveEntry')->assertHasNoErrors();

    expect($entry->fresh()->getRawOriginal())->toBe($entry->getRawOriginal());
    expect(fn () => JournalEntry::factory()->for($owner)->create(['journal_date' => $entry->journal_date]))->toThrow(UniqueConstraintViolationException::class);
    $this->assertDatabaseCount('journal_entries', 1);
});

test('stale edits and removal confirmations cannot change a newer revision or a replacement row', function () {
    $this->freezeTime();
    $owner = User::factory()->onboarded()->create();
    $entry = JournalEntry::factory()->for($owner)->create(['content' => 'Original']);
    $writer = Livewire::actingAs($owner)->test('pages::journal.index')->call('editEntry');
    $stale = Livewire::test('pages::journal.index')->call('editEntry')->set('journalDraft.content', 'Stale draft');
    $history = Livewire::test('pages::journal.history')->call('confirmRemoval', $entry->id);

    $writer->set('journalDraft.content', 'Newer version')->call('saveEntry')->assertHasNoErrors();
    $stale->call('saveEntry')->assertHasErrors('journal')->assertSet('journalDraft.content', 'Stale draft');
    $history->call('removeEntry')->assertHasErrors('removal');
    expect($entry->fresh()->content)->toBe('Newer version');

    $writer->call('editEntry');
    $entry->delete();
    $replacement = JournalEntry::factory()->for($owner)->create(['journal_date' => $entry->journal_date, 'content' => 'Replacement']);
    $writer->set('journalDraft.content', 'No overwrite')->call('saveEntry')->assertHasErrors('journal');
    expect($replacement->fresh()->content)->toBe('Replacement');
});

test('journal routes and mounted actions enforce authentication verification and completed onboarding', function () {
    $incomplete = User::factory()->create();
    $unverified = User::factory()->onboarded()->unverified()->create();
    foreach (['journal.index', 'journal.history'] as $route) {
        auth()->forgetGuards();
        $this->get(route($route))->assertRedirect(route('login'));
        $this->actingAs($incomplete)->get(route($route))->assertRedirect(route('onboarding.index'));
        $this->actingAs($unverified)->get(route($route))->assertRedirect(route('verification.notice'));
    }
    Livewire::actingAs($incomplete)->test('pages::journal.index')->assertForbidden();
    Livewire::actingAs($unverified)->test('pages::journal.history')->assertForbidden();
    app()->detectEnvironment(fn (): string => 'local');
    $this->actingAs($unverified)->get(route('journal.index'))->assertOk();
    $this->get(route('journal.history'))->assertOk();
    expect($unverified->fresh()->email_verified_at)->toBeNull();
});

test('record lookups and mounted identities cannot cross account boundaries', function () {
    $this->freezeTime();
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $theirs = JournalEntry::factory()->for($other)->create(['content' => 'Private to the other account']);
    $selected = Livewire::actingAs($owner)->test('pages::journal.index');
    $history = Livewire::test('pages::journal.history')->assertDontSee('Private to the other account');

    expect(fn () => $selected->set('ownerId', $other->id))->toThrow(CannotUpdateLockedPropertyException::class);
    expect(fn () => $selected->set('journalDate', '2026-11-01'))->toThrow(CannotUpdateLockedPropertyException::class);
    expect(fn () => $selected->set('editorBaseline.id', $theirs->id))->toThrow(CannotUpdateLockedPropertyException::class);
    $history->call('confirmRemoval', $theirs->id)->assertNotFound();

    $selected = Livewire::test('pages::journal.index')->set('journalDraft.content', 'Unsubmitted');
    Livewire::actingAs($other);
    $selected->call('saveEntry')->assertForbidden();
    expect($theirs->fresh()->content)->toBe('Private to the other account');
    $this->assertDatabaseCount('journal_entries', 1);
});

test('the journal uses local today and preserves a date that becomes future after a timezone change', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $preferences = $owner->preferences()->updateOrCreate([], ['timezone' => 'Asia/Phnom_Penh']);

    Livewire::actingAs($owner)->test('pages::journal.index')->assertSet('journalDate', '2026-12-07')
        ->set('journalDraft.content', 'A saved local date')->call('saveEntry')->assertHasNoErrors();

    $preferences->update(['timezone' => 'America/Los_Angeles']);
    $owner->unsetRelation('preferences');
    Livewire::test('pages::journal.index')->assertSet('journalDate', '2026-12-06');
    $this->get(route('journal.index', ['date' => '2026-12-07']))->assertOk()->assertSeeText('A saved local date');
    $this->get(route('journal.history'))->assertOk()->assertSeeText('A saved local date');
    expect($owner->journalEntries()->sole()->journal_date->toDateString())->toBe('2026-12-07');
});

test('date selection rejects invalid and future empty dates and accepts the historical lower bound', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 12:30:00'));
    $owner = User::factory()->onboarded()->create();
    Livewire::actingAs($owner);

    foreach (['2026-02-30', '0999-12-31', '2026-12-08', ['2026-12-07']] as $date) {
        Livewire::withQueryParams(['date' => $date])->test('pages::journal.index')
            ->assertSet('journalDate', '2026-12-07')->assertHasErrors('journalDate');
    }
    expect(fn () => app(ManageJournalEntry::class)->save($owner, '2026-12-08', 'Future draft', null, null))
        ->toThrow(ValidationException::class, 'Choose today or an earlier date.');

    Livewire::withQueryParams(['date' => JournalEntry::EARLIEST_DATE])->test('pages::journal.index')
        ->assertSet('journalDate', JournalEntry::EARLIEST_DATE)->set('journalDraft.content', 'Old entry')->call('saveEntry')->assertHasNoErrors();
    expect($owner->journalEntries()->sole()->journal_date->toDateString())->toBe(JournalEntry::EARLIEST_DATE);
});

test('the server rejects blank and oversized journal drafts without clearing saved content', function (string $invalid) {
    $owner = User::factory()->onboarded()->create();
    $entry = JournalEntry::factory()->for($owner)->create(['content' => 'Existing entry']);

    Livewire::actingAs($owner)->test('pages::journal.index')->call('editEntry')
        ->set('journalDraft.content', $invalid)->call('saveEntry')->assertHasErrors('journalDraft.content');

    expect($entry->fresh()->content)->toBe('Existing entry')->and($entry->fresh()->revision)->toBe(0);
})->with(['empty' => [''], 'Unicode whitespace' => ["  \n\u{00A0}\t"], 'too many code points' => [str_repeat('ខ', 10001)]]);

test('history is paginated and searches literal wildcard characters with inclusive valid date filters', function () {
    $owner = User::factory()->onboarded()->create();
    $entries = JournalEntry::factory()->for($owner);
    foreach (range(1, 16) as $day) {
        $entries->create(['journal_date' => sprintf('2026-11-%02d', $day), 'content' => $day === 1 ? 'Earliest journal example' : 'Monthly entry '.$day]);
    }
    $entries->create(['journal_date' => '2026-11-17', 'content' => 'Khmer អាហារ 100%_! <b>plain</b>']);
    $entries->create(['journal_date' => '2026-11-18', 'content' => 'Pattern decoy 100xy!']);
    JournalEntry::factory()->create(['journal_date' => '2026-11-18', 'content' => 'Foreign result 100%_!']);

    $page = Livewire::actingAs($owner)->test('pages::journal.history')
        ->assertSee('Monthly entry 4')->assertDontSee('Earliest journal example')
        ->call('setPage', 2)->assertSee('Earliest journal example')->assertDontSee('Khmer អាហារ');
    $page->set('filterInput.search', '100%_!')->assertSet('paginators.page', 1)
        ->assertSeeHtml('Khmer អាហារ 100%_! &lt;b&gt;plain&lt;/b&gt;')->assertDontSee(['Pattern decoy', 'Foreign result']);
    $page->set('filterInput.from', '2026-11-17')->set('filterInput.to', '2026-11-17')->assertHasNoErrors()
        ->assertSee('Khmer អាហារ')->set('filterInput.to', '2026-11-16')->assertHasErrors('filterInput.to')
        ->assertSet('filters.to', '2026-11-17')->assertSee('Showing results for the last valid filters.');
    $page->call('resetFilters')->assertHasNoErrors()->assertSee('Pattern decoy');
});

test('Daily Journal is independent of fitness visibility and access and has no dashboard data queries', function () {
    $owner = User::factory()->onboarded()->create();
    $entry = JournalEntry::factory()->for($owner)->create(['content' => 'Private fixture entry']);
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::HEALTH_FITNESS, false);
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'access-fitness' ? false : null);
    $link = 'href="'.route('journal.index').'"';

    $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSeeHtml($link)
        ->assertDontSeeHtml('href="'.route('fitness.index').'"');
    Livewire::test('pages::settings.modules')->assertSet('visibility.daily_journal', true)
        ->call('saveVisibility', 'daily_journal', false)->assertReturned(true);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('dashboard'))->assertOk()->assertDontSeeHtml($link)->assertDontSee('Private fixture entry');
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($queries->contains(fn (string $sql): bool => str_contains($sql, 'journal_entries')))->toBeFalse();

    $this->get(route('journal.index'))->assertOk()->assertSeeText('Private fixture entry');
    $this->get(route('journal.history'))->assertOk()->assertSeeText('Private fixture entry');
    Livewire::test('pages::settings.modules')->assertSet('visibility.daily_journal', false)
        ->call('saveVisibility', 'daily_journal', true)->assertReturned(true);
    $this->get(route('dashboard'))->assertSeeHtml($link);

    $owner->delete();
    $this->assertModelMissing($entry);
});
