@use('App\Support\ExerciseClassification', 'Classification')
@use('App\Support\FitnessMeasurementUnits')
@use('App\Support\WorkoutPrescription')

@php
    $exerciseName = $entry->displayName(app()->getLocale());
    $load = Classification::LOADS[$entry->load_convention] ?? null;
@endphp

<flux:card wire:key="workout-entry-{{ $entry->id }}" wire:sort:item="{{ $entry->id }}" data-sort-position="{{ $entry->position }}" class="min-w-0 space-y-3 p-3! sm:p-5!">
    <header class="flex flex-wrap items-start justify-between gap-2">
        <div class="flex min-w-0 flex-1 basis-44 items-start gap-2">
            @if ($canSort)
                <x-workout-sort-handle data-workout-exercise-grip />
            @endif
            <div class="min-w-0 space-y-1">
                <flux:heading level="2" size="lg" class="wrap-anywhere">{{ $exerciseName }}</flux:heading>
                <flux:text size="sm" class="wrap-anywhere">
                    {{ __(Classification::EQUIPMENT[$entry->equipment_type]) }}{{ $load ? ' · '.__($load['label']) : '' }}
                    @unless ($active) · {{ __(Classification::TRACKING[$entry->tracking_mode]) }} @endunless
                </flux:text>
                @if ($entry->planned_sets !== null)
                    <flux:text size="sm" class="wrap-anywhere">
                        {{ trans_choice(':count planned set|:count planned sets', $entry->planned_sets) }}
                        · {{ match (true) {
                            $entry->planned_duration_seconds !== null => __(':seconds s per set', ['seconds' => $entry->planned_duration_seconds]),
                            $entry->planned_reps_min === $entry->planned_reps_max => __(':count reps', ['count' => $entry->planned_reps_min]),
                            default => __(':min–:max reps', ['min' => $entry->planned_reps_min, 'max' => $entry->planned_reps_max]),
                        } }}
                        @if ($entry->planned_load_kg !== null)
                            · {{ FitnessMeasurementUnits::forDisplay($entry->planned_load_kg, 'weight', $displayUnits, WorkoutPrescription::LOAD_BOUNDS) }} {{ __(FitnessMeasurementUnits::unit('weight', $displayUnits)) }}
                        @endif
                        @if ($entry->rest_seconds !== null)
                            · {{ __(':seconds s rest', ['seconds' => $entry->rest_seconds]) }}
                        @endif
                    </flux:text>
                @endif
            </div>
        </div>
        <div wire:sort:ignore class="flex flex-wrap items-center gap-1">
            @if ($entry->exercise !== null)
                <flux:button size="sm" variant="ghost" wire:click="showSessionExerciseDetails({{ $entry->id }})">{{ __('View details') }}</flux:button>
            @endif
            @if ($canEdit || $canCorrect || $entry->exercise !== null)
                <flux:dropdown align="end">
                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :item', ['item' => $exerciseName])" />
                    <flux:menu>
                        @if ($entry->exercise !== null)
                            <flux:menu.item icon="clock" :href="route('fitness.workouts.exercises.history', $entry->exercise)" wire:navigate>{{ __('Exercise history') }}</flux:menu.item>
                        @endif
                        @if ($canEdit)
                            <flux:menu.item icon="pencil-square" wire:click="openWorkoutDetails('exercise', {{ $entry->id }})">{{ __('Edit exercise notes') }}</flux:menu.item>
                            <flux:menu.item icon="chevron-up" wire:click="moveExercise({{ $entry->id }}, 'up')" :disabled="$loop->first" x-bind:disabled="{{ $loop->first ? 'true' : 'false' }} || orderingBlocked()">{{ __('Move up') }}</flux:menu.item>
                            <flux:menu.item icon="chevron-down" wire:click="moveExercise({{ $entry->id }}, 'down')" :disabled="$loop->last" x-bind:disabled="{{ $loop->last ? 'true' : 'false' }} || orderingBlocked()">{{ __('Move down') }}</flux:menu.item>
                            <flux:menu.separator />
                            <flux:menu.item variant="danger" icon="trash"
                                x-on:click="$wire.requestRemoveExercise({{ $entry->id }}, hasSetDrafts([{{ implode(', ', $entry->sets->modelKeys()) }}]))"
                                wire:loading.attr="disabled" wire:target="requestRemoveExercise">{{ __('Remove exercise') }}</flux:menu.item>
                        @elseif ($canCorrect)
                            <flux:menu.item icon="pencil-square" wire:click="openCorrection('exercise', {{ $entry->id }})">{{ __('Edit exercise notes') }}</flux:menu.item>
                        @endif
                    </flux:menu>
                </flux:dropdown>
            @endif
        </div>
    </header>

    @if ($load !== null && $canEdit)
        <flux:text size="sm">{{ __($load['description']) }}</flux:text>
    @endif
    @if (! $active && $entry->exercise === null)
        <flux:text size="sm">{{ __('Catalog instructions are unavailable.') }}</flux:text>
    @endif
    @foreach ([$entry->prescription_notes, $entry->notes] as $note)
        @if ($note !== null)
            <flux:text size="sm" class="whitespace-pre-line wrap-anywhere">{{ $note }}</flux:text>
        @endif
    @endforeach

    <details wire:ignore.self open wire:sort:ignore class="min-w-0 border-t border-zinc-200 pt-2 dark:border-white/10">
        <summary class="min-h-10 cursor-pointer rounded-md px-1 py-2 text-sm font-medium focus-visible:outline-2 focus-visible:outline-accent">
            {{ trans_choice(':count set|:count sets', $entry->sets->count()) }}
        </summary>
        <ol class="min-w-0 divide-y divide-zinc-200 dark:divide-white/10">
            @foreach ($entry->sets as $set)
                @include('fitness.workout-session-set', ['prior' => $previous[$set->position.':'.$set->set_type] ?? null])
            @endforeach
        </ol>
        @if ($canEdit)
            <flux:button size="sm" icon="plus" class="mt-2 min-h-11" wire:click="addSet({{ $entry->id }})" wire:loading.attr="disabled" wire:target="addSet" :disabled="$entry->sets->count() >= $entry::MAX_SETS">{{ __('Add set') }}</flux:button>
        @endif
    </details>
</flux:card>
