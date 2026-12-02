<?php

use App\Actions\SaveBodyMeasurement;
use App\Models\BodyMeasurement;
use App\Models\FitnessPhase;
use App\Models\User;
use App\Support\FitnessMeasurementUnits;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Body Progress')] class extends Component
{
    #[Locked]
    public int $ownerId;

    #[Locked]
    public bool $formOpen = false;

    #[Locked]
    public bool $choosingDate = true;

    #[Locked]
    public string $formSystem;

    #[Locked]
    public ?int $editingMeasurementId = null;

    #[Locked]
    public ?string $measurementSnapshot = null;

    #[Locked]
    public int $draftVersion = 0;

    public mixed $measurementDate = null;

    public mixed $notes = null;

    /** @var array<string, mixed> */
    public array $values = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', BodyMeasurement::class);
        $user = Auth::user();
        $this->ownerId = $user->id;
        $this->measurementDate = $user->preferences->localDate()->toDateString();
        $this->formSystem = $user->preferences->measurement_system;
    }

    public function hydrate(): void
    {
        $this->authorizeOwner();
    }

    #[Computed]
    public function measurementSystem(): string
    {
        return $this->authorizeOwner()->preferences->measurement_system;
    }

    #[Computed]
    public function referenceHeight(): ?string
    {
        return $this->authorizeOwner()->fitnessProfile?->height_cm;
    }

    #[Computed]
    public function latestReadings(): array
    {
        return BodyMeasurement::latestValuesFor($this->authorizeOwner(), BodyMeasurement::SUMMARY_FIELDS);
    }

    #[Computed]
    public function recentMeasurements(): Collection
    {
        return $this->authorizeOwner()->bodyMeasurements()->recent()->limit(5)->get();
    }

    #[Computed]
    public function phaseOnDate(): ?FitnessPhase
    {
        if (! $this->formOpen || ! $this->validDate()) {
            return null;
        }

        return $this->authorizeOwner()->fitnessPhases()->coveringDate($this->measurementDate)->first();
    }

    public function newMeasurement(): void
    {
        $user = $this->authorizeOwner();
        Gate::authorize('create', BodyMeasurement::class);
        $preferences = $user->load('preferences')->preferences;
        $this->measurementDate = $preferences->localDate()->toDateString();
        $this->formSystem = $preferences->measurement_system;
        $this->choosingDate = true;
        $this->formOpen = true;
        $this->loadDate($user);
        Flux::modal('body-measurement-form')->show();
    }

    public function editMeasurement(int $measurementId): void
    {
        $user = $this->authorizeOwner();
        $measurement = $user->bodyMeasurements()->findOrFail($measurementId);
        $this->formSystem = $user->load('preferences')->preferences->measurement_system;
        $this->measurementDate = $measurement->measurement_date->toDateString();
        $this->choosingDate = false;
        $this->formOpen = true;
        $this->fillDraft($measurement);
        Flux::modal('body-measurement-form')->show();
    }

    public function updatedMeasurementDate(): void
    {
        $user = $this->authorizeOwner();
        if ($this->formOpen && $this->choosingDate && $this->validDate()) {
            $this->loadDate($user);
        }
    }

    public function reloadMeasurement(): void
    {
        $user = $this->authorizeOwner();
        abort_unless($this->formOpen, 404);
        $this->validate(['measurementDate' => $this->dateRules()], attributes: ['measurementDate' => __('Measurement date')]);
        $this->formSystem = $user->load('preferences')->preferences->measurement_system;

        if ($this->choosingDate) {
            $this->loadDate($user);
        } else {
            $measurement = $user->bodyMeasurements()->findOrFail($this->editingMeasurementId);
            $this->measurementDate = $measurement->measurement_date->toDateString();
            $this->fillDraft($measurement);
        }
    }

    public function closeMeasurement(): void
    {
        $this->authorizeOwner();
        $this->formOpen = false;
    }

    public function saveMeasurement(SaveBodyMeasurement $action): void
    {
        $user = $this->authorizeOwner();
        abort_unless($this->formOpen, 404);
        $labels = BodyMeasurement::labels();
        $keys = implode(',', array_keys($labels));
        $rules = [
            'measurementDate' => $this->dateRules(),
            'values' => ['required', 'array:'.$keys, 'required_array_keys:'.$keys],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
        $attributes = ['measurementDate' => __('Measurement date'), 'notes' => __('Notes'), 'values' => __('Measurements')];

        foreach ($labels as $field => $label) {
            $precision = $this->formSystem === 'imperial' && $field !== 'body_fat_percentage' ? 3 : 2;
            $rules['values.'.$field] = ['bail', 'nullable', 'numeric', 'decimal:0,'.$precision];
            $attributes['values.'.$field] = __($label);
        }

        $validated = $this->validate($rules, attributes: $attributes);
        $values = array_map(fn (mixed $value): ?string => filled($value) ? (string) $value : null, $validated['values']);
        $action->execute(
            $user, $validated['measurementDate'], $this->formSystem, $values,
            filled($validated['notes']) ? trim($validated['notes']) : null,
            $this->editingMeasurementId, $this->measurementSnapshot,
        );

        $this->formOpen = false;
        unset($this->latestReadings, $this->recentMeasurements);
        Flux::modal('body-measurement-form')->close();
        Flux::toast(variant: 'success', text: __('Measurements saved.'));
    }

    private function loadDate(User $user): void
    {
        $this->fillDraft($user->bodyMeasurements()->onDate($this->measurementDate)->first());
    }

    private function fillDraft(?BodyMeasurement $measurement): void
    {
        if ($measurement !== null) {
            Gate::authorize('update', $measurement);
        }

        $this->resetValidation();
        $this->editingMeasurementId = $measurement?->id;
        $this->measurementSnapshot = $measurement?->snapshot();
        $this->notes = $measurement?->notes;
        $this->values = [];
        foreach (array_keys(BodyMeasurement::labels()) as $field) {
            $value = $measurement?->getAttribute($field);
            $this->values[$field] = $value === null ? null : FitnessMeasurementUnits::forDisplay(
                $value, BodyMeasurement::quantity($field), $this->formSystem, BodyMeasurement::bounds($field),
            );
        }
        $this->draftVersion++;
    }

    /** @return list<string> */
    private function dateRules(): array
    {
        return ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.BodyMeasurement::EARLIEST_DATE];
    }

    private function validDate(): bool
    {
        return Validator::make(['date' => $this->measurementDate], ['date' => $this->dateRules()])->passes();
    }

    private function authorizeOwner(): User
    {
        Gate::authorize('viewAny', BodyMeasurement::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
