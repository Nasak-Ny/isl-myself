<?php

use App\Actions\RecordSupplementIntake;
use App\Livewire\SupplementReportsPage;
use App\Models\Supplement;
use App\Support\MeasurementAnalytics;
use App\Support\SupplementTimeline;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Title('Supplement history')] class extends SupplementReportsPage
{
    use WithPagination;

    public array $filterInput = [];

    #[Locked]
    public array $filters = [];

    #[Locked]
    public bool $filtersPending = false;

    public array $draft = [];

    #[Locked]
    public ?array $editorBaseline = null;

    public function mount(): void
    {
        parent::mount();
        $this->resetFilters();
    }

    public function updatedFilterInput(): void
    {
        $this->owner();
        $this->filtersPending = true;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $input = $this->validate([
            'filterInput' => ['required', 'array:supplement,status,start,end'],
            'filterInput.supplement' => $this->supplementRules(),
            'filterInput.status' => ['nullable', 'string', Rule::in(array_keys(SupplementTimeline::STATUSES))],
            'filterInput.start' => ['required', ...$this->dateRules()],
            'filterInput.end' => ['required', ...$this->dateRules()],
        ], attributes: [
            'filterInput.supplement' => __('Supplement'), 'filterInput.status' => __('Intake status'),
            'filterInput.start' => __('Start date'), 'filterInput.end' => __('End date'),
        ])['filterInput'];
        if (! $this->validRange($input['start'], $input['end'], 'filterInput.end')) {
            return;
        }

        $this->filters = ['supplement' => $input['supplement'] ?? '', 'status' => $input['status'] ?? '', 'start' => $input['start'], 'end' => $input['end']];
        $this->filtersPending = false;
        $this->resetPage();
        unset($this->entries);
    }

    public function resetFilters(): void
    {
        $this->owner();
        $this->filterInput = $this->filters = [
            'supplement' => '', 'status' => '', 'start' => $this->today->subDays(Supplement::CORRECTION_DAYS - 1)->toDateString(),
            'end' => $this->today->toDateString(),
        ];
        $this->filtersPending = false;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $this->resetPage();
        unset($this->entries);
    }

    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        $period = $this->civilPeriod($this->filters['start'], $this->filters['end']);
        $timelines = SupplementTimeline::forPeriod($this->selectedSupplements($this->filters['supplement']), $period, $this->clock);
        $status = $this->filters['status'];
        $perPage = 15;
        $page = max(1, $this->getPage());
        $total = 0;
        $entries = [];
        $lastPage = [];
        for ($day = $period['end']; $day >= $period['start']; $day = $day->subDay()) {
            foreach ($timelines as $timeline) {
                foreach ($timeline->rows($day) as $row) {
                    if ($status !== '' && $row['status'] !== $status) {
                        continue;
                    }

                    if ($total % $perPage === 0) {
                        $lastPage = [];
                    }
                    $entry = [...$row, 'supplement' => $timeline->supplement, 'day' => $day];
                    $current = intdiv($total, $perPage) + 1;
                    $lastPage[] = $entry;
                    if ($current === $page) {
                        $entries[] = $entry;
                    }
                    $total++;
                }
            }
        }

        $last = max(1, (int) ceil($total / $perPage));

        return new LengthAwarePaginator($page > $last ? $lastPage : $entries, $total, $perPage, min($page, $last), ['path' => route('fitness.supplements.history')]);
    }

    public function openCorrection(int $id, string $date, ?int $windowId, ?int $intakeId, int $revision): void
    {
        $product = $this->owner()->supplements()->findOrFail($id);
        Gate::authorize('recordIntake', $product);
        abort_if($this->editorBaseline !== null, 409);
        $this->resetValidation(['date', 'intake']);
        validator(['date' => $date], ['date' => ['required', ...$this->dateRules()]])->validate();
        $day = MeasurementAnalytics::civilDate($date);
        [$timeline] = SupplementTimeline::forPeriod($product->newCollection([$product]), ['start' => $day, 'end' => $day], $this->clock);

        foreach ($timeline->rows($day) as $row) {
            $window = $row['window'];
            $intake = $row['intake'];
            if (! $row['editable'] || $window?->id !== $windowId || $intake?->id !== $intakeId || ($intake->revision ?? 0) !== $revision) {
                continue;
            }

            $recorded = $row['status'] !== 'unrecorded';
            $amount = $intake?->amount ?? $window?->amount;
            $this->draft = ['amount' => $amount === null ? '' : Supplement::formatAmount($amount)];
            $this->editorBaseline = [
                'id' => $id, 'date' => $date, 'window' => $windowId, 'intake' => $intakeId, 'revision' => $revision, 'recorded' => $recorded,
                'name' => $intake?->supplement_name ?? $window?->supplement_name, 'label' => $window?->label,
                'unit' => $intake?->unit ?? $window?->unit, 'planned' => $window?->amount, 'property' => 'draft', 'values' => $this->draft,
            ];
            Flux::modal('supplement-correction')->show();

            return;
        }

        $this->addError('intake', __('This intake changed elsewhere or can no longer be corrected. Review the history and try again.'));
    }

    public function saveCorrection(RecordSupplementIntake $action): void
    {
        $owner = $this->owner();
        $source = $this->editorBaseline;
        abort_if($source === null, 404);
        $this->resetValidation(['draft.amount', 'intake']);
        $amount = $this->draft['amount'] ?? null;
        if ($source['window'] !== null) {
            $action->correctPlanned($owner, $source['id'], $source['window'], $source['date'], $source['revision'], $amount);
        } else {
            $action->correctUnplanned($owner, $source['id'], $source['intake'], $source['date'], $source['revision'], $amount);
        }
        $this->closeCorrection();
        unset($this->entries);
        Flux::toast(variant: 'success', text: __('Intake correction saved.'));
    }

    public function undoCorrection(RecordSupplementIntake $action): void
    {
        $owner = $this->owner();
        $source = $this->editorBaseline;
        abort_unless($source !== null && $source['recorded'], 404);
        $this->resetValidation(['draft.amount', 'intake']);
        $action->undoCorrection($owner, $source['id'], $source['intake'], $source['date'], $source['revision']);
        $this->closeCorrection();
        unset($this->entries);
        Flux::toast(variant: 'success', text: __('Intake undone.'));
    }

    public function closeCorrection(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->draft = [];
        $this->resetValidation(['date', 'draft.amount', 'intake']);
        Flux::modal('supplement-correction')->close();
    }
};
