<?php

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Models\WorkoutSet;
use App\Support\ExerciseClassification;
use App\Support\ExercisePersonalRecords;
use App\Support\ExerciseProgression;
use App\Support\WorkoutPrescription;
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

new #[Title('Personal records')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $ownerId;

    public array $filterInput = ExercisePersonalRecords::FILTERS;

    #[Locked]
    public array $filters = ExercisePersonalRecords::FILTERS;

    /** @var array{equipment_type: string, tracking_mode: string, load_convention: ?string}|null */
    #[Locked]
    public ?array $selectedConfiguration = null;

    public ?string $exactLoad = null;

    #[Locked]
    public ?string $canonicalLoad = null;

    #[Locked]
    public string $loadUnits = 'metric';

    public function mount(Request $request): void
    {
        Gate::authorize('viewAny', WorkoutSession::class);
        $this->ownerId = Auth::id();
        $this->loadUnits = $this->units;
        $exerciseId = $request->query('exercise');
        if ($exerciseId === null) {
            return;
        }
        abort_unless(is_string($exerciseId) && filter_var($exerciseId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 404);
        $exercise = $this->authorizedExercise((int) $exerciseId);
        $this->filters['exercise'] = $this->filterInput['exercise'] = (string) $exercise->id;
        $key = $request->query('configuration');
        if ($key !== null) {
            abort_unless(is_string($key) && isset($this->configurations[$key]), 404);
            $this->filters['configuration'] = $this->filterInput['configuration'] = $key;
            $this->selectedConfiguration = $this->configurations[$key];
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
    public function units(): string
    {
        return $this->owner()->preferences()->first()->measurement_system ?? 'metric';
    }

    #[Computed]
    public function exercise(): ?Exercise
    {
        return $this->filters['exercise'] === '' ? null : $this->authorizedExercise((int) $this->filters['exercise']);
    }

    /** @return Collection<int, Exercise> */
    #[Computed]
    public function exerciseOptions(): Collection
    {
        return ExerciseProgression::exerciseOptions($this->owner(), $this->filters['search'], $this->exercise?->id);
    }

    /** @return array<string, array{equipment_type: string, tracking_mode: string, load_convention: ?string}> */
    #[Computed]
    public function configurations(): array
    {
        $configurations = $this->configurationsFor($this->exercise, $this->filters['equipment']);

        return $this->selectedConfiguration === null ? $configurations
            : $configurations + [$this->filters['configuration'] => $this->selectedConfiguration];
    }

    /** @return array{equipment_type: string, tracking_mode: string, load_convention: ?string}|null */
    #[Computed]
    public function exactConfiguration(): ?array
    {
        $configuration = $this->selectedConfiguration;
        $available = $this->configurations;
        if ($configuration === null && count($available) === 1) {
            $configuration = $available[array_key_first($available)];
        }

        return ($configuration['tracking_mode'] ?? null) === 'weight_reps' ? $configuration : null;
    }

    /** @return LengthAwarePaginator<int, WorkoutSet> */
    #[Computed]
    public function records(): LengthAwarePaginator
    {
        $records = ExercisePersonalRecords::overview($this->owner(), $this->filters, $this->selectedConfiguration);
        if ($records->currentPage() > $records->lastPage()) {
            $this->setPage($records->lastPage());

            return ExercisePersonalRecords::overview($this->owner(), $this->filters, $this->selectedConfiguration);
        }

        return $records;
    }

    #[Computed]
    public function exactRecord(): ?WorkoutSet
    {
        $configuration = $this->exactConfiguration;
        if ($this->canonicalLoad === null || $configuration === null) {
            return null;
        }

        return ExercisePersonalRecords::exactLoad($this->owner(), $this->filters, $configuration, $this->canonicalLoad);
    }

    public function updatedFilterInput(mixed $value, ?string $key = null): void
    {
        if (in_array($key, ['equipment', 'exercise'], true) && ($value ?? '') !== $this->filters[$key]) {
            $this->filterInput['configuration'] = '';
        }
        $this->resetValidation(['filterInput', 'filterInput.search', 'filterInput.equipment', 'filterInput.exercise', 'filterInput.configuration']);
        $validator = Validator::make(['filterInput' => $this->filterInput], [
            'filterInput' => ['required', 'array:search,equipment,exercise,configuration'],
            'filterInput.search' => ['nullable', 'string', 'max:120'],
            'filterInput.equipment' => ['nullable', Rule::in(array_keys(ExerciseClassification::EQUIPMENT))],
            'filterInput.exercise' => ['nullable', 'integer', 'min:1'],
            'filterInput.configuration' => ['nullable', 'string', 'max:100'],
        ], attributes: [
            'filterInput.search' => __('Search exercises'), 'filterInput.equipment' => __('Equipment'),
            'filterInput.exercise' => __('Exercise'), 'filterInput.configuration' => __('Recording configuration'),
        ]);
        if ($validator->fails()) {
            $this->getErrorBag()->merge($validator->errors());

            return;
        }
        $next = array_map(fn ($value): string => trim((string) $value), array_replace(ExercisePersonalRecords::FILTERS, $validator->validated()['filterInput']));
        $exercise = $next['exercise'] === '' ? null : $this->authorizedExercise((int) $next['exercise']);
        $selectionChanged = $next['exercise'] !== $this->filters['exercise']
            || $next['equipment'] !== $this->filters['equipment']
            || $next['configuration'] !== $this->filters['configuration'];
        if ($selectionChanged) {
            $configuration = null;
            if ($next['configuration'] !== '') {
                $configuration = $this->configurationsFor($exercise, $next['equipment'])[$next['configuration']] ?? null;
                if ($configuration === null) {
                    $this->addError('filterInput.configuration', __('Choose an available recording configuration.'));

                    return;
                }
            }
            $this->selectedConfiguration = $configuration;
            $this->exactLoad = $this->canonicalLoad = null;
            $this->resetValidation('exactLoad');
        }

        if ($this->filters !== $next) {
            $this->filters = $next;
            $this->resetResults();
        }
    }

    public function updatedExactLoad(): void
    {
        abort_if($this->exactConfiguration === null, 404);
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
        unset($this->exactRecord);
    }

    public function resetFilters(): void
    {
        $this->filterInput = $this->filters = ExercisePersonalRecords::FILTERS;
        $this->selectedConfiguration = $this->exactLoad = $this->canonicalLoad = null;
        $this->resetValidation();
        $this->resetResults();
    }

    /** @return array<string, array{equipment_type: string, tracking_mode: string, load_convention: ?string}> */
    private function configurationsFor(?Exercise $exercise, string $equipment): array
    {
        $configurations = $exercise === null ? [] : ExerciseProgression::configurations($this->owner(), $exercise);

        return $equipment === '' ? $configurations
            : array_filter($configurations, fn (array $configuration): bool => $configuration['equipment_type'] === $equipment);
    }

    private function syncLoadUnits(): void
    {
        $this->loadUnits = $this->units;
        $this->exactLoad = $this->canonicalLoad === null ? null : ExerciseProgression::display($this->canonicalLoad, 'load', $this->loadUnits);
    }

    private function resetResults(): void
    {
        $this->resetPage();
        unset($this->exercise, $this->exerciseOptions, $this->configurations, $this->exactConfiguration, $this->exactRecord, $this->records);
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
