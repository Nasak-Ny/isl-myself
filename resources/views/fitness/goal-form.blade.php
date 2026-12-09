@use('App\Models\FitnessGoalTarget')
@use('App\Models\Goal')
@use('App\Support\DateDisplay')
@use('App\Support\FitnessGoalMeasurement')
@use('App\Support\RecurringGoalCalendar')

<form wire:submit="save" class="flex flex-col gap-5">
    <div class="flex items-start justify-between gap-3">
        <flux:heading id="goal-form-heading" level="2" size="lg" tabindex="-1" autofocus>{{ $editingGoalId === null ? __('Create goal') : __('Edit goal') }}</flux:heading>
        <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
    </div>
    <flux:error name="goal" />

    <flux:input wire:model="title" :label="__('Goal title')" maxlength="120" />
    <flux:select wire:model.live="kind" :label="__('Goal type')" :disabled="$editingGoalId !== null">
        @foreach (Goal::KINDS as $value => $label)
            <flux:select.option :$value>{{ __($label) }}</flux:select.option>
        @endforeach
    </flux:select>

    @if ($kind === 'custom' && ($editingGoalId === null || $goalTimezone !== null))
        <flux:select wire:model.live="frequency" :label="__('Repeat')">
            @if ($editingGoalId === null)
                <flux:select.option value="once">{{ __('One time') }}</flux:select.option>
            @endif
            @foreach (RecurringGoalCalendar::FREQUENCIES as $value => $label)
                <flux:select.option :$value>{{ __($label) }}</flux:select.option>
            @endforeach
        </flux:select>
    @else
        <flux:error name="frequency" />
    @endif

    @if ($kind === 'custom' && is_string($frequency) && isset(RecurringGoalCalendar::FREQUENCIES[$frequency]))
        @php($scheduleTime = $this->goalClock->setTimezone($goalTimezone ?? $this->preferences->timezone))
        <div class="flex flex-col gap-1">
            @if ($editingGoalId === null)
                <flux:text>{{ __('First period: :range', ['range' => RecurringGoalCalendar::label($scheduleTime->startOfDay(), RecurringGoalCalendar::period($scheduleTime, $frequency))]) }}</flux:text>
            @else
                <flux:text>{{ __('Repeat changes start on :date.', ['date' => DateDisplay::general(RecurringGoalCalendar::nextMonday($scheduleTime))]) }}</flux:text>
            @endif
            <flux:text size="sm" class="wrap-anywhere">{{ __('Schedule timezone: :timezone', ['timezone' => $scheduleTime->timezoneName]) }}</flux:text>
        </div>
    @else
        <div class="grid min-w-0 items-start gap-4 sm:grid-cols-2">
            <flux:input wire:model="startDate" type="date" :label="__('Start date')" :disabled="$editingGoalId !== null" />
            <flux:input wire:model="targetDate" type="date" :label="__('Target date')" :badge="__('Optional')" />
        </div>
    @endif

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
    @elseif ($frequency === 'once')
        <flux:text>{{ __('Custom goals are completed manually.') }}</flux:text>
    @endif

    <flux:textarea wire:model="notes" :label="__('Notes')" :badge="__('Optional')" rows="3" maxlength="2000" />
    <div class="flex flex-wrap justify-end gap-2">
        <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
        <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
    </div>
</form>
