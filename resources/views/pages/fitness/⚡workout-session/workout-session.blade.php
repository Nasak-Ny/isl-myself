@use('App\Support\DateDisplay')
@use('App\Models\WorkoutSession')

@php
    $workout = $this->workout;
    $active = $workout->status === 'active';
    $stale = $workout->revision !== $revision || $this->currentUnits !== $unitSystem;
    $canCorrect = $workout->status === 'completed' && $workout->revision === $revision;
    $displayUnits = $active ? $unitSystem : $this->currentUnits;
    $sets = $workout->exercises->flatMap(fn ($exercise) => $exercise->sets);
    $completed = $sets->where('status', 'completed')->count();
    $completedExercises = $workout->exercises->filter(fn ($exercise) => $exercise->sets->contains('status', 'completed'))->count();
    $pending = $sets->where('status', 'pending')->count();
    $skipped = $sets->where('status', 'skipped')->count();
@endphp

<section x-data="workoutDraftGuard('closeWorkoutDetails')" x-on:close.capture="handleEditorClose($event)"
    class="mx-auto w-full max-w-4xl min-w-0">
    <div x-data="workoutLogging" x-on:beforeunload.window="guardWorkoutUnload($event)" x-on:livewire:navigate.window="guardWorkoutNavigation($event)"
        x-effect="syncWorkoutClock($wire.$get('serverClock'))" x-on:visibilitychange.document="advanceWorkoutClock()"
        class="flex min-w-0 flex-col gap-4 @if ($active) pb-28 @endif">
        <flux:breadcrumbs class="flex-wrap">
            <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item :href="route('fitness.workouts')" wire:navigate>{{ __('Strength training') }}</flux:breadcrumbs.item>
            @unless ($active)
                <flux:breadcrumbs.item :href="route('fitness.workouts.history')" wire:navigate>{{ __('Workout history') }}</flux:breadcrumbs.item>
            @endunless
            <flux:breadcrumbs.item aria-current="page">{{ $active ? __('Workout in progress') : __('Workout summary') }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1 basis-52 space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:badge :color="match ($workout->status) { 'active' => 'emerald', 'completed' => 'emerald', default => 'zinc' }" size="sm">
                        {{ match ($workout->status) { 'active' => __('In progress'), 'completed' => __('Completed'), default => __('Cancelled') } }}
                    </flux:badge>
                    <flux:text size="sm">{{ DateDisplay::general($workout->workout_date) }}</flux:text>
                </div>
                <flux:heading level="1" size="xl" class="wrap-anywhere">{{ $workout->name }}</flux:heading>
                @if ($workout->program_name !== null)
                    <flux:text size="sm" class="wrap-anywhere">{{ $workout->program_name }} · {{ $workout->day_name }}</flux:text>
                @endif
            </div>
            @if ($active && ! $stale)
                <div class="flex flex-wrap gap-2">
                    <flux:dropdown align="end">
                        <flux:button size="sm" icon="ellipsis-horizontal" :aria-label="__('Workout actions')" />
                        <flux:menu>
                            <flux:menu.item icon="pencil-square" wire:click="openWorkoutDetails">{{ __('Edit workout details') }}</flux:menu.item>
                            <flux:menu.item icon="x-mark" wire:click="reviewWorkout('cancel')">{{ __('Cancel workout') }}</flux:menu.item>
                        </flux:menu>
                    </flux:dropdown>
                    <flux:button size="sm" variant="primary" icon="flag" wire:click="reviewWorkout('finish')">{{ __('Finish workout') }}</flux:button>
                </div>
            @elseif ($canCorrect)
                <flux:button size="sm" icon="pencil-square" wire:click="openCorrection">{{ __('Correct workout') }}</flux:button>
            @endif
        </header>

        @if (session()->has('workoutNotice'))
            <flux:callout icon="information-circle">{{ session('workoutNotice') }}</flux:callout>
        @endif

        <dl class="grid grid-cols-3 gap-2 rounded-xl border border-zinc-200 px-3 py-3 text-sm sm:px-4 dark:border-white/10">
            <div class="space-y-1">
                <dt class="text-xs text-zinc-600 dark:text-zinc-400">{{ __('Elapsed time') }}</dt>
                <dd class="font-semibold tabular-nums" @if ($active) x-text="elapsed()" @endif>{{ $workout->elapsedLabel() }}</dd>
            </div>
            <div class="space-y-1">
                <dt class="text-xs text-zinc-600 dark:text-zinc-400">{{ __('Completed sets') }}</dt>
                <dd class="font-semibold tabular-nums">{{ $completed }}@if ($active) <span class="font-normal text-zinc-500">/ {{ $sets->count() }}</span>@endif</dd>
            </div>
            <div class="space-y-1">
                <dt class="text-xs text-zinc-600 dark:text-zinc-400">{{ $active ? __('Exercises') : __('Completed exercises') }}</dt>
                <dd class="font-semibold tabular-nums">{{ $active ? $workout->exercises->count() : $completedExercises }}</dd>
            </div>
        </dl>

        @if ($workout->notes !== null)
            <flux:text class="whitespace-pre-line wrap-anywhere">{{ $workout->notes }}</flux:text>
        @endif

        @if ($stale && ($active || $workout->status === 'completed'))
            <div role="alert" class="flex flex-wrap items-center gap-2">
                <flux:text>{{ __('This workout changed elsewhere. Reload the workout before saving.') }}</flux:text>
                <flux:button size="sm" x-on:click="{{ $active ? "requestDraftAction('reloadWorkout')" : "requestDiscard('reloadWorkout')" }}">{{ __('Reload workout') }}</flux:button>
            </div>
        @endif
        <flux:error name="workout" />
        <div role="alert" x-show="setSaveInterrupted" x-cloak class="flex flex-wrap items-center gap-2">
            <flux:text>{{ __('The set save could not be confirmed. Check the saved workout before retrying.') }}</flux:text>
            <flux:button size="sm" x-on:click="checkSavedWorkout()">{{ __('Check saved workout') }}</flux:button>
        </div>

        <div x-data="workoutOrdering('reloadWorkout')" x-on:online.window="reconcileOrder()" x-bind:data-ordering-blocked="orderingBlocked() ? '' : null">
            <div role="status" class="sr-only" x-text="reorderBusy ? @js(__('Saving workout order…')) : ''"></div>
            <div role="alert" x-cloak x-show="reorderInterrupted" class="mb-3 flex flex-wrap items-center gap-2">
                <flux:text x-show="recoveryNeeded">{{ __('The order could not be confirmed. Reload the workout to check the saved order.') }}</flux:text>
                <flux:text x-show="!recoveryNeeded">{{ __('The order update was interrupted. The saved order is shown.') }}</flux:text>
                @if (! $stale && $active)
                    <flux:button size="sm" x-show="recoveryNeeded" x-bind:disabled="reconcilingOrder" x-on:click="requestDraftAction('reloadWorkout')">{{ __('Reload workout') }}</flux:button>
                @endif
            </div>
            <div class="space-y-4" data-workout-sort x-bind:aria-busy="reorderBusy"
                @if ($active)
                    wire:sort.ghost="sortExercise" wire:sort:config="sortOptions('[data-workout-exercise-grip]')"
                @endif
            >
                @forelse ($workout->exercises as $entry)
                    @include('fitness.workout-session-exercise', [
                        'canEdit' => $active && ! $stale,
                        'canSort' => $active && ! $stale && $workout->exercises->count() > 1,
                        'previous' => $active ? ($this->previousSets[$entry->id] ?? []) : [],
                    ])
                @empty
                    <flux:card class="space-y-2">
                        <flux:heading level="2">{{ __('No exercises yet') }}</flux:heading>
                        @if ($active)
                            <flux:text>{{ __('Add an exercise to start logging your sets.') }}</flux:text>
                        @endif
                    </flux:card>
                @endforelse
            </div>
        </div>

        @if ($active && ! $stale)
            <div class="flex flex-wrap justify-between gap-2">
                <flux:button icon="plus" wire:click="openPicker" :disabled="$workout->exercises->count() >= WorkoutSession::MAX_EXERCISES">{{ __('Add exercise') }}</flux:button>
                @if ($workout->exercises->isNotEmpty())
                    <flux:button variant="primary" icon="flag" wire:click="reviewWorkout('finish')" class="min-h-11">{{ __('Finish workout') }}</flux:button>
                @endif
            </div>

            <aside x-cloak x-show="remaining() > 0" class="pointer-events-none fixed inset-x-3 bottom-20 z-20 sm:inset-x-auto sm:right-6 sm:bottom-6">
                <div class="pointer-events-auto flex flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200 bg-white p-3 shadow-md dark:border-white/10 dark:bg-zinc-800">
                    <div class="min-w-0">
                        <flux:text size="sm">{{ __('Rest timer') }}</flux:text>
                        <span class="font-semibold tabular-nums" aria-label="{{ __('Rest remaining') }}" x-text="restLabel()"></span>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <flux:button size="sm" class="min-h-11" wire:click="adjustRest(-15)" wire:loading.attr="disabled" wire:target="adjustRest" :aria-label="__('Subtract 15 seconds')">−15</flux:button>
                        <flux:button size="sm" class="min-h-11" wire:click="adjustRest(15)" wire:loading.attr="disabled" wire:target="adjustRest" :aria-label="__('Add 15 seconds')">+15</flux:button>
                        <flux:button size="sm" variant="ghost" class="min-h-11" wire:click="adjustRest(0)" wire:loading.attr="disabled" wire:target="adjustRest">{{ __('Skip rest') }}</flux:button>
                    </div>
                </div>
            </aside>
        @elseif (! $active)
            <flux:button :href="route('fitness.workouts.history')" wire:navigate class="self-start">{{ __('Back to workout history') }}</flux:button>
        @endif

        @include('fitness.workout-session-dialogs')
    </div>
</section>
