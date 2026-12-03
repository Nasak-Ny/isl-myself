@use('App\Support\FitnessMeasurementUnits')
@use('App\Support\WorkoutSetValues')

@php
    $field = 'setDrafts.'.$set->id;
    $completedSet = $set->status === 'completed';
    $skippedSet = $set->status === 'skipped';
    $weighted = $entry->tracking_mode === 'weight_reps';
    $timed = $entry->tracking_mode === 'duration';
@endphp

<li id="workout-set-{{ $set->id }}" wire:key="workout-set-{{ $set->id }}" class="min-w-0 scroll-mt-24 space-y-2 py-2.5">
    <div class="flex min-w-0 flex-wrap items-center justify-between gap-1.5">
        <div class="flex flex-wrap items-center gap-1.5">
            <span class="text-sm font-medium">{{ __('Set :number', ['number' => $set->position]) }}</span>
            @if ($set->set_type === 'warmup' || ! $active)
                <flux:badge size="sm">{{ $set->set_type === 'warmup' ? __('Warm-up') : __('Working set') }}</flux:badge>
            @endif
            @if ($completedSet || $skippedSet || ! $canEdit)
                <flux:badge size="sm" :color="$completedSet ? 'emerald' : 'zinc'">
                    {{ $completedSet ? __('Completed') : ($skippedSet ? __('Skipped') : __('Pending')) }}
                </flux:badge>
            @endif
        </div>
        @if ($canEdit)
            <flux:dropdown align="end">
                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for set :number', ['number' => $set->position])" />
                <flux:menu>
                    <flux:menu.item icon="pencil-square" wire:click="openWorkoutDetails('set', {{ $set->id }})">{{ __('Edit set notes') }}</flux:menu.item>
                    <flux:menu.item wire:click="updateSet({{ $set->id }}, '{{ $set->set_type === 'warmup' ? 'working' : 'warmup' }}')">
                        {{ $set->set_type === 'warmup' ? __('Mark as working set') : __('Mark as warm-up set') }}
                    </flux:menu.item>
                    @if ($completedSet)
                        <flux:menu.item wire:click="updateSet({{ $set->id }}, 'reopen')" wire:confirm="{{ __('Reopen this set and clear its saved result?') }}">{{ __('Reopen set') }}</flux:menu.item>
                    @elseif ($skippedSet)
                        <flux:menu.item wire:click="updateSet({{ $set->id }}, 'reopen')">{{ __('Reopen set') }}</flux:menu.item>
                    @else
                        <flux:menu.item wire:click="updateSet({{ $set->id }}, 'skip')">{{ __('Skip set') }}</flux:menu.item>
                    @endif
                    <flux:menu.item icon="trash" wire:click="requestRemoveSet({{ $set->id }})">{{ __('Remove set') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        @elseif ($canCorrect)
            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openCorrection('set', {{ $set->id }})"
                :aria-label="__('Correct set :number', ['number' => $set->position])">{{ __('Correct set') }}</flux:button>
        @endif
    </div>

    @if ($canEdit && ! $skippedSet)
        <div @class([
            'grid min-w-0 items-start gap-x-2 gap-y-1.5',
            'grid-cols-[minmax(0,1fr)_minmax(0,1fr)_2.75rem] sm:grid-cols-[minmax(0,9rem)_minmax(0,1fr)_minmax(0,1fr)_2.75rem]' => $weighted,
            'grid-cols-[minmax(0,1fr)_2.75rem] sm:grid-cols-[minmax(0,9rem)_minmax(0,1fr)_2.75rem]' => ! $weighted,
        ])>
            <div @class(['col-span-full min-w-0 text-xs text-zinc-600 sm:col-span-1 sm:pt-1 dark:text-zinc-400', 'hidden sm:block' => $prior === null])>
                <span class="font-medium">{{ __('Previous') }}</span>
                <div class="mt-1 wrap-anywhere">{{ $prior ? WorkoutSetValues::displayResult($prior, $unitSystem) : '—' }}</div>
            </div>
            @if ($weighted)
                <flux:input wire:model="{{ $field }}.load" type="text" inputmode="decimal" maxlength="12" autocomplete="off"
                    :label="__('Weight (:unit)', ['unit' => __(FitnessMeasurementUnits::unit('weight', $unitSystem))])" />
            @endif
            @if ($timed)
                <flux:input wire:model="{{ $field }}.duration" type="text" inputmode="numeric" maxlength="4" autocomplete="off" :label="__('Duration (seconds)')" />
            @else
                <flux:input wire:model="{{ $field }}.reps" type="text" inputmode="numeric" maxlength="4" autocomplete="off" :label="__('Reps')" />
            @endif
            <flux:button icon="check" :variant="$completedSet ? 'filled' : 'primary'" class="mt-6 size-11!"
                wire:click="saveSet({{ $set->id }}, {{ $completedSet ? 'true' : 'false' }})" wire:loading.attr="disabled" wire:target="saveSet"
                :aria-label="$completedSet ? __('Save corrections to set :number', ['number' => $set->position]) : __('Complete set :number', ['number' => $set->position])" />
        </div>
        <flux:error :name="$field" />
    @elseif ($completedSet)
        <flux:text>{{ WorkoutSetValues::displayResult($set, $displayUnits) }}</flux:text>
    @endif

    @if ($set->notes !== null)
        <flux:text size="sm" class="whitespace-pre-line wrap-anywhere">{{ $set->notes }}</flux:text>
    @endif
</li>
