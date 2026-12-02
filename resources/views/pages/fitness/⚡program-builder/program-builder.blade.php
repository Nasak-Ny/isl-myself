@use('App\Support\ExerciseClassification', 'Classification')
@use('App\Support\FitnessMeasurementUnits')
@use('App\Support\WorkoutPrescription')
@use('App\Models\WorkoutProgram')
@use('App\Models\WorkoutProgramDay')

@php
    $program = $this->program;
    $archived = $program->archived_at !== null;
    $stale = $program->revision !== $revision;
    $busy = $editor !== null || $stale;
@endphp

<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-6" x-data
    x-on:program-editor-opened.window="$nextTick(() => { const panel = document.getElementById('program-editor'); panel?.scrollIntoView({ block: 'start' }); panel?.focus({ preventScroll: true }); })"
    x-on:livewire:navigate.window="if ($wire.editor && ! confirm(@js(__('Discard unsaved program changes?')))) $event.preventDefault()"
    x-on:beforeunload.window="if ($wire.editor) { $event.preventDefault(); $event.returnValue = ''; }">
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
                <flux:button size="sm" variant="ghost" wire:click="editProgram" :disabled="$busy">{{ __('Edit program') }}</flux:button>
                <flux:button size="sm" variant="primary" icon="plus" wire:click="editDay" :disabled="$busy || $program->days->count() >= WorkoutProgram::MAX_DAYS">{{ __('Add day') }}</flux:button>
            </div>
        @endunless
    </header>

    @if ($archived)
        <flux:text>{{ __('Restore this program from Workout Programs to edit it.') }}</flux:text>
    @elseif ($stale)
        <div role="status" class="flex flex-wrap items-center gap-3">
            <flux:text>{{ __('This program changed elsewhere. Reload the program before saving.') }}</flux:text>
            @if ($editor !== null)
                <flux:button size="sm" wire:click="reloadProgram" wire:confirm="{{ __('Discard unsaved program changes?') }}">{{ __('Reload program') }}</flux:button>
            @else
                <flux:button size="sm" wire:click="reloadProgram">{{ __('Reload program') }}</flux:button>
            @endif
        </div>
    @endif
    <flux:error name="program" />

    @if ($editor !== null)
        <flux:card id="program-editor" tabindex="-1" class="min-w-0 scroll-mt-20 space-y-5 border-emerald-600/25!">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0 space-y-1">
                    <flux:heading level="2" size="lg">{{ match($editor) {
                        'program' => __('Edit program'),
                        'day' => $dayId === null ? __('Add day') : __('Edit day'),
                        default => $entryId === null ? __('Add exercise') : __('Edit prescription'),
                    } }}</flux:heading>
                    <flux:text size="sm">{{ __('Changes are saved when you submit the editor.') }}</flux:text>
                </div>
                <flux:button size="sm" variant="ghost" wire:click="closeEditor" wire:confirm="{{ __('Discard unsaved program changes?') }}">{{ __('Cancel') }}</flux:button>
            </div>
            @if ($editor === 'program')
                <form wire:submit="saveProgram" class="space-y-4">
                    <flux:error name="programDraft" />
                    <flux:input wire:model="programDraft.name" :label="__('Program name')" maxlength="120" required />
                    <flux:textarea wire:model="programDraft.description" :label="__('Description')" :badge="__('Optional')" rows="3" maxlength="2000" />
                    <flux:button type="submit" variant="primary">{{ __('Save program') }}</flux:button>
                </form>
            @elseif ($editor === 'day')
                <form wire:submit="saveDay" class="space-y-4">
                    <flux:error name="dayDraft" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="dayDraft.name" :label="__('Day name')" maxlength="120" required />
                        <flux:select wire:model="dayDraft.weekday" :label="__('Weekday')" :badge="__('Optional')">
                            <flux:select.option value="">{{ __('Unassigned') }}</flux:select.option>
                            @foreach (WorkoutProgramDay::WEEKDAYS as $dayNumber => $weekday)
                                <flux:select.option :value="$dayNumber">{{ __($weekday) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <flux:textarea wire:model="dayDraft.notes" :label="__('Notes')" :badge="__('Optional')" rows="2" maxlength="2000" />
                    <flux:button type="submit" variant="primary">{{ __('Save day') }}</flux:button>
                </form>
            @else
                @if ($recording !== null)
                    @include('fitness.program-prescription-form')
                    <flux:separator />
                @endif
                @unless ($pickerOpen)
                    <flux:button size="sm" variant="ghost" icon="magnifying-glass" wire:click="openPicker">{{ __('Browse exercises') }}</flux:button>
                @else
                    <div class="space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <flux:heading level="3">{{ __('Choose an exercise') }}</flux:heading>
                            @if ($recording !== null)
                                <flux:button size="sm" variant="ghost" wire:click="closePicker">{{ __('Close picker') }}</flux:button>
                            @endif
                        </div>
                        @include('fitness.exercise-catalog-filters', ['includeArchived' => false])
                        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                            <p role="status" class="text-sm text-zinc-600 dark:text-zinc-400">{{ trans_choice(':count exercise|:count exercises', $this->exerciseOptions->total()) }}</p>
                            @include('fitness.filter-feedback', ['targets' => 'filterInput,resetFilters,gotoPage,nextPage,previousPage', 'pending' => $filtersPending])
                        </div>
                        <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                            @forelse ($this->exerciseOptions as $option)
                                <li wire:key="picker-exercise-{{ $option->id }}" class="flex min-w-0 flex-wrap items-center justify-between gap-3 py-3">
                                    <div class="min-w-0 flex-1 basis-44 space-y-1">
                                        <flux:heading class="wrap-anywhere">{{ $option->displayName(app()->getLocale()) }}</flux:heading>
                                        <flux:text size="sm" class="wrap-anywhere">{{ __(Classification::EQUIPMENT[$option->equipment_type]) }} · {{ $option->muscles->where('role', 'primary')->map(fn ($muscle) => __(Classification::MUSCLES[$muscle->muscle_key]))->implode(' · ') }}</flux:text>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1">
                                        <flux:button size="sm" variant="ghost" wire:click="showCatalogDetails({{ $option->id }})">{{ __('View details') }}</flux:button>
                                        <flux:button size="sm" wire:click="chooseExercise({{ $option->id }})" :aria-label="__('Choose :exercise', ['exercise' => $option->displayName(app()->getLocale())])">{{ __('Choose') }}</flux:button>
                                    </div>
                                </li>
                            @empty
                                <li class="py-3"><flux:text>{{ __('No exercises found') }}. {{ __('Try another search or clear your filters.') }}</flux:text></li>
                            @endforelse
                        </ul>
                        {{ $this->exerciseOptions->links() }}
                    </div>
                @endunless
            @endif
        </flux:card>
    @endif

    <div class="space-y-4">
        @forelse ($program->days as $day)
            <flux:card wire:key="program-day-{{ $day->id }}" class="min-w-0 space-y-4">
                <div class="flex min-w-0 flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 basis-48 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading level="2" size="lg" class="wrap-anywhere">{{ $day->name }}</flux:heading>
                            @if ($day->weekday !== null)
                                <flux:badge size="sm" color="zinc">{{ __(WorkoutProgramDay::WEEKDAYS[$day->weekday]) }}</flux:badge>
                            @endif
                        </div>
                        <flux:text size="sm">{{ trans_choice(':count exercise|:count exercises', $day->exercises->count()) }} · {{ trans_choice(':count planned set|:count planned sets', $day->exercises->sum('planned_sets')) }}</flux:text>
                        @if ($day->notes !== null)
                            <flux:text class="whitespace-pre-line wrap-anywhere">{{ $day->notes }}</flux:text>
                        @endif
                    </div>
                    @unless ($archived)
                        <div class="flex flex-wrap items-center gap-1">
                            <flux:button size="sm" variant="ghost" icon="chevron-up" :aria-label="__('Move :item up', ['item' => $day->name])" wire:click="moveDay({{ $day->id }}, 'up')" :disabled="$busy || $loop->first" />
                            <flux:button size="sm" variant="ghost" icon="chevron-down" :aria-label="__('Move :item down', ['item' => $day->name])" wire:click="moveDay({{ $day->id }}, 'down')" :disabled="$busy || $loop->last" />
                            <flux:dropdown align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :item', ['item' => $day->name])" :disabled="$busy" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil-square" wire:click="editDay({{ $day->id }})">{{ __('Edit day') }}</flux:menu.item>
                                    <flux:menu.item icon="trash" wire:click="removeDay({{ $day->id }})" wire:confirm="{{ __('Remove this day and its exercise prescriptions?') }}">{{ __('Remove day') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                            <flux:button size="sm" icon="plus" wire:click="addExercise({{ $day->id }})" :disabled="$busy || $day->exercises->count() >= WorkoutProgramDay::MAX_EXERCISES">{{ __('Add exercise') }}</flux:button>
                        </div>
                    @endunless
                </div>

                <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                    @forelse ($day->exercises as $entry)
                        @php
                            $exercise = $entry->exercise;
                            $exerciseName = $exercise?->displayName(app()->getLocale()) ?? __('Unavailable exercise');
                            $unavailable = $exercise === null || $exercise->archived_at !== null;
                            $needsReview = $exercise !== null && $exercise->recordingConfiguration() !== $entry->recordingConfiguration();
                            $entryLoad = Classification::LOADS[$entry->load_convention]['label'] ?? null;
                        @endphp
                        <li wire:key="program-entry-{{ $entry->id }}" class="flex min-w-0 flex-wrap items-start justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="min-w-0 flex-1 basis-48 space-y-1">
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
                            <div class="flex flex-wrap items-center gap-1">
                                @if ($exercise !== null)
                                    <flux:button size="sm" variant="ghost" wire:click="showEntryDetails({{ $day->id }}, {{ $entry->id }})">{{ __('View details') }}</flux:button>
                                @endif
                                @unless ($archived)
                                    <flux:button size="sm" variant="ghost" icon="chevron-up" :aria-label="__('Move :item up', ['item' => $exerciseName])" wire:click="moveExercise({{ $day->id }}, {{ $entry->id }}, 'up')" :disabled="$busy || $loop->first" />
                                    <flux:button size="sm" variant="ghost" icon="chevron-down" :aria-label="__('Move :item down', ['item' => $exerciseName])" wire:click="moveExercise({{ $day->id }}, {{ $entry->id }}, 'down')" :disabled="$busy || $loop->last" />
                                    <flux:dropdown align="end">
                                        <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :item', ['item' => $exerciseName])" :disabled="$busy" />
                                        <flux:menu>
                                            <flux:menu.item icon="pencil-square" wire:click="editExercise({{ $day->id }}, {{ $entry->id }})">{{ __('Edit prescription') }}</flux:menu.item>
                                            @if ($needsReview && ! $unavailable)
                                                <flux:menu.item icon="arrow-path" wire:click="refreshExercise({{ $day->id }}, {{ $entry->id }})">{{ __('Review catalog changes') }}</flux:menu.item>
                                            @endif
                                            <flux:menu.item icon="arrows-right-left" wire:click="replaceExercise({{ $day->id }}, {{ $entry->id }})">{{ __('Replace exercise') }}</flux:menu.item>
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

    <flux:modal name="program-exercise-details" wire:close="closeDetails" class="w-full max-w-2xl">
        @if ($this->detailExercise !== null)
            <x-exercise-details :exercise="$this->detailExercise" wire:key="program-exercise-details-{{ $detailsId }}" />
        @endif
    </flux:modal>
</section>
