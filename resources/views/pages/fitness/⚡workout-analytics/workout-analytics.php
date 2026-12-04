<?php

use App\Models\Exercise;
use App\Models\User;
use App\Models\UserPreference;
use App\Models\WorkoutSession;
use App\Support\ExerciseProgression;
use App\Support\MeasurementAnalytics;
use App\Support\WorkoutAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Workout analytics')] class extends Component
{
    use WithPagination;

    private const DEFAULT_RANGE = ['preset' => '30', 'start' => '', 'end' => ''];

    #[Locked]
    public int $ownerId;

    public array $rangeInput = self::DEFAULT_RANGE;

    #[Locked]
    public array $range = self::DEFAULT_RANGE;

    #[Locked]
    public bool|string $rangePending = false;

    public bool $comparePeriod = false;

    public string $activityMetric = 'workouts';

    public string $monthInput = '';

    #[Locked]
    public string $month = '';

    public string $exerciseSearch = '';

    public ?string $exerciseInput = null;

    #[Locked]
    public ?int $exerciseId = null;

    public string $configurationInput = '';

    #[Locked]
    public string $configurationKey = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', WorkoutSession::class);
        $this->ownerId = Auth::id();
        $this->month = $this->monthInput = $this->today->format('Y-m');
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function preferences(): ?UserPreference
    {
        return $this->owner()->preferences()->first();
    }

    #[Computed]
    public function today(): CarbonImmutable
    {
        return MeasurementAnalytics::civilDate(CarbonImmutable::now($this->preferences?->timezone ?? config('app.timezone'))->toDateString());
    }

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    #[Computed]
    public function period(): array
    {
        return $this->range['preset'] === 'custom'
            ? ['start' => MeasurementAnalytics::civilDate($this->range['start']), 'end' => MeasurementAnalytics::civilDate($this->range['end'])]
            : MeasurementAnalytics::preset($this->today, (int) $this->range['preset']);
    }

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    #[Computed]
    public function previousPeriod(): array
    {
        return WorkoutAnalytics::preceding($this->period);
    }

    #[Computed]
    public function activity(): array
    {
        return WorkoutAnalytics::activity($this->owner(), $this->period);
    }

    #[Computed]
    public function previousActivity(): array
    {
        return WorkoutAnalytics::activity($this->owner(), $this->previousPeriod)['summary'];
    }

    /** @return array<string, CarbonImmutable> */
    #[Computed]
    public function months(): array
    {
        return WorkoutAnalytics::months($this->period);
    }

    #[Computed]
    public function calendarMonth(): CarbonImmutable
    {
        return $this->months[$this->month] ?? $this->period['end']->startOfMonth();
    }

    /** @return LengthAwarePaginator<int, Exercise> */
    #[Computed]
    public function frequency(): LengthAwarePaginator
    {
        $results = WorkoutAnalytics::exerciseFrequency($this->owner(), $this->period);
        if ($results->currentPage() > $results->lastPage()) {
            $this->setPage($results->lastPage(), 'exercisePage');

            return WorkoutAnalytics::exerciseFrequency($this->owner(), $this->period);
        }

        return $results;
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

    #[Computed]
    public function workload(): array
    {
        return WorkoutAnalytics::workload($this->owner(), $this->exercise, $this->configuration, $this->period);
    }

    #[Computed]
    public function previousVolume(): int
    {
        return WorkoutAnalytics::workload($this->owner(), $this->exercise, $this->configuration, $this->previousPeriod)['summary']['volume_cents'];
    }

    /** @return LengthAwarePaginator<int, WorkoutSession> */
    #[Computed]
    public function workloadWorkouts(): LengthAwarePaginator
    {
        $results = WorkoutAnalytics::workloadWorkouts($this->owner(), $this->exercise, $this->configuration, $this->period);
        if ($results->currentPage() > $results->lastPage()) {
            $this->setPage($results->lastPage(), 'volumePage');

            return WorkoutAnalytics::workloadWorkouts($this->owner(), $this->exercise, $this->configuration, $this->period);
        }

        return $results;
    }

    public function updatedRangeInput(): void
    {
        $this->rangePending = true;
        $this->resetValidation(['rangeInput', 'rangeInput.preset', 'rangeInput.start', 'rangeInput.end']);
        $validator = Validator::make(['rangeInput' => $this->rangeInput], [
            'rangeInput' => ['required', 'array:preset,start,end'],
            'rangeInput.preset' => ['required', 'string', Rule::in(array_keys(WorkoutAnalytics::PRESETS))],
            'rangeInput.start' => ['exclude_unless:rangeInput.preset,custom', 'bail', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.$this->today->toDateString()],
            'rangeInput.end' => ['exclude_unless:rangeInput.preset,custom', 'bail', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.$this->today->toDateString()],
        ], attributes: ['rangeInput.preset' => __('Date range'), 'rangeInput.start' => __('Start date'), 'rangeInput.end' => __('End date')]);
        if ($validator->fails()) {
            $this->getErrorBag()->merge($validator->errors());

            return;
        }
        $valid = array_replace(self::DEFAULT_RANGE, $validator->validated()['rangeInput']);
        if ($valid['preset'] === 'custom') {
            if (blank($valid['start']) || blank($valid['end'])) {
                $this->rangePending = 'incomplete';

                return;
            }
            if ($valid['end'] < $valid['start']) {
                $this->addError('rangeInput.end', __('The end date must be on or after the start date.'));

                return;
            }
            if (MeasurementAnalytics::days(['start' => MeasurementAnalytics::civilDate($valid['start']), 'end' => MeasurementAnalytics::civilDate($valid['end'])]) > MeasurementAnalytics::MAX_DAYS) {
                $this->addError('rangeInput.end', __('Choose a date range of 366 days or fewer.'));

                return;
            }
        }
        $this->rangePending = false;
        if ($valid !== $this->range) {
            $this->range = $valid;
            $this->refreshPeriod();
        }
    }

    public function resetRange(): void
    {
        $this->rangeInput = $this->range = self::DEFAULT_RANGE;
        $this->rangePending = false;
        $this->resetValidation(['rangeInput', 'rangeInput.preset', 'rangeInput.start', 'rangeInput.end']);
        $this->refreshPeriod();
    }

    public function updatedMonthInput(): void
    {
        $this->validateOnly('monthInput', ['monthInput' => ['required', Rule::in(array_keys($this->months))]], attributes: ['monthInput' => __('Calendar month')]);
        $this->month = $this->monthInput;
        unset($this->calendarMonth);
    }

    public function updatedActivityMetric(): void
    {
        $this->validateOnly('activityMetric', ['activityMetric' => ['required', Rule::in(['workouts', 'working'])]], attributes: ['activityMetric' => __('Weekly metric')]);
    }

    public function updatedExerciseInput(): void
    {
        $values = $this->validateOnly('exerciseInput', ['exerciseInput' => ['nullable', 'integer', 'min:1']], attributes: ['exerciseInput' => __('Exercise')]);
        $id = $values['exerciseInput'] ?? null;
        $this->exerciseId = filled($id) ? $this->authorizedExercise((int) $id)->id : null;
        unset($this->exercise, $this->configurations, $this->exerciseOptions);
        $this->configurationInput = $this->configurationKey = array_key_first($this->configurations) ?? '';
        $this->resetValidation('configurationInput');
        $this->refreshWorkload();
    }

    public function updatedConfigurationInput(): void
    {
        $this->validateOnly('configurationInput', ['configurationInput' => ['required', Rule::in(array_keys($this->configurations))]], attributes: ['configurationInput' => __('Recording configuration')]);
        $this->configurationKey = $this->configurationInput;
        $this->refreshWorkload();
    }

    private function refreshPeriod(): void
    {
        unset($this->period, $this->previousPeriod, $this->activity, $this->previousActivity, $this->months, $this->calendarMonth, $this->frequency);
        $this->month = $this->monthInput = $this->period['end']->format('Y-m');
        $this->resetValidation('monthInput');
        $this->resetPage('exercisePage');
        $this->refreshWorkload();
    }

    private function refreshWorkload(): void
    {
        $this->resetPage('volumePage');
        unset($this->configuration, $this->workload, $this->previousVolume, $this->workloadWorkouts);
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
