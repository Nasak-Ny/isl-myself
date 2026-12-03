<?php

use App\Models\Exercise;
use App\Models\User;
use App\Models\UserPreference;
use App\Models\WorkoutSession;
use App\Support\ExerciseProgression;
use App\Support\MeasurementAnalytics;
use App\Support\WorkoutPrescription;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Workout progression')] class extends Component
{
    use WithPagination;

    private const DEFAULT_RANGE = ['preset' => '90', 'start' => '', 'end' => ''];

    #[Locked]
    public int $ownerId;

    public string $exerciseSearch = '';

    public ?string $exerciseInput = '';

    #[Locked]
    public ?int $exerciseId = null;

    public string $configurationInput = '';

    #[Locked]
    public string $configurationKey = '';

    public string $metricInput = '';

    #[Locked]
    public string $metric = '';

    public ?string $exactLoad = null;

    #[Locked]
    public ?string $canonicalLoad = null;

    #[Locked]
    public string $loadUnits = 'metric';

    public array $rangeInput = self::DEFAULT_RANGE;

    #[Locked]
    public array $range = self::DEFAULT_RANGE;

    #[Locked]
    public bool|string $rangePending = false;

    public function mount(Request $request): void
    {
        Gate::authorize('viewAny', WorkoutSession::class);
        $this->ownerId = Auth::id();
        $this->loadUnits = $this->units;
        $selected = $request->query('exercise');
        if ($selected !== null) {
            abort_unless(is_string($selected) && filter_var($selected, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 404);
            $this->exerciseInput = $selected;
            $this->updatedExerciseInput();
        }
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function rendering(): void
    {
        if ($this->loadUnits !== $this->units) {
            $this->syncLoadUnits();
        }
    }

    #[Computed]
    public function preferences(): ?UserPreference
    {
        return $this->owner()->preferences()->first();
    }

    #[Computed]
    public function units(): string
    {
        return $this->preferences?->measurement_system ?? 'metric';
    }

    #[Computed]
    public function exercise(): ?Exercise
    {
        return $this->exerciseId === null ? null : $this->authorizedExercise($this->exerciseId);
    }

    /** @return Collection<int, Exercise> */
    #[Computed]
    public function exerciseOptions(): Collection
    {
        return ExerciseProgression::exerciseOptions($this->owner(), mb_substr(trim($this->exerciseSearch), 0, 120), $this->exerciseId);
    }

    /** @return array<string, array{equipment_type: string, tracking_mode: string, load_convention: ?string}> */
    #[Computed]
    public function configurations(): array
    {
        return $this->exercise === null ? [] : ExerciseProgression::configurations($this->owner(), $this->exercise);
    }

    /** @return array{equipment_type: string, tracking_mode: string, load_convention: ?string}|null */
    #[Computed]
    public function configuration(): ?array
    {
        return $this->configurations[$this->configurationKey] ?? null;
    }

    /** @return array<string, string> */
    #[Computed]
    public function metrics(): array
    {
        return $this->configuration === null ? [] : ExerciseProgression::metrics($this->configuration);
    }

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    #[Computed]
    public function period(): array
    {
        if ($this->range['preset'] === 'custom') {
            return [
                'start' => MeasurementAnalytics::civilDate($this->range['start']),
                'end' => MeasurementAnalytics::civilDate($this->range['end']),
            ];
        }

        return MeasurementAnalytics::preset(
            CarbonImmutable::now($this->preferences?->timezone ?? config('app.timezone')),
            (int) $this->range['preset'],
        );
    }

    /** @return Builder<WorkoutSession>|null */
    #[Computed]
    public function series(): ?Builder
    {
        if ($this->exercise === null || $this->configuration === null
            || (ExerciseProgression::needsExactLoad($this->metric) && $this->canonicalLoad === null)) {
            return null;
        }

        return ExerciseProgression::series($this->owner(), $this->exercise, $this->configuration, $this->period, $this->metric, $this->canonicalLoad);
    }

    /** @return LengthAwarePaginator<int, array{id: int, name: string, date: CarbonImmutable, value: string}>|null */
    #[Computed]
    public function observations(): ?LengthAwarePaginator
    {
        if ($this->series === null) {
            return null;
        }
        $observations = ExerciseProgression::observations($this->series);
        if ($observations->currentPage() > $observations->lastPage()) {
            $this->setPage($observations->lastPage());

            return ExerciseProgression::observations($this->series);
        }

        return $observations;
    }

    /** @return Collection<int, WorkoutSession> */
    #[Computed]
    public function comparison(): Collection
    {
        return $this->exercise === null || $this->configuration === null ? new Collection
            : ExerciseProgression::comparison($this->owner(), $this->exercise, $this->configuration, $this->period);
    }

    public function updatedExerciseInput(): void
    {
        if (filled($this->exerciseInput)) {
            $values = $this->validateOnly('exerciseInput', ['exerciseInput' => ['required', 'integer', 'min:1']], attributes: ['exerciseInput' => __('Exercise')]);
            $this->exerciseId = $this->authorizedExercise((int) $values['exerciseInput'])->id;
        } else {
            $this->exerciseId = null;
        }
        unset($this->exercise, $this->configurations, $this->exerciseOptions);
        $this->selectConfiguration(array_key_first($this->configurations) ?? '');
    }

    public function updatedConfigurationInput(): void
    {
        $this->validateOnly('configurationInput', [
            'configurationInput' => ['required', Rule::in(array_keys($this->configurations))],
        ], attributes: ['configurationInput' => __('Recording configuration')]);
        $this->selectConfiguration($this->configurationInput);
    }

    public function updatedMetricInput(): void
    {
        $this->validateOnly('metricInput', ['metricInput' => ['required', Rule::in(array_keys($this->metrics))]], attributes: ['metricInput' => __('Progression metric')]);
        $this->metric = $this->metricInput;
        $this->resetValidation('exactLoad');
        $this->syncLoadUnits();
        $this->resetResults();
    }

    public function updatedExactLoad(): void
    {
        abort_unless(ExerciseProgression::needsExactLoad($this->metric) && $this->configuration !== null, 404);
        if ($this->loadUnits !== $this->units) {
            $this->syncLoadUnits();
            $this->addError('exactLoad', __('Measurement units changed. Enter the exact load again.'));

            return;
        }

        $precision = $this->loadUnits === 'imperial' ? 3 : 2;
        $input = $this->validateOnly('exactLoad', [
            'exactLoad' => ['nullable', 'numeric', 'decimal:0,'.$precision],
        ], attributes: ['exactLoad' => __('Exact load')])['exactLoad'] ?? null;
        try {
            $this->canonicalLoad = filled($input)
                ? WorkoutPrescription::canonicalLoad((string) $input, $this->loadUnits, $this->canonicalLoad, 'exactLoad') : null;
        } catch (ValidationException $exception) {
            $this->getErrorBag()->merge($exception->errors());

            return;
        }
        $this->resetResults();
    }

    public function updatedRangeInput(): void
    {
        $this->rangePending = true;
        $this->resetValidation(['rangeInput', 'rangeInput.preset', 'rangeInput.start', 'rangeInput.end']);
        $validator = Validator::make(['rangeInput' => $this->rangeInput], [
            'rangeInput' => ['required', 'array:preset,start,end'],
            'rangeInput.preset' => ['required', 'string', Rule::in(array_keys(ExerciseProgression::PRESETS))],
            'rangeInput.start' => ['exclude_unless:rangeInput.preset,custom', 'nullable', 'date_format:Y-m-d'],
            'rangeInput.end' => ['exclude_unless:rangeInput.preset,custom', 'nullable', 'date_format:Y-m-d'],
        ], attributes: ['rangeInput.preset' => __('Date range'), 'rangeInput.start' => __('Start date'), 'rangeInput.end' => __('End date')]);
        if ($validator->fails()) {
            $this->getErrorBag()->merge($validator->errors());

            return;
        }
        $valid = $validator->validated()['rangeInput'];
        if ($valid['preset'] === 'custom') {
            if (blank($valid['start'] ?? null) || blank($valid['end'] ?? null)) {
                $this->rangePending = 'incomplete';

                return;
            }
            if ($valid['end'] < $valid['start']) {
                $this->addError('rangeInput.end', __('The end date must be on or after the start date.'));

                return;
            }
            $period = ['start' => MeasurementAnalytics::civilDate($valid['start']), 'end' => MeasurementAnalytics::civilDate($valid['end'])];
            if (MeasurementAnalytics::days($period) > MeasurementAnalytics::MAX_DAYS) {
                $this->addError('rangeInput.end', __('Choose a date range of 366 days or fewer.'));

                return;
            }
        }

        $this->rangePending = false;
        $next = array_replace(self::DEFAULT_RANGE, $valid);
        if ($next !== $this->range) {
            $this->range = $next;
            unset($this->period);
            $this->resetResults();
        }
    }

    public function resetFilters(): void
    {
        $this->exerciseSearch = '';
        $this->exerciseInput = (string) $this->exerciseId;
        $this->range = $this->rangeInput = self::DEFAULT_RANGE;
        $this->rangePending = false;
        $this->resetValidation();
        unset($this->period, $this->exerciseOptions);
        $this->selectConfiguration(array_key_first($this->configurations) ?? '');
    }

    private function selectConfiguration(string $key): void
    {
        $this->configurationKey = $this->configurationInput = $key;
        unset($this->configuration, $this->metrics);
        $this->metric = $this->metricInput = array_key_first($this->metrics) ?? '';
        $this->canonicalLoad = $this->exactLoad = null;
        $this->resetValidation(['configurationInput', 'metricInput', 'exactLoad']);
        $this->resetResults();
    }

    private function syncLoadUnits(): void
    {
        $this->loadUnits = $this->units;
        $this->exactLoad = $this->canonicalLoad === null ? null : ExerciseProgression::display($this->canonicalLoad, 'load', $this->loadUnits);
    }

    private function resetResults(): void
    {
        $this->resetPage();
        unset($this->series, $this->observations, $this->comparison);
    }

    private function authorizedExercise(int $id): Exercise
    {
        $exercise = Exercise::query()->referenceableBy($this->owner())->findOrFail($id);
        Gate::authorize('viewHistory', $exercise);

        return $exercise;
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', WorkoutSession::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
