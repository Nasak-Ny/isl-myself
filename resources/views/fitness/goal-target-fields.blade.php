@use('App\Models\FitnessGoalTarget')
@use('App\Support\FitnessGoalMeasurement')

@php($unit = __(FitnessGoalMeasurement::unit($kind, $formMeasurementSystem)))

<flux:select wire:model.live="comparison" :label="__('Target condition')">
    @foreach (FitnessGoalTarget::COMPARISONS as $value => $label)
        <flux:select.option :$value>{{ __($label) }}</flux:select.option>
    @endforeach
</flux:select>

<div wire:key="goal-target-inputs-{{ $comparison === 'range' ? 'range' : 'single' }}">
    <div class="grid min-w-0 gap-4 {{ $comparison === 'range' ? 'sm:grid-cols-2' : '' }}">
        <flux:input
            wire:model="targetValue"
            inputmode="decimal"
            :label="$comparison === 'range' ? __('Lower target (:unit)', ['unit' => $unit]) : __('Target value (:unit)', ['unit' => $unit])"
        />
        @if ($comparison === 'range')
            <flux:input wire:model="targetUpperValue" inputmode="decimal" :label="__('Upper target (:unit)', ['unit' => $unit])" />
        @endif
    </div>
    <flux:text class="mt-2">{{ FitnessGoalMeasurement::entryHint($kind, $formMeasurementSystem) }}</flux:text>
    @if ($showProgressHint ?? false)
        <flux:text size="sm" class="mt-1 leading-relaxed text-zinc-600 dark:text-zinc-400">{{ __('Automatic progress tracking will be available with body measurements and progress analytics.') }}</flux:text>
    @endif
</div>
