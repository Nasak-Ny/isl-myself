<?php

use App\Models\BodyMeasurement;
use App\Models\FitnessPhase;
use App\Models\Goal;
use App\Models\User;
use App\Support\FitnessGoalProgress;
use App\Support\MeasurementAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Progress Analytics')] class extends Component
{
    public const SECTIONS = [
        'trends' => 'Measurement Trends', 'goals' => 'Goal Progress', 'phases' => 'Fitness Phase Analysis',
    ];

    #[Locked]
    public int $ownerId;

    #[Locked]
    public string $section = 'trends';

    public array $trendFilters = ['field' => 'weight_kg', 'preset' => '30', 'start' => null, 'end' => null, 'phase' => null];

    public array $goalFilters = ['id' => null, 'preset' => '30', 'start' => null, 'end' => null];

    public array $phaseFilters = [
        'field' => 'weight_kg', 'first' => null, 'second' => null,
        'firstStart' => null, 'firstEnd' => null, 'secondStart' => null, 'secondEnd' => null,
    ];

    #[Locked]
    public array $trend = [];

    #[Locked]
    public array $goal = [];

    #[Locked]
    public array $phases = [];

    #[Locked]
    public array $filterFeedback = [];

    private array $checkedFilters = [];

    private array $changedPhaseSlots = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', BodyMeasurement::class);
        $this->ownerId = Auth::id();
        $tab = request()->query('tab', 'trends');
        abort_unless(is_string($tab) && isset(self::SECTIONS[$tab]), 404);

        $goal = $this->selectedId(request()->query('goal'));
        $phase = $this->selectedId(request()->query('phase'));
        if ($goal !== null) {
            $this->goalFilters['id'] = (string) $this->ownedGoal($goal)->id;
        }
        if ($phase !== null) {
            $this->phaseFilters['first'] = (string) $this->ownedPhase($phase)->id;
        }

        $this->trend = $this->trendFilters;
        $this->goal = $this->goalFilters;
        $this->phases = $this->phaseFilters;
        $this->selectSection($tab);
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function selectSection(string $section): void
    {
        $this->owner();
        abort_unless(isset(self::SECTIONS[$section]), 404);
        $this->section = $section;

        if ($section === 'goals' && $this->goal['id'] === null && $this->goalOptions->isNotEmpty()) {
            $goal = $this->goalOptions->first(fn (Goal $item): bool => $item->isEditable()) ?? $this->goalOptions->first();
            $this->goal['id'] = $this->goalFilters['id'] = (string) $goal->id;
        }
        if ($section === 'phases' && $this->phases['first'] === null && $this->phaseOptions->isNotEmpty()) {
            $phase = $this->phaseOptions->first(fn (FitnessPhase $item): bool => $item->isActive()) ?? $this->phaseOptions->first();
            $this->phases['first'] = $this->phaseFilters['first'] = (string) $phase->id;
        }
    }

    #[Computed]
    public function today(): CarbonImmutable
    {
        return $this->owner()->preferences->localDate();
    }

    #[Computed]
    public function units(): string
    {
        return $this->owner()->preferences->measurement_system;
    }

    #[Computed]
    public function goalOptions(): Collection
    {
        Gate::authorize('viewAny', Goal::class);

        return $this->owner()->goals()->fitness()->latest('id')->get(['id', 'title', 'kind', 'status']);
    }

    #[Computed]
    public function phaseOptions(): Collection
    {
        Gate::authorize('viewAny', FitnessPhase::class);

        return $this->owner()->fitnessPhases()->latest('start_date')->latest('id')->get(['id', 'title', 'type', 'start_date', 'end_date']);
    }

    public function updatedTrendFilters(): void
    {
        $this->updateFilters('trendFilters', $this->applyTrend(...));
    }

    public function updatedGoalFilters(): void
    {
        $this->updateFilters('goalFilters', $this->applyGoal(...));
    }

    public function updatingPhaseFilters(mixed $value, ?string $key): void
    {
        foreach (['first', 'second'] as $slot) {
            if ($key === $slot || ($key === null && is_array($value))) {
                $next = $key === $slot ? $value : ($value[$slot] ?? null);
                if (($this->phaseFilters[$slot] ?? null) !== $next) {
                    $this->changedPhaseSlots[$slot] = true;
                }
            }
        }
    }

    public function updatedPhaseFilters(): void
    {
        foreach (array_keys($this->changedPhaseSlots) as $slot) {
            $this->phaseFilters[$slot.'Start'] = null;
            $this->phaseFilters[$slot.'End'] = null;
        }
        $this->changedPhaseSlots = [];

        $this->updateFilters('phaseFilters', $this->applyPhases(...));
    }

    /** @param Closure(): bool $apply */
    private function updateFilters(string $prefix, Closure $apply): void
    {
        if (isset($this->checkedFilters[$prefix])) {
            return;
        }

        $this->owner();
        $this->checkedFilters[$prefix] = true;
        $this->resetValidation($prefix.'.*');

        try {
            $this->filterFeedback[$prefix] = $apply() ? null : 'incomplete';
        } catch (ValidationException $exception) {
            $this->getErrorBag()->merge($exception->errors());
            $this->filterFeedback[$prefix] = 'invalid';
        }
    }

    private function applyTrend(): bool
    {
        $validated = Validator::make(['trendFilters' => $this->trendFilters], [
            ...$this->rangeRules('trendFilters'),
            'trendFilters.field' => $this->fieldRules(),
            'trendFilters.phase' => ['nullable', 'integer', 'min:1'],
        ], [], [
            ...$this->rangeAttributes('trendFilters'),
            'trendFilters.field' => __('Measurement type'), 'trendFilters.phase' => __('Fitness phase'),
        ])->validate()['trendFilters'];
        $phase = $this->selectedId($validated['phase'] ?? null);
        if ($phase !== null && $phase !== $this->trend['phase']) {
            $this->ownedPhase($phase);
        }
        if ($this->incompleteCustomRange($validated)) {
            return false;
        }
        $filters = array_replace($this->trend, ['start' => null, 'end' => null], $validated, ['phase' => $phase]);
        if ($filters !== $this->trend) {
            $this->period($filters, 'trendFilters.end');
            $this->trend = $filters;
            unset($this->trendData);
        }

        return true;
    }

    private function applyGoal(): bool
    {
        $validated = Validator::make(['goalFilters' => $this->goalFilters], [
            ...$this->rangeRules('goalFilters'),
            'goalFilters.id' => ['required', 'integer', 'min:1'],
        ], [], [
            ...$this->rangeAttributes('goalFilters'),
            'goalFilters.id' => __('Goal'),
        ])->validate()['goalFilters'];
        $id = (string) $validated['id'];
        if ($id !== $this->goal['id']) {
            $this->ownedGoal((int) $id);
        }
        if ($this->incompleteCustomRange($validated)) {
            return false;
        }
        $filters = array_replace($this->goal, ['start' => null, 'end' => null], $validated, ['id' => $id]);
        if ($filters !== $this->goal) {
            $this->period($filters, 'goalFilters.end');
            $this->goal = $filters;
            unset($this->goalData);
        }

        return true;
    }

    private function applyPhases(): bool
    {
        $validated = Validator::make(['phaseFilters' => $this->phaseFilters], [
            'phaseFilters.field' => $this->fieldRules(),
            'phaseFilters.first' => ['required', 'integer', 'min:1'],
            'phaseFilters.second' => ['nullable', 'integer', 'min:1'],
            'phaseFilters.firstStart' => BodyMeasurement::dateRules('nullable'),
            'phaseFilters.firstEnd' => BodyMeasurement::dateRules('nullable'),
            'phaseFilters.secondStart' => BodyMeasurement::dateRules('nullable'),
            'phaseFilters.secondEnd' => BodyMeasurement::dateRules('nullable'),
        ], [], [
            'phaseFilters.field' => __('Measurement type'),
            'phaseFilters.first' => __('Fitness phase'), 'phaseFilters.second' => __('Comparison phase'),
            'phaseFilters.firstStart' => __('Start date'), 'phaseFilters.firstEnd' => __('End date'),
            'phaseFilters.secondStart' => __('Start date'), 'phaseFilters.secondEnd' => __('End date'),
        ])->validate()['phaseFilters'];
        $first = $this->selectedId($validated['first']);
        $second = $this->selectedId($validated['second'] ?? null);
        if ($second !== null && $first === $second) {
            throw ValidationException::withMessages([
                'phaseFilters.second' => __('validation.different', ['attribute' => __('Comparison phase'), 'other' => __('Fitness phase')]),
            ]);
        }

        $filters = ['field' => $validated['field']];
        $incomplete = false;

        foreach (['first' => $first, 'second' => $second] as $slot => $id) {
            $filters[$slot] = $id === null ? null : (string) $id;
            $filters[$slot.'Start'] = $id !== null && filled($validated[$slot.'Start'] ?? null) ? $validated[$slot.'Start'] : null;
            $filters[$slot.'End'] = $id !== null && filled($validated[$slot.'End'] ?? null) ? $validated[$slot.'End'] : null;

            if ($id === null) {
                continue;
            }

            $phaseUnchanged = $filters[$slot] === $this->phases[$slot]
                && $filters[$slot.'Start'] === $this->phases[$slot.'Start']
                && $filters[$slot.'End'] === $this->phases[$slot.'End'];
            if (! $phaseUnchanged) {
                $phase = $this->ownedPhase($id);
                if (($filters[$slot.'Start'] === null) !== ($filters[$slot.'End'] === null)) {
                    $incomplete = true;
                } else {
                    $this->phaseRange($phase, $filters, $slot);
                }
            }
        }

        if (! $incomplete && array_replace($this->phases, $filters) !== $this->phases) {
            $this->phases = $filters;
            unset($this->phaseData);
        }

        return ! $incomplete;
    }

    #[Computed]
    public function trendData(): array
    {
        $period = $this->period($this->trend);
        $phaseId = $this->selectedId($this->trend['phase']);
        if ($phaseId !== null) {
            $phase = $this->ownedPhase($phaseId);
            $period = MeasurementAnalytics::intersect($period, MeasurementAnalytics::phaseBounds($phase, $this->today));
        }

        $field = $this->trend['field'];
        $readings = MeasurementAnalytics::readings($this->owner(), $field, $period);

        return ['period' => $period, 'field' => $field, 'readings' => $readings, 'stats' => MeasurementAnalytics::statistics($readings, $field)];
    }

    #[Computed]
    public function goalData(): ?array
    {
        $id = $this->selectedId($this->goal['id']);
        if ($id === null) {
            return null;
        }

        $goal = $this->ownedGoal($id);
        $field = FitnessGoalProgress::FIELDS[$goal->kind] ?? null;
        $period = $this->period($this->goal);
        $history = null;
        $current = null;
        if ($field !== null) {
            $history = FitnessGoalProgress::history($goal, $period, MeasurementAnalytics::readings($this->owner(), $field, $period));
            if ($goal->isEditable()) {
                $current = FitnessGoalProgress::currentFor($this->owner(), [$goal], $this->today->toDateString())[$id] ?? null;
            }
        }

        return ['goal' => $goal, 'field' => $field, 'period' => $period, 'history' => $history, 'current' => $current];
    }

    #[Computed]
    public function phaseData(): array
    {
        $results = [];
        $field = $this->phases['field'];
        foreach (['first', 'second'] as $slot) {
            $id = $this->selectedId($this->phases[$slot]);
            if ($id === null) {
                continue;
            }

            $phase = $this->ownedPhase($id);
            $period = $this->phaseRange($phase, $this->phases, $slot, false);
            $needsRange = $period !== null && MeasurementAnalytics::days($period) > MeasurementAnalytics::MAX_DAYS;
            $readings = $needsRange ? [] : MeasurementAnalytics::readings($this->owner(), $field, $period);
            $results[$slot] = [
                'phase' => $phase, 'field' => $field, 'period' => $period, 'needsRange' => $needsRange,
                'readings' => $readings, 'stats' => MeasurementAnalytics::statistics($readings, $field),
            ];
        }

        return $results;
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', BodyMeasurement::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }

    private function ownedPhase(int $id): FitnessPhase
    {
        $phase = $this->owner()->fitnessPhases()->findOrFail($id);
        Gate::authorize('view', $phase);

        return $phase;
    }

    private function ownedGoal(int $id): Goal
    {
        $goal = $this->owner()->goals()->fitness()->withTargetOn($this->today->toDateString())->findOrFail($id);
        Gate::authorize('view', $goal);

        return $goal;
    }

    private function selectedId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        abort_unless((is_string($value) || is_int($value)) && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 404);

        return (int) $value;
    }

    private function fieldRules(): array
    {
        return ['bail', 'required', 'string', Rule::in(array_keys(BodyMeasurement::labels()))];
    }

    private function rangeRules(string $name): array
    {
        return [
            $name.'.preset' => ['bail', 'required', 'string', Rule::in(array_keys(MeasurementAnalytics::PRESETS))],
            $name.'.start' => ['exclude_unless:'.$name.'.preset,custom', ...BodyMeasurement::dateRules('nullable')],
            $name.'.end' => ['exclude_unless:'.$name.'.preset,custom', ...BodyMeasurement::dateRules('nullable')],
        ];
    }

    private function incompleteCustomRange(array $filters): bool
    {
        return $filters['preset'] === 'custom'
            && (blank($filters['start'] ?? null) || blank($filters['end'] ?? null));
    }

    private function rangeAttributes(string $name): array
    {
        return [$name.'.preset' => __('Date range'), $name.'.start' => __('Start date'), $name.'.end' => __('End date')];
    }

    private function period(array $filters, string $errorField = 'range'): array
    {
        return $filters['preset'] === 'custom'
            ? $this->customPeriod($filters['start'], $filters['end'], $errorField)
            : MeasurementAnalytics::preset($this->today, (int) $filters['preset']);
    }

    private function customPeriod(string $start, string $end, string $errorField): array
    {
        if ($end < $start) {
            throw ValidationException::withMessages([$errorField => __('The end date must be on or after the start date.')]);
        }

        $period = ['start' => MeasurementAnalytics::civilDate($start), 'end' => MeasurementAnalytics::civilDate($end)];
        if (MeasurementAnalytics::days($period) > MeasurementAnalytics::MAX_DAYS) {
            throw ValidationException::withMessages([$errorField => __('Choose a date range of 366 days or fewer.')]);
        }

        return $period;
    }

    private function phaseRange(FitnessPhase $phase, array $filters, string $slot, bool $validate = true): ?array
    {
        $bounds = MeasurementAnalytics::phaseBounds($phase, $this->today);
        $start = $filters[$slot.'Start'] ?? null;
        $end = $filters[$slot.'End'] ?? null;
        if (blank($start) && blank($end)) {
            return $bounds;
        }

        $error = 'phaseFilters.'.$slot.'End';
        if (blank($start) || blank($end)) {
            throw ValidationException::withMessages([$error => __('Enter both dates for a phase analysis period.')]);
        }

        $period = $this->customPeriod($start, $end, $error);
        $withinPhase = MeasurementAnalytics::intersect($period, $bounds);
        if ($validate && ($withinPhase === null || $withinPhase['start'] != $period['start'] || $withinPhase['end'] != $period['end'])) {
            throw ValidationException::withMessages([$error => __('Choose analysis dates inside the selected phase.')]);
        }

        return $withinPhase;
    }
};
