@use('App\Support\ExerciseClassification', 'Classification')
@use('App\Support\FitnessMeasurementUnits')
@use('App\Support\WorkoutPrescription')

@php($mode = $recording['tracking_mode'])
@php($load = Classification::LOADS[$recording['load_convention']] ?? null)

<form wire:submit="savePrescription" class="space-y-4">
    <flux:heading level="3" class="wrap-anywhere">{{ $pickedName ?? __('Unavailable exercise') }}</flux:heading>
    <flux:text>{{ __(Classification::EQUIPMENT[$recording['equipment_type']]) }} · {{ __(Classification::TRACKING[$mode]) }}{{ $load === null ? '' : ' · '.__($load['label']) }}</flux:text>
    <flux:error name="prescription" />
    @if ($entryId !== null && $pickedId !== null)
        <flux:text>{{ __('Review this prescription for the selected exercise and its recording configuration.') }}</flux:text>
        <flux:checkbox wire:model="prescription.confirm_review" :label="__('I reviewed the recording configuration and prescription.')" />
    @endif
    <div class="grid min-w-0 items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <flux:input type="number" wire:model="prescription.planned_sets" :label="__('Planned sets')" min="1" max="20" step="1" required />
        @if ($mode === 'duration')
            <flux:input type="number" wire:model="prescription.planned_duration_seconds" :label="__('Duration per set (seconds)')" min="1" max="3600" step="1" required />
        @else
            <flux:input type="number" wire:model="prescription.planned_reps_min" :label="__('Minimum repetitions')" min="1" max="1000" step="1" required />
            <flux:input type="number" wire:model="prescription.planned_reps_max" :label="__('Maximum repetitions')" min="1" max="1000" step="1" required />
        @endif
        @if ($mode === 'weight_reps')
            <flux:input type="number" wire:model="prescription.planned_load" :label="__('Planned load (:unit)', ['unit' => __(FitnessMeasurementUnits::unit('weight', $formSystem))])"
                :badge="__('Optional')" min="0" :max="FitnessMeasurementUnits::forDisplay('1000', 'weight', $formSystem, WorkoutPrescription::LOAD_BOUNDS)"
                :step="$formSystem === 'imperial' ? '0.001' : '0.01'" :description="__($load['description'])" />
        @endif
        <flux:input type="number" wire:model="prescription.rest_seconds" :label="__('Rest (seconds)')" :badge="__('Optional')" min="0" max="3600" step="1" />
    </div>
    <flux:textarea wire:model="prescription.notes" :label="__('Notes')" :badge="__('Optional')" rows="2" maxlength="2000" />
    <flux:button type="submit" variant="primary">{{ __('Save prescription') }}</flux:button>
</form>
