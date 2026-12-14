@use('App\Support\DateDisplay')
@use('App\Support\ExerciseClassification', 'Classification')
@use('App\Support\WorkoutSetValues')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.workouts')" wire:navigate>{{ __('Strength training') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.workouts.history')" wire:navigate>{{ __('Workout history') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Exercise history') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 space-y-1">
            <flux:heading level="1" size="xl">{{ __('Exercise history') }}</flux:heading>
            <flux:text class="wrap-anywhere">{{ $this->exercise->displayName(app()->getLocale()) }}</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('fitness.workouts.progression', ['exercise' => $this->exercise->id])" icon="chart-bar" wire:navigate>{{ __('Workout progression') }}</flux:button>
            <flux:button :href="route('fitness.workouts.records', ['exercise' => $this->exercise->id])" icon="trophy" wire:navigate>{{ __('Personal records') }}</flux:button>
        </div>
    </header>

    <div class="space-y-2">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            @include('fitness.workout-history-date-filters')
        </div>
        <div class="flex flex-wrap justify-between gap-2">
            @include('fitness.filter-feedback', ['targets' => 'filterInput,resetFilters,gotoPage,nextPage,previousPage', 'pending' => $filtersPending])
            <flux:button size="sm" variant="ghost" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
        </div>
    </div>

    <div class="space-y-3">
        @forelse ($this->performances as $entry)
            @php($workout = $entry->workoutSession)
            <flux:card wire:key="exercise-performance-{{ $entry->id }}" class="min-w-0 space-y-3">
                <header class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 space-y-1">
                        <flux:heading level="2" size="lg" class="wrap-anywhere">{{ $workout->name }}</flux:heading>
                        <flux:text size="sm" class="wrap-anywhere">
                            <time datetime="{{ $workout->workout_date->toDateString() }}">{{ DateDisplay::general($workout->workout_date) }}</time>
                            · {{ $entry->displayName(app()->getLocale()) }}
                        </flux:text>
                        <flux:text size="sm" class="wrap-anywhere">
                            {{ __(Classification::EQUIPMENT[$entry->equipment_type]) }}
                            @if ($entry->load_convention !== null)
                                · {{ __(Classification::LOADS[$entry->load_convention]['label']) }}
                            @endif
                        </flux:text>
                    </div>
                    <flux:button size="sm" :href="route('fitness.workouts.show', $workout)" wire:navigate>{{ __('View workout') }}</flux:button>
                </header>
                <ol class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-white/10 dark:border-white/10">
                    @foreach ($entry->sets as $set)
                        <li wire:key="exercise-performance-set-{{ $set->id }}" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <span>{{ __('Set :number', ['number' => $set->position]) }}</span>
                                <flux:badge size="sm">{{ $set->set_type === 'warmup' ? __('Warm-up') : __('Working set') }}</flux:badge>
                            </div>
                            <span class="font-medium tabular-nums">{{ WorkoutSetValues::displayResult($set, $this->unitSystem) }}</span>
                        </li>
                    @endforeach
                </ol>
            </flux:card>
        @empty
            <flux:card class="space-y-2">
                <flux:heading level="2">{{ __('No recorded performance') }}</flux:heading>
                <flux:text>{{ __('Completed sets for this exercise appear here after you finish a workout. Try changing the date filters if needed.') }}</flux:text>
            </flux:card>
        @endforelse
        {{ $this->performances->links() }}
    </div>
</section>
