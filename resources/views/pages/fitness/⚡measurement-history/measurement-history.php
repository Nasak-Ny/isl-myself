<?php

use App\Actions\ManageBodyMeasurement;
use App\Livewire\BodyMeasurementPage;
use App\Models\BodyMeasurement;
use App\Models\FitnessPhase;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Title('Measurement History')] class extends BodyMeasurementPage
{
    use WithPagination;

    public mixed $filterStart = null;

    public mixed $filterEnd = null;

    public mixed $filterField = 'all';

    public mixed $filterPhase = 'all';

    public mixed $filterSort = 'newest';

    private const DEFAULT_FILTERS = [
        'filterStart' => null, 'filterEnd' => null, 'filterField' => 'all',
        'filterPhase' => 'all', 'filterSort' => 'newest',
    ];

    /** @var array{filterStart: ?string, filterEnd: ?string, filterField: string, filterPhase: string, filterSort: string} */
    #[Locked]
    public array $filters = self::DEFAULT_FILTERS;

    #[Locked]
    public bool $filtersPending = false;

    private bool $checkedFilters = false;

    #[Locked]
    public ?int $detailsId = null;

    /** @var array{id: int, snapshot: string, date: string, ability: string}|null */
    #[Locked]
    public ?array $confirmation = null;

    public mixed $correctedDate = null;

    public function updated(string $property): void
    {
        if (! array_key_exists($property, self::DEFAULT_FILTERS) || $this->checkedFilters) {
            return;
        }

        $this->checkedFilters = true;
        $this->authorizeOwner();
        $this->filtersPending = true;
        $validated = $this->validate([
            'filterStart' => BodyMeasurement::dateRules('nullable'),
            'filterEnd' => BodyMeasurement::dateRules('nullable'),
            'filterField' => ['bail', 'required', 'string', Rule::in(['all', ...array_keys(BodyMeasurement::labels())])],
            'filterPhase' => ['bail', 'required', 'string', Rule::in(['all', 'outside', ...$this->phaseOptions->modelKeys()])],
            'filterSort' => ['bail', 'required', 'string', Rule::in(['newest', 'oldest'])],
        ], attributes: [
            'filterStart' => __('Start date'), 'filterEnd' => __('End date'),
            'filterField' => __('Measurement type'), 'filterPhase' => __('Fitness phase'),
            'filterSort' => __('Sort order'),
        ]);

        $start = filled($validated['filterStart']) ? $validated['filterStart'] : null;
        $end = filled($validated['filterEnd']) ? $validated['filterEnd'] : null;
        if ($start !== null && $end !== null && $end < $start) {
            throw ValidationException::withMessages(['filterEnd' => __('The end date must be on or after the start date.')]);
        }

        $filters = [...$validated, 'filterStart' => $start, 'filterEnd' => $end];
        $this->filtersPending = false;
        if ($filters === $this->filters) {
            return;
        }

        $this->filters = $filters;
        $this->resetPage();
        unset($this->measurements);
    }

    public function resetFilters(): void
    {
        $this->authorizeOwner();
        $this->reset(array_keys(self::DEFAULT_FILTERS));
        $this->filters = self::DEFAULT_FILTERS;
        $this->filtersPending = false;
        $this->resetValidation(array_keys(self::DEFAULT_FILTERS));
        $this->resetPage();
        unset($this->measurements);
    }

    /** @return Collection<int, FitnessPhase> */
    #[Computed]
    public function phaseOptions(): Collection
    {
        return $this->authorizeOwner()->fitnessPhases()
            ->orderByDesc('start_date')->orderByDesc('id')->get(['id', 'start_date', 'title']);
    }

    /** @return LengthAwarePaginator<int, BodyMeasurement> */
    #[Computed]
    public function measurements(): LengthAwarePaginator
    {
        $user = $this->authorizeOwner();
        $query = $user->bodyMeasurements()->getQuery();
        $start = $this->filters['filterStart'];
        $end = $this->filters['filterEnd'];
        $field = $this->filters['filterField'];
        $phase = $this->filters['filterPhase'];

        if ($start !== null) {
            $query->where('measurement_date', '>=', $start);
        }
        if ($end !== null) {
            $query->where('measurement_date', '<=', $end);
        }
        if (isset(BodyMeasurement::labels()[$field])) {
            $query->whereNotNull($field);
        }
        if ($phase !== 'all') {
            $phases = $user->fitnessPhases()->getQuery()->selectRaw('1')
                ->whereColumn('fitness_phases.start_date', '<=', 'body_measurements.measurement_date')
                ->where(fn (Builder $interval) => $interval->whereNull('fitness_phases.end_date')
                    ->orWhereColumn('fitness_phases.end_date', '>', 'body_measurements.measurement_date'));

            if ($phase === 'outside') {
                $query->whereNotExists($phases->toBase());
            } else {
                $query->whereExists($phases->whereKey((int) $phase)->toBase());
            }
        }

        return $query->orderBy('measurement_date', $this->filters['filterSort'] === 'oldest' ? 'asc' : 'desc')->paginate(15);
    }

    public function showDetails(int $id): void
    {
        $this->ownedRecord($id, 'view');
        $this->detailsId = $id;
        Flux::modal('body-history-details')->show();
    }

    #[Computed]
    public function detailRecord(): ?BodyMeasurement
    {
        if ($this->detailsId === null) {
            return null;
        }

        $record = $this->authorizeOwner()->bodyMeasurements()->find($this->detailsId);
        if ($record !== null) {
            Gate::authorize('view', $record);
        }

        return $record;
    }

    #[Computed]
    public function detailPhase(): ?FitnessPhase
    {
        $record = $this->detailRecord;

        return $record === null ? null : $this->authorizeOwner()->fitnessPhases()
            ->coveringDate($record->measurement_date->toDateString())->first();
    }

    public function closeDetails(): void
    {
        $this->authorizeOwner();
        $this->detailsId = null;
    }

    public function confirmDateCorrection(int $id): void
    {
        $this->openConfirmation($id, 'correctDate');
        $this->correctedDate = $this->confirmation['date'];
    }

    public function confirmDeletion(int $id): void
    {
        $this->openConfirmation($id, 'delete');
    }

    public function correctDate(ManageBodyMeasurement $action): void
    {
        $user = $this->authorizeOwner();
        $pending = $this->confirmation;
        abort_unless($pending !== null && $pending['ability'] === 'correctDate', 404);
        $changed = $action->correctDate($user, $pending['id'], $pending['snapshot'], $this->correctedDate);
        $this->finishConfirmation($changed ? __('Measurement date corrected.') : __('The measurement date is unchanged.'));
    }

    public function deleteRecord(ManageBodyMeasurement $action): void
    {
        $user = $this->authorizeOwner();
        $pending = $this->confirmation;
        abort_unless($pending !== null && $pending['ability'] === 'delete', 404);
        $action->delete($user, $pending['id'], $pending['snapshot']);
        $this->finishConfirmation(__('Measurement record deleted.'));
    }

    public function closeConfirmation(): void
    {
        $this->authorizeOwner();
        $this->confirmation = null;
    }

    protected function refreshMeasurements(): void
    {
        unset($this->measurements, $this->detailRecord, $this->detailPhase);
        if ($this->getPage() > 1 && $this->getPage() > $this->measurements->lastPage()) {
            $this->setPage($this->measurements->lastPage());
            unset($this->measurements);
        }
    }

    private function ownedRecord(int $id, string $ability): BodyMeasurement
    {
        $record = $this->authorizeOwner()->bodyMeasurements()->findOrFail($id);
        Gate::authorize($ability, $record);

        return $record;
    }

    private function openConfirmation(int $id, string $ability): void
    {
        $record = $this->ownedRecord($id, $ability);
        $this->resetValidation();
        $this->confirmation = [
            'id' => $record->id, 'snapshot' => $record->snapshot(),
            'date' => $record->measurement_date->toDateString(), 'ability' => $ability,
        ];
        Flux::modal('body-history-confirmation')->show();
    }

    private function finishConfirmation(string $message): void
    {
        $this->confirmation = null;
        $this->refreshMeasurements();
        Flux::modal('body-history-confirmation')->close();
        Flux::toast(variant: 'success', text: $message);
    }
};
