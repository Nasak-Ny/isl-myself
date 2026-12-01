@use('App\Models\FitnessGoalTarget')
@use('App\Models\Goal')
@use('App\Support\FitnessGoalMeasurement')

<form wire:submit="save" class="flex flex-col gap-5">
    <flux:heading level="2" size="lg">{{ $editingGoalId === null ? __('Create goal') : __('Edit goal') }}</flux:heading>
    <flux:error name="goal" />

    <flux:input wire:model="title" :label="__('Goal title')" maxlength="120" />
    <flux:select wire:model.live="kind" :label="__('Goal type')" :disabled="$editingGoalId !== null">
        @foreach (Goal::KINDS as $value => $label)
            <flux:select.option :$value>{{ __($label) }}</flux:select.option>
        @endforeach
    </flux:select>

    <div class="grid min-w-0 items-start gap-4 sm:grid-cols-2">
        <flux:input wire:model="startDate" type="date" :label="__('Start date')" :disabled="$editingGoalId !== null" />
        <flux:input wire:model="targetDate" type="date" :label="__('Target date')" :badge="__('Optional')" />
    </div>

    @if ($kind !== 'custom' && is_string($kind) && isset(Goal::KINDS[$kind]))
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
            <flux:text size="sm" class="mt-1 leading-relaxed text-zinc-600 dark:text-zinc-400">{{ __('Automatic progress tracking will be available with body measurements and progress analytics.') }}</flux:text>
        </div>
    @else
        <flux:text>{{ __('Custom goals are completed manually.') }}</flux:text>
    @endif

    <flux:textarea wire:model="notes" :label="__('Notes')" :badge="__('Optional')" rows="3" maxlength="2000" />
    <div class="flex flex-wrap justify-end gap-2">
        <flux:modal.close>
            <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
        </flux:modal.close>
        <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
    </div>
</form>
