<?php

use App\Actions\ManageJournalEntry;
use App\Livewire\JournalPage;
use App\Models\JournalEntry;
use App\Support\DailyOverview;
use App\Support\FeatureRegistry;
use App\Support\WorkspaceNavigation;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

new #[Title('Daily Journal')] class extends JournalPage
{
    #[Locked]
    public string $journalDate;

    /** @var array<string, mixed> */
    public array $journalDraft = ['content' => ''];

    /** @var array{property: string, values: array{content: string}, id: ?int, revision: ?int}|null */
    #[Locked]
    public ?array $editorBaseline = null;

    public function mount(): void
    {
        parent::mount();
        $this->journalDate = $this->today;
        $requested = request()->query('date');
        if ($requested !== null) {
            try {
                $date = app(ManageJournalEntry::class)->validateDate($requested);
                if ($date <= $this->today || $this->owner()->journalEntries()->where('journal_date', $date)->exists()) {
                    $this->journalDate = $date;
                } else {
                    $this->addError('journalDate', __('Choose today or an earlier date.'));
                }
            } catch (ValidationException $exception) {
                $this->setErrorBag($exception->errors());
            }
        }

        if ($this->entry === null || request()->query('edit') === '1') {
            $this->openEditor();
        }
    }

    #[Computed]
    public function today(): string
    {
        return $this->owner()->preferences->localDate()->toDateString();
    }

    #[Computed]
    public function day(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->journalDate);
    }

    public function render(): View
    {
        $view = $this->getProvidedView();
        if (request()->routeIs('journal.index')) {
            $view->layoutData(['domains' => $this->workspaceDomains]);
        }

        return $view;
    }

    #[Computed]
    public function workspaceDomains(): array
    {
        return app(WorkspaceNavigation::class)->domainsFor($this->owner());
    }

    #[Computed]
    public function dailyActivity(): array
    {
        return app(DailyOverview::class)->summarize(
            $this->owner(), $this->workspaceDomains[FeatureRegistry::HEALTH_FITNESS] ?? null, $this->day,
        );
    }

    #[Computed]
    public function entry(): ?JournalEntry
    {
        $entry = $this->owner()->journalEntries()->where('journal_date', $this->journalDate)->first();
        if ($entry !== null) {
            Gate::authorize('view', $entry);
        }

        return $entry;
    }

    /** @return Collection<int, JournalEntry> */
    #[Computed]
    public function recentEntries(): Collection
    {
        return $this->owner()->journalEntries()->where('journal_date', '<>', $this->journalDate)->latest('journal_date')
            ->limit(5)->get(['id', 'journal_date', 'content']);
    }

    public function editEntry(): void
    {
        $this->owner();
        abort_if($this->editorBaseline !== null || $this->pendingRemoval !== null, 409);
        $this->openEditor();
        $this->dispatch('journal-focus', id: 'journal-content');
    }

    public function saveEntry(ManageJournalEntry $action): void
    {
        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_if($baseline === null || $this->pendingRemoval !== null, 409);

        $action->save($owner, $this->journalDate, $this->journalDraft['content'] ?? null, $baseline['id'], $baseline['revision']);
        $this->refreshEntries();
        $this->closeForm();
        Flux::toast(variant: 'success', text: __('Journal entry saved.'));
    }

    public function confirmRemoval(int $id): void
    {
        abort_unless($this->entry?->id === $id && $this->editorBaseline === null, 404);
        parent::confirmRemoval($id);
    }

    public function closeForm(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->journalDraft = ['content' => ''];
        $this->resetValidation(['journal', 'journalDraft.content']);
        $this->dispatch('journal-focus', id: 'journal-edit');
    }

    private function openEditor(): void
    {
        $entry = $this->entry;
        if ($entry === null) {
            Gate::authorize('create', JournalEntry::class);
        } else {
            Gate::authorize('update', $entry);
        }

        $values = ['content' => $entry?->content ?? ''];
        $this->journalDraft = $values;
        $this->editorBaseline = ['property' => 'journalDraft', 'values' => $values, 'id' => $entry?->id, 'revision' => $entry?->revision];
    }

    protected function refreshEntries(): void
    {
        unset($this->entry, $this->recentEntries);
    }
};
