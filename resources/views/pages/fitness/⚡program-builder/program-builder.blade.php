@use('App\Support\ExerciseClassification', 'Classification')
@use('App\Support\FitnessMeasurementUnits')
@use('App\Support\WorkoutPrescription')
@use('App\Models\WorkoutProgram')
@use('App\Models\WorkoutProgramDay')

@php
    $program = $this->program;
    $archived = $program->archived_at !== null;
    $stale = $program->revision !== $revision;
    $canSort = ! $archived && ! $stale;
@endphp

<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-6" x-data="workoutDraftGuard('closeEditor')"
    x-on:click.capture="const opener = $event.target.closest('[data-open-program-form]'); if (opener) returnFocus = opener.closest('ui-dropdown')?.querySelector('button') ?? opener"
    x-on:close.capture="handleEditorClose($event); if ($event.target.matches('dialog') && $event.target.parentElement.hasAttribute('data-program-form')) $nextTick(() => (returnFocus ?? document.querySelector('[data-open-program-form]'))?.focus())"
    x-on:livewire:navigate.window="guardNavigation($event)"
    x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Dashboard') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.programs')" wire:navigate>{{ __('Workout Programs') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Program builder') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-2">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading level="1" size="xl" class="wrap-anywhere">{{ $program->name }}</flux:heading>
                @if ($archived)
                    <flux:badge>{{ __('Archived') }}</flux:badge>
                @endif
            </div>
            @if ($program->description !== null)
                <flux:text class="whitespace-pre-line wrap-anywhere">{{ $program->description }}</flux:text>
            @endif
        </div>
        @unless ($archived)
            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" variant="ghost" data-open-program-form wire:click="editProgram" :disabled="$stale">{{ __('Edit program') }}</flux:button>
                <flux:button size="sm" variant="primary" icon="plus" data-open-program-form wire:click="editDay" :disabled="$stale || $program->days->count() >= WorkoutProgram::MAX_DAYS">{{ __('Add day') }}</flux:button>
            </div>
        @endunless
    </header>

    @if ($archived)
        <flux:text>{{ __('Restore this program from Workout Programs to edit it.') }}</flux:text>
    @elseif ($stale)
        <div role="status" class="flex flex-wrap items-center gap-3">
            <flux:text>{{ __('This program changed elsewhere. Reload the program before saving.') }}</flux:text>
            <flux:button size="sm" x-on:click="requestDiscard('reloadProgram')">{{ __('Reload program') }}</flux:button>
        </div>
    @endif
    <flux:error name="program" />
    <flux:error name="startWorkout" />

    <div x-data="workoutOrdering" x-on:online.window="reconcileOrder()" x-bind:data-ordering-blocked="orderingBlocked() ? '' : null">
        <div role="status" class="sr-only" x-text="reorderBusy ? @js(__('Saving workout order…')) : ''"></div>
        <div role="alert" x-cloak x-show="reorderInterrupted" class="mb-3 flex flex-wrap items-center gap-3">
            <flux:text x-show="recoveryNeeded">{{ __('The order could not be confirmed. Reload the program to check the saved order.') }}</flux:text>
            <flux:text x-show="!recoveryNeeded">{{ __('The order update was interrupted. The saved order is shown.') }}</flux:text>
            @if ($canSort)
                <flux:button type="button" size="sm" x-show="recoveryNeeded" x-bind:disabled="reconcilingOrder" x-on:click="requestDiscard('reloadProgram')">{{ __('Reload program') }}</flux:button>
            @endif
        </div>

        <div class="space-y-5" data-workout-sort x-bind:aria-busy="reorderBusy"
            @unless ($archived)
                wire:sort.ghost="sortDay" wire:sort:config="sortOptions('[data-workout-day-grip]')"
            @endunless
        >
            @forelse ($program->days as $day)
                @php
                    $hasMultipleExercises = $day->exercises->count() > 1;
                @endphp

                <flux:card wire:key="program-day-{{ $day->id }}" wire:sort:item="{{ $day->id }}" data-sort-position="{{ $day->position }}" class="min-w-0 p-0!">
                    <header class="grid min-w-0 gap-3 rounded-t-[inherit] border-b border-zinc-200 bg-zinc-50 px-3 py-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start sm:gap-5 sm:px-5 sm:py-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex min-w-0 items-start gap-3">
                            @if ($canSort && $program->days->count() > 1)
                                <x-workout-sort-handle data-workout-day-grip class="inset-ring inset-ring-zinc-900/10 dark:inset-ring-white/15" />
                            @endif
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:heading level="2" size="lg" class="text-xl! font-semibold! wrap-anywhere">{{ $day->name }}</flux:heading>
                                    @if ($day->weekday !== null)
                                        <flux:badge size="sm" color="zinc">{{ __(WorkoutProgramDay::WEEKDAYS[$day->weekday]) }}</flux:badge>
                                    @endif
                                </div>
                                <flux:text size="sm">{{ trans_choice(':count exercise|:count exercises', $day->exercises->count()) }} · {{ trans_choice(':count planned set|:count planned sets', $day->exercises->sum('planned_sets')) }}</flux:text>
                                @if ($day->notes !== null)
                                    <flux:text class="whitespace-pre-line wrap-anywhere">{{ $day->notes }}</flux:text>
                                @endif
                            </div>
                        </div>
                        @unless ($archived)
                            <div wire:sort:ignore class="flex flex-wrap items-center justify-end gap-1">
                                <flux:dropdown align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :item', ['item' => $day->name])" :disabled="$stale" />
                                    <flux:menu>
                                        <flux:menu.item icon="pencil-square" data-open-program-form wire:click="editDay({{ $day->id }})">{{ __('Edit day') }}</flux:menu.item>
                                        <flux:menu.item icon="chevron-up" :aria-label="__('Move :item up', ['item' => $day->name])" wire:click="moveDay({{ $day->id }}, 'up')" :disabled="$loop->first" x-bind:disabled="@js($loop->first) || orderingBlocked()">{{ __('Move up') }}</flux:menu.item>
                                        <flux:menu.item icon="chevron-down" :aria-label="__('Move :item down', ['item' => $day->name])" wire:click="moveDay({{ $day->id }}, 'down')" :disabled="$loop->last" x-bind:disabled="@js($loop->last) || orderingBlocked()">{{ __('Move down') }}</flux:menu.item>
                                        <flux:menu.item icon="trash" wire:click="removeDay({{ $day->id }})" wire:confirm="{{ __('Remove this day and its exercise prescriptions?') }}">{{ __('Remove day') }}</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                                <flux:button size="sm" icon="plus" data-open-program-form wire:click="addExercise({{ $day->id }})" :disabled="$stale || $day->exercises->count() >= WorkoutProgramDay::MAX_EXERCISES">{{ __('Add exercise') }}</flux:button>
                                @if ($day->exercises->isNotEmpty())
                                    <flux:button size="sm" icon="play" variant="primary" wire:click="startWorkout({{ $day->id }})" wire:loading.attr="disabled" wire:target="startWorkout" :disabled="$stale">{{ __('Start workout') }}</flux:button>
                                @endif
                            </div>
                        @endunless
                    </header>

                    <ul @class([
                        'mx-3 pt-3 ps-4 sm:mx-5 sm:pt-4 sm:ps-6',
                        'pb-5 sm:pb-6' => $hasMultipleExercises,
                        'pb-3 sm:pb-4' => ! $hasMultipleExercises,
                    ]) data-workout-sort
                        @unless ($archived)
                            wire:sort.ghost="sortExercise" wire:sort:group-id="{{ $day->id }}" wire:sort:config="sortOptions('[data-workout-exercise-grip]')"
                        @endunless
                    >
                        @forelse ($day->exercises as $entry)
                            @php
                                $exercise = $entry->exercise;
                                $exerciseName = $exercise?->displayName(app()->getLocale()) ?? __('Unavailable exercise');
                                $unavailable = $exercise === null || $exercise->archived_at !== null;
                                $needsReview = $exercise !== null && $exercise->recordingConfiguration() !== $entry->recordingConfiguration();
                                $entryLoad = Classification::LOADS[$entry->load_convention]['label'] ?? null;
                            @endphp
                            <li wire:key="program-entry-{{ $entry->id }}" wire:sort:item="{{ $entry->id }}" data-sort-position="{{ $entry->position }}" @class([
                                'flex min-w-0 flex-wrap items-start justify-between gap-3 border-t border-zinc-200 pt-3 first:border-t-0 first:pt-0 dark:border-white/10',
                                'pb-3' => $hasMultipleExercises,
                            ])>
                                <div class="flex min-w-0 flex-1 basis-48 items-start gap-1">
                                    @if ($canSort && $hasMultipleExercises)
                                        <x-workout-sort-handle data-workout-exercise-grip />
                                    @endif
                                    <div class="min-w-0 space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <flux:heading level="3" class="wrap-anywhere">{{ $exerciseName }}</flux:heading>
                                            @if ($unavailable)
                                                <flux:badge size="sm" color="amber">{{ __('Unavailable for new selection') }}</flux:badge>
                                            @endif
                                            @if ($needsReview)
                                                <flux:badge size="sm" color="amber">{{ __('Recording configuration needs review') }}</flux:badge>
                                            @endif
                                        </div>
                                        <flux:text size="sm">{{ __(Classification::EQUIPMENT[$entry->equipment_type]) }}{{ $entryLoad === null ? '' : ' · '.__($entryLoad) }}</flux:text>
                                        <flux:text>
                                            {{ trans_choice(':count planned set|:count planned sets', $entry->planned_sets) }}
                                            · {{ match (true) {
                                                $entry->tracking_mode === 'duration' => __(':seconds s per set', ['seconds' => $entry->planned_duration_seconds]),
                                                $entry->planned_reps_min === $entry->planned_reps_max => __(':count reps', ['count' => $entry->planned_reps_min]),
                                                default => __(':min–:max reps', ['min' => $entry->planned_reps_min, 'max' => $entry->planned_reps_max]),
                                            } }}
                                            @if ($entry->planned_load_kg !== null)
                                                · {{ FitnessMeasurementUnits::forDisplay($entry->planned_load_kg, 'weight', $this->units, WorkoutPrescription::LOAD_BOUNDS) }} {{ __(FitnessMeasurementUnits::unit('weight', $this->units)) }}
                                            @endif
                                            @if ($entry->rest_seconds !== null)
                                                · {{ __(':seconds s rest', ['seconds' => $entry->rest_seconds]) }}
                                            @endif
                                        </flux:text>
                                        @if ($entry->notes !== null)
                                            <flux:text size="sm" class="whitespace-pre-line wrap-anywhere">{{ $entry->notes }}</flux:text>
                                        @endif
                                    </div>
                                </div>
                                <div wire:sort:ignore class="flex flex-wrap items-center gap-1">
                                    @if ($exercise !== null)
                                        <flux:button size="sm" variant="ghost" wire:click="showEntryDetails({{ $day->id }}, {{ $entry->id }})">{{ __('View details') }}</flux:button>
                                    @endif
                                    @unless ($archived)
                                        <flux:dropdown align="end">
                                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :item', ['item' => $exerciseName])" :disabled="$stale" />
                                            <flux:menu>
                                                <flux:menu.item icon="pencil-square" data-open-program-form wire:click="editExercise({{ $day->id }}, {{ $entry->id }})">{{ __('Edit prescription') }}</flux:menu.item>
                                                <flux:menu.item icon="chevron-up" :aria-label="__('Move :item up', ['item' => $exerciseName])" wire:click="moveExercise({{ $day->id }}, {{ $entry->id }}, 'up')" :disabled="$loop->first" x-bind:disabled="@js($loop->first) || orderingBlocked()">{{ __('Move up') }}</flux:menu.item>
                                                <flux:menu.item icon="chevron-down" :aria-label="__('Move :item down', ['item' => $exerciseName])" wire:click="moveExercise({{ $day->id }}, {{ $entry->id }}, 'down')" :disabled="$loop->last" x-bind:disabled="@js($loop->last) || orderingBlocked()">{{ __('Move down') }}</flux:menu.item>
                                                @if ($needsReview && ! $unavailable)
                                                    <flux:menu.item icon="arrow-path" data-open-program-form wire:click="refreshExercise({{ $day->id }}, {{ $entry->id }})">{{ __('Review catalog changes') }}</flux:menu.item>
                                                @endif
                                                <flux:menu.item icon="arrows-right-left" data-open-program-form wire:click="replaceExercise({{ $day->id }}, {{ $entry->id }})">{{ __('Replace exercise') }}</flux:menu.item>
                                                <flux:menu.item icon="trash" wire:click="removeExercise({{ $day->id }}, {{ $entry->id }})" wire:confirm="{{ __('Remove this exercise prescription?') }}">{{ __('Remove exercise') }}</flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    @endunless
                                </div>
                            </li>
                        @empty
                            <li><flux:text>{{ __('No exercises planned for this day.') }}</flux:text></li>
                        @endforelse
                    </ul>
                </flux:card>
            @empty
                <flux:card>
                    <flux:heading level="2">{{ __('No workout days yet') }}</flux:heading>
                    <flux:text>{{ __('Workout days and prescriptions will appear here as you build the program.') }}</flux:text>
                </flux:card>
            @endforelse
        </div>
    </div>

    @include('fitness.program-builder-dialogs')

    <flux:modal name="program-exercise-details" wire:close="closeDetails" class="w-full max-w-2xl">
        @if ($editor === null && $this->detailExercise !== null)
            <x-exercise-details :exercise="$this->detailExercise" wire:key="program-exercise-details-{{ $detailsId }}" />
        @endif
    </flux:modal>
</section>
