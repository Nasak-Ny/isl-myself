<?php

use App\Livewire\BodyMeasurementPage;
use App\Models\BodyMeasurement;
use App\Support\FeatureRegistry;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

new #[Title('Body Progress')] class extends BodyMeasurementPage
{
    #[Locked]
    public bool $openShortcut = false;

    public function mount(): void
    {
        parent::mount();
        $this->openShortcut = request()->query('action') === 'log'
            && Gate::allows('create', BodyMeasurement::class)
            && isset(app(FeatureRegistry::class)->visibleTo($this->authorizeOwner())[FeatureRegistry::BODY_PROGRESS]);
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

    public function newMeasurement(): void
    {
        $user = $this->authorizeOwner();
        Gate::authorize('create', BodyMeasurement::class);
        $this->openShortcut = false;
        $preferences = $user->load('preferences')->preferences;
        $this->measurementDate = $preferences->localDate()->toDateString();
        $this->formSystem = $preferences->measurement_system;
        $this->choosingDate = true;
        $this->formOpen = true;
        $this->loadDate($user);
        Flux::modal('body-measurement-form')->show();
    }

    protected function refreshMeasurements(): void
    {
        unset($this->latestReadings, $this->recentMeasurements);
    }
};
