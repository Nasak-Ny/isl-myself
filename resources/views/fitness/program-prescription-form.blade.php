@use('App\Support\ExerciseClassification', 'Classification')
@use('App\Support\FitnessMeasurementUnits')
@use('App\Support\WorkoutPrescription')

@php($mode = $recording['tracking_mode'])
@php($load = Classification::LOADS[$recording['load_convention']] ?? null)

<form wire:submit="savePrescription" class="space-y-5">
    <div class="space-y-1">
        <flux:heading level="3" class="wrap-anywhere">{{ $pickedName ?? __('Unavailable exercise') }}</flux:heading>
        <flux:text class="wrap-anywhere">{{ __(Classification::EQUIPMENT[$recording['equipment_type']]) }} · {{ __(Classification::TRACKING[$mode]) }}{{ $load === null ? '' : ' · '.__($load['label']) }}</flux:text>
    </div>
    <flux:error name="prescription" />
    @if ($entryId !== null && $pickedId !== null)
        <div class="space-y-2">
            <flux:text>{{ __('Review this prescription for the selected exercise and its recording configuration.') }}</flux:text>
            <flux:checkbox wire:model="prescription.confirm_review" :label="__('I reviewed the recording configuration and prescription.')" />
        </div>
    @endif

    @if ($mode === 'duration')
        <div class="grid min-w-0 gap-4 sm:grid-cols-2 sm:gap-y-2">
            <flux:input type="number" wire:model="prescription.planned_sets" :label="__('Planned sets')"
                field:class="sm:row-span-3 sm:grid sm:grid-rows-subgrid" label:class="mb-0! self-end"
                min="1" max="20" step="1" required />
            <flux:input type="number" wire:model="prescription.planned_duration_seconds" :label="__('Duration per set (seconds)')"
                field:class="sm:row-span-3 sm:grid sm:grid-rows-subgrid" label:class="mb-0! self-end"
                min="1" max="3600" step="1" required />
        </div>
    @else
        <div class="grid min-w-0 gap-4 sm:grid-cols-3 sm:gap-y-2">
            <flux:input type="number" wire:model="prescription.planned_sets" :label="__('Planned sets')"
                field:class="sm:row-start-2 sm:row-span-3 sm:grid sm:grid-rows-subgrid" label:class="sm:mb-0! self-end"
                min="1" max="20" step="1" required />

            <div role="group" aria-labelledby="program-repetition-range"
                class="grid grid-cols-2 gap-x-3 gap-y-2 sm:col-start-2 sm:col-span-2 sm:row-start-1 sm:row-span-4 sm:grid-rows-subgrid">
                <p id="program-repetition-range" class="col-span-2 text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ __('Repetition range') }}</p>
                <flux:input type="number" wire:model="prescription.planned_reps_min" :label="__('Minimum repetitions')"
                    field:class="row-span-3 grid grid-rows-subgrid" label:class="mb-0! self-end"
                    min="1" max="1000" step="1" required />
                <flux:input type="number" wire:model="prescription.planned_reps_max" :label="__('Maximum repetitions')"
                    field:class="row-span-3 grid grid-rows-subgrid" label:class="mb-0! self-end"
                    min="1" max="1000" step="1" required />
            </div>
        </div>
    @endif

    <div class="grid min-w-0 gap-4 sm:grid-cols-2 sm:gap-y-2">
        @if ($mode === 'weight_reps')
            <flux:input type="number" wire:model="prescription.planned_load" :label="__('Planned load (:unit)', ['unit' => __(FitnessMeasurementUnits::unit('weight', $formSystem))])"
                :badge="__('Optional')" field:class="sm:row-span-4 sm:grid sm:grid-rows-subgrid" label:class="sm:mb-0! self-end"
                :description:trailing="__($load['description'])" description:class="mt-0!"
                min="0" :max="FitnessMeasurementUnits::forDisplay('1000', 'weight', $formSystem, WorkoutPrescription::LOAD_BOUNDS)"
                :step="$formSystem === 'imperial' ? '0.001' : '0.01'" />
        @endif
        <flux:input type="number" wire:model="prescription.rest_seconds" :label="__('Rest (seconds)')" :badge="__('Optional')"
            field:class="sm:row-span-4 sm:grid sm:grid-rows-subgrid" label:class="sm:mb-0! self-end"
            min="0" max="3600" step="1" />
    </div>

    <flux:textarea wire:model="prescription.notes" :label="__('Notes')" :badge="__('Optional')" rows="2" maxlength="2000" />
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:button type="button" variant="ghost" wire:click="openPicker">{{ __('Change exercise') }}</flux:button>
        <div class="flex flex-wrap gap-2">
            <flux:button type="button" variant="ghost" data-editor-cancel wire:click="closeEditor" wire:confirm="{{ __('Discard unsaved program changes?') }}">{{ __('Cancel') }}</flux:button>
            <flux:button type="submit" variant="primary">{{ $entryId === null ? __('Add exercise') : __('Save prescription') }}</flux:button>
        </div>
    </div>
</form>
