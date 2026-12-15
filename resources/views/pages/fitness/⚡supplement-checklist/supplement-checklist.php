<?php

use App\Actions\RecordSupplementIntake;
use App\Models\Supplement;
use App\Models\User;
use App\Support\SupplementChecklist;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Supplements')] class extends Component
{
    #[Locked]
    public int $ownerId;

    public array $draft = [];

    #[Locked]
    public ?array $editorBaseline = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Supplement::class);
        $this->ownerId = Auth::id();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function clock(): CarbonImmutable
    {
        return now()->toImmutable();
    }

    #[Computed]
    public function products(): array
    {
        return SupplementChecklist::today($this->owner(), $this->clock);
    }

    public function render(): View
    {
        $products = $this->products;
        $planned = array_merge(...array_values(array_column($products, 'slots')));
        $available = array_filter($products, fn (array $row): bool => $row['supplement']->archived_at === null);

        return $this->getProvidedView()->with([
            'products' => $products,
            'available' => $available,
            'today' => $this->owner()->preferences->localDate($this->clock),
            'plannedCount' => count($planned),
            'recordedCount' => count(array_filter($planned, fn (array $slot): bool => $slot['intake']?->recorded_at !== null)),
            'unplannedCount' => array_sum(array_map(fn (array $row): int => count($row['unplanned']), $products)),
        ]);
    }

    public function openPlanned(int $id, int $windowId, string $date, int $revision): void
    {
        $supplement = $this->owner()->supplements()->findOrFail($id);
        Gate::authorize('recordIntake', $supplement);
        abort_if($this->editorBaseline !== null, 409);

        $this->resetValidation('intake');
        $product = $this->products[$id] ?? null;
        if ($product !== null && $product['day']->toDateString() === $date) {
            foreach ($product['slots'] as ['window' => $window, 'intake' => $entry, 'editable' => $editable]) {
                if ($window->id !== $windowId || ! $editable || $entry?->recorded_at !== null || ($entry->revision ?? 0) !== $revision) {
                    continue;
                }

                $this->openEditor('planned', [
                    'id' => $id, 'window' => $windowId, 'name' => $window->supplement_name, 'label' => $window->label,
                    'unit' => $window->unit, 'date' => $date, 'revision' => $revision,
                ], ['amount' => Supplement::formatAmount($window->amount)]);

                return;
            }
        }

        $this->addError('intake', __('This intake changed elsewhere. Review today’s checklist.'));
    }

    public function openUnplanned(): void
    {
        $this->owner();
        abort_if($this->editorBaseline !== null, 409);
        $this->openEditor('unplanned', null, ['supplement_id' => '', 'amount' => '']);
    }

    public function updatedDraftSupplementId(): void
    {
        $owner = $this->owner();
        abort_unless(($this->editorBaseline['kind'] ?? null) === 'unplanned', 404);
        $this->editorBaseline['source'] = null;
        $this->draft['amount'] = '';
        $this->resetValidation(['draft.supplement_id', 'draft.amount', 'intake']);
        $id = $this->validate(['draft.supplement_id' => ['nullable', 'integer']], attributes: ['draft.supplement_id' => __('Supplement')])['draft']['supplement_id'] ?? '';
        if ($id === '') {
            return;
        }

        $supplement = $owner->supplements()->findOrFail($id);
        Gate::authorize('recordIntake', $supplement);
        $this->editorBaseline['source'] = [
            'id' => $supplement->id, 'name' => $supplement->name, 'unit' => $supplement->unit,
            'date' => $supplement->localDate($this->clock)->toDateString(), 'revision' => $supplement->revision, 'token' => (string) Str::uuid(),
        ];
        $this->draft['amount'] = Supplement::formatAmount($supplement->default_amount);
    }

    public function saveIntake(RecordSupplementIntake $action): void
    {
        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_if($baseline === null, 404);
        $this->resetValidation(['draft.supplement_id', 'draft.amount', 'intake']);
        $source = $baseline['source'];
        if ($baseline['kind'] === 'planned') {
            $action->logPlanned($owner, $source['id'], $source['window'], $source['date'], $source['revision'], $this->draft['amount'] ?? null);
        } else {
            $selected = $this->draft['supplement_id'] ?? null;
            if ($source === null || (! is_int($selected) && ! is_string($selected)) || (string) $selected !== (string) $source['id']) {
                $this->addError('draft.supplement_id', __('Choose a supplement.'));

                return;
            }

            $action->logUnplanned($owner, $source['id'], $source['date'], $source['revision'], $source['token'], $this->draft['amount'] ?? null);
        }

        $this->closeEditor();
        unset($this->products);
        Flux::toast(variant: 'success', text: __('Intake recorded.'));
    }

    public function undoIntake(int $id, int $intakeId, string $date, int $revision, RecordSupplementIntake $action): void
    {
        $owner = $this->owner();
        abort_if($this->editorBaseline !== null, 409);
        $this->resetValidation('intake');
        $action->undo($owner, $id, $intakeId, $date, $revision);
        unset($this->products);
        Flux::toast(variant: 'success', text: __('Intake undone.'));
    }

    public function closeEditor(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->draft = [];
        $this->resetValidation(['draft.supplement_id', 'draft.amount', 'intake']);
        Flux::modal('log-supplement-intake')->close();
    }

    private function openEditor(string $kind, ?array $source, array $draft): void
    {
        $this->draft = $draft;
        $this->editorBaseline = ['kind' => $kind, 'source' => $source, 'values' => $draft, 'property' => 'draft'];
        $this->resetValidation(['draft.supplement_id', 'draft.amount', 'intake']);
        Flux::modal('log-supplement-intake')->show();
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', Supplement::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
};
