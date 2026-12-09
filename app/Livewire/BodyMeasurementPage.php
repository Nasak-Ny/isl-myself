<?php

namespace App\Livewire;

use App\Actions\SaveBodyMeasurement;
use App\Models\BodyMeasurement;
use App\Models\FitnessPhase;
use App\Models\User;
use App\Support\FitnessMeasurementUnits;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

abstract class BodyMeasurementPage extends Component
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

    /** @var array{values: array<string, string|null>}|null */
    #[Locked]
    public ?array $editorBaseline = null;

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
    public function phaseOnDate(): ?FitnessPhase
    {
        if (! $this->formOpen || ! $this->validDate()) {
            return null;
        }

        return $this->authorizeOwner()->fitnessPhases()->coveringDate($this->measurementDate)->first();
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
        $this->validate(['measurementDate' => BodyMeasurement::dateRules()], attributes: ['measurementDate' => __('Measurement date')]);
        $this->formSystem = $user->load('preferences')->preferences->measurement_system;

        if ($this->editingMeasurementId === null) {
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
        $this->editorBaseline = null;
        Flux::modal('body-measurement-form')->close();
    }

    public function saveMeasurement(SaveBodyMeasurement $action): void
    {
        $user = $this->authorizeOwner();
        abort_unless($this->formOpen, 404);
        $labels = BodyMeasurement::labels();
        $keys = implode(',', array_keys($labels));
        $rules = [
            'measurementDate' => BodyMeasurement::dateRules(),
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

        $this->closeMeasurement();
        $this->refreshMeasurements();
        Flux::toast(variant: 'success', text: __('Measurements saved.'));
    }

    abstract protected function refreshMeasurements(): void;

    protected function loadDate(User $user): void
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
        $baseline = ['notes' => $this->notes];
        foreach (array_keys(BodyMeasurement::labels()) as $field) {
            $value = $measurement?->getAttribute($field);
            $this->values[$field] = $value === null ? null : FitnessMeasurementUnits::forDisplay(
                $value, BodyMeasurement::quantity($field), $this->formSystem, BodyMeasurement::bounds($field),
            );
            $baseline['values.'.$field] = $this->values[$field];
        }
        $this->editorBaseline = ['values' => $baseline];
        $this->draftVersion++;
    }

    private function validDate(): bool
    {
        return Validator::make(['date' => $this->measurementDate], ['date' => BodyMeasurement::dateRules()])->passes();
    }

    protected function authorizeOwner(): User
    {
        Gate::authorize('viewAny', BodyMeasurement::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
}
