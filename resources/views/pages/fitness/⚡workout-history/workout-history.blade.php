@use('App\Support\DateDisplay')
@use('App\Support\ExerciseClassification', 'Classification')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.workouts')" wire:navigate>{{ __('Strength training') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Workout history') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <flux:heading level="1" size="xl">{{ __('Workout history') }}</flux:heading>

    <div class="space-y-3">
        <div class="grid min-w-0 grid-cols-1 items-start gap-3 sm:grid-cols-2">
            <flux:input wire:model.live.debounce.400ms="filterInput.search" maxlength="120" icon="magnifying-glass" :label="__('Search workouts')" />
            <flux:select wire:model.live="filterInput.status" :label="__('Status')">
                <flux:select.option value="completed">{{ __('Completed') }}</flux:select.option>
                <flux:select.option value="cancelled">{{ __('Cancelled') }}</flux:select.option>
                <flux:select.option value="all">{{ __('All past workouts') }}</flux:select.option>
            </flux:select>
            @include('fitness.workout-history-date-filters')
        </div>
        <details wire:ignore.self @if ($filters['program'] !== '' || $filters['exercise'] !== '') open @endif>
            <summary class="w-fit min-h-10 cursor-pointer rounded-md py-2 text-sm font-medium focus-visible:outline-2 focus-visible:outline-accent">{{ __('Program and exercise filters') }}</summary>
            <div class="grid min-w-0 items-start gap-3 pt-2 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <flux:input wire:model.live.debounce.400ms="optionSearch" maxlength="120" icon="magnifying-glass" :label="__('Find filter options')" :placeholder="__('Search by program or exercise name')" />
                </div>
                <flux:select wire:model.live="filterInput.program" :label="__('Workout program')">
                    <flux:select.option value="">{{ __('All programs') }}</flux:select.option>
                    <flux:select.option value="ad_hoc">{{ __('Ad hoc workouts') }}</flux:select.option>
                    <flux:select.option value="deleted">{{ __('Deleted programs') }}</flux:select.option>
                    @foreach ($this->programOptions as $program)
                        <flux:select.option wire:key="history-program-{{ $program->id }}" :value="$program->id">{{ $program->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="filterInput.exercise" :label="__('Exercise')">
                    <flux:select.option value="">{{ __('All exercises') }}</flux:select.option>
                    @foreach ($this->exerciseOptions as $exercise)
                        <flux:select.option wire:key="history-exercise-{{ $exercise->id }}" :value="$exercise->id">
                            {{ $exercise->displayName(app()->getLocale()) }} · {{ __(Classification::EQUIPMENT[$exercise->equipment_type]) }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </details>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p role="status" class="text-sm text-zinc-600 dark:text-zinc-400">{{ trans_choice(':count workout|:count workouts', $this->workouts->total()) }}</p>
            <flux:button size="sm" variant="ghost" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['targets' => 'filterInput,resetFilters,gotoPage,nextPage,previousPage,optionSearch', 'pending' => $filtersPending])
    </div>

    <div class="space-y-3">
        @forelse ($this->workouts as $workout)
            <flux:card wire:key="history-workout-{{ $workout->id }}" class="flex flex-wrap items-start justify-between gap-3 sm:items-center">
                <div class="min-w-0 flex-1 basis-64 space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading level="2" size="lg" class="wrap-anywhere">{{ $workout->name }}</flux:heading>
                        <flux:badge size="sm" :color="$workout->status === 'completed' ? 'emerald' : 'zinc'">
                            {{ $workout->status === 'completed' ? __('Completed') : __('Cancelled') }}
                        </flux:badge>
                    </div>
                    <flux:text size="sm">
                        <time datetime="{{ $workout->workout_date->toDateString() }}">{{ DateDisplay::general($workout->workout_date) }}</time>
                        · <span class="tabular-nums">{{ $workout->elapsedLabel() }}</span>
                    </flux:text>
                    @if ($workout->program_name !== null || $workout->day_name !== null)
                        <flux:text size="sm" class="wrap-anywhere">{{ implode(' · ', array_filter([$workout->program_name, $workout->day_name], fn ($name) => $name !== null)) }}</flux:text>
                    @endif
                    <flux:text size="sm">
                        {{ trans_choice(':count completed exercise|:count completed exercises', $workout->completed_exercises_count) }}
                        · {{ trans_choice(':count completed set|:count completed sets', $workout->completed_sets_count) }}
                    </flux:text>
                </div>
                <div class="flex flex-wrap gap-1">
                    <flux:button size="sm" :href="route('fitness.workouts.show', $workout)" wire:navigate>{{ __('View workout') }}</flux:button>
                    <flux:dropdown align="end">
                        <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :item', ['item' => $workout->name])" />
                        <flux:menu>
                            <flux:menu.item variant="danger" icon="trash" wire:click="confirmDeletion({{ $workout->id }})">{{ __('Delete workout') }}</flux:menu.item>
                        </flux:menu>
                    </flux:dropdown>
                </div>
            </flux:card>
        @empty
            <flux:card class="space-y-2">
                <flux:heading level="2">{{ __('No workouts found') }}</flux:heading>
                <flux:text>{{ __('Completed and cancelled workouts appear here. Try changing or clearing the filters.') }}</flux:text>
            </flux:card>
        @endforelse
        {{ $this->workouts->links() }}
    </div>

    <flux:modal name="delete-workout" wire:close="closeDeletion" class="w-full max-w-lg"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'delete-workout-heading')">
        @if ($deletion !== null)
            <div class="space-y-4">
                <flux:heading level="2" size="lg" id="delete-workout-heading">{{ __('Delete workout?') }}</flux:heading>
                <flux:text class="wrap-anywhere">{{ $deletion['name'] }} · {{ $deletion['date'] }}</flux:text>
                <flux:text>{{ __('This permanently deletes the workout, its exercises and its recorded sets.') }}</flux:text>
                <flux:error name="workout" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="danger" wire:click="deleteWorkout" wire:loading.attr="disabled" wire:target="deleteWorkout">{{ __('Delete workout') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
