<?php

namespace App\Actions;

use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManageJournalEntry
{
    public function validateDate(mixed $date): string
    {
        return Validator::make(['journalDate' => $date], ['journalDate' => JournalEntry::dateRules()],
            attributes: ['journalDate' => __('Journal date')])->validate()['journalDate'];
    }

    public function save(User $user, string $date, mixed $content, ?int $entryId, ?int $reviewedRevision): void
    {
        $gate = Gate::forUser($user);
        $gate->authorize($entryId === null ? 'create' : 'viewAny', JournalEntry::class);
        $date = $this->validateDate($date);
        $content = is_string($content) ? str_replace(["\r\n", "\r"], "\n", $content) : $content;
        $text = Validator::make(['journalDraft' => ['content' => $content]], [
            'journalDraft.content' => ['bail', 'required', 'string', 'max:'.JournalEntry::CONTENT_LIMIT, 'regex:/(*UCP)\S/u'],
        ], [
            'journalDraft.content.regex' => __('Write something before saving.'),
            'journalDraft.content.required' => __('Write something before saving.'),
        ], ['journalDraft.content' => __('Journal entry')])->validate()['journalDraft']['content'];

        try {
            DB::transaction(function () use ($user, $date, $text, $entryId, $reviewedRevision, $gate): void {
                $owner = User::query()->lockForUpdate()->findOrFail($user->id);
                $entry = $owner->journalEntries()->where('journal_date', $date)->lockForUpdate()->first();
                if ($entryId === null) {
                    if ($entry !== null) {
                        throw $this->stale();
                    }
                    if ($date > $owner->preferences->localDate()->toDateString()) {
                        throw ValidationException::withMessages(['journal' => __('Choose today or an earlier date.')]);
                    }

                    $owner->journalEntries()->forceCreate(['journal_date' => $date, 'content' => $text]);

                    return;
                }
                if ($entry === null || $entry->id !== $entryId || $entry->revision !== $reviewedRevision) {
                    throw $this->stale();
                }

                $gate->authorize('update', $entry);
                if ($entry->content !== $text) {
                    $entry->forceFill(['content' => $text, 'revision' => $entry->revision + 1])->save();
                }
            }, attempts: 3);
        } catch (QueryException) {
            throw ValidationException::withMessages(['journal' => __('The journal entry could not be saved. Try again.')]);
        }
    }

    public function remove(User $user, int $entryId, int $reviewedRevision): void
    {
        Gate::forUser($user)->authorize('viewAny', JournalEntry::class);

        DB::transaction(function () use ($user, $entryId, $reviewedRevision): void {
            $entry = $user->journalEntries()->lockForUpdate()->find($entryId);
            if ($entry === null || $entry->revision !== $reviewedRevision) {
                throw $this->stale('removal');
            }

            Gate::forUser($user)->authorize('delete', $entry);
            $entry->delete();
        }, attempts: 3);
    }

    private function stale(string $field = 'journal'): ValidationException
    {
        return ValidationException::withMessages([$field => __('This journal entry changed elsewhere. Reopen it to review the latest version.')]);
    }
}
