@use('App\Support\ExerciseClassification', 'Classification')
@use('App\Support\ExerciseProgression', 'Progression')

@php
    $configurations = $this->configurations;
    $exactConfiguration = $this->exactConfiguration;
    $exerciseOptions = $this->exerciseOptions;
    $findAssistance = ($exactConfiguration['load_convention'] ?? null) === 'assisted_weight';
@endphp

<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-5">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.workouts')" wire:navigate>{{ __('Strength training') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Personal records') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="space-y-1">
        <div class="flex items-center gap-2">
            <flux:icon.trophy variant="outline" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
            <flux:heading level="1" size="xl">{{ __('Personal records') }}</flux:heading>
        </div>
        <flux:text size="sm">{{ __('All-time records from completed working sets.') }}</flux:text>
    </header>

    <div class="space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            <flux:input wire:model.live.debounce.400ms="filterInput.search" maxlength="120" icon="magnifying-glass" :label="__('Search exercises')" />
            <flux:select wire:model.live="filterInput.equipment" :label="__('Equipment')">
                <flux:select.option value="">{{ __('All equipment') }}</flux:select.option>
                @foreach (Classification::EQUIPMENT as $key => $label)
                    <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="filterInput.exercise" :label="__('Exercise')">
                <flux:select.option value="">{{ __('All exercises') }}</flux:select.option>
                @foreach ($exerciseOptions as $option)
                    <flux:select.option wire:key="record-exercise-{{ $option->id }}" :value="$option->id">{{ $option->displayName(app()->getLocale()) }}</flux:select.option>
                @endforeach
            </flux:select>
            @if (count($configurations) > 1 || $selectedConfiguration !== null)
                <flux:select wire:model.live="filterInput.configuration" :label="__('Recording configuration')">
                    <flux:select.option value="">{{ __('All recording configurations') }}</flux:select.option>
                    @foreach ($configurations as $key => $configuration)
                        <flux:select.option wire:key="record-config-{{ $key }}" :value="$key">
                            {{ __(Classification::EQUIPMENT[$configuration['equipment_type']]) }} · {{ __(Classification::TRACKING[$configuration['tracking_mode']]) }}
                            @if ($configuration['load_convention'] !== null)
                                · {{ __(Classification::LOADS[$configuration['load_convention']]['label']) }}
                            @endif
                        </flux:select.option>
                    @endforeach
                </flux:select>
            @endif
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            @include('fitness.filter-feedback', [
                'targets' => 'filterInput,exactLoad,resetFilters,gotoPage,nextPage,previousPage',
                'pending' => $errors->hasAny(['filterInput', 'filterInput.search', 'filterInput.equipment', 'filterInput.exercise', 'filterInput.configuration', 'exactLoad']),
            ])
            <flux:button size="sm" variant="ghost" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
        </div>
    </div>

    @if ($exactConfiguration !== null)
        <section class="space-y-3" aria-labelledby="exact-load-heading">
            <flux:heading level="2" size="lg" id="exact-load-heading">{{ $findAssistance ? __('Repetition record at an exact assistance') : __('Repetition record at an exact load') }}</flux:heading>
            <div class="max-w-xs">
                <flux:input wire:model.live.debounce.400ms="exactLoad" inputmode="decimal" maxlength="12"
                    :label="$findAssistance
                        ? __('Exact assistance (:unit)', ['unit' => __(Progression::unit('load', $loadUnits))])
                        : __('Exact load (:unit)', ['unit' => __(Progression::unit('load', $loadUnits))])" />
            </div>
            @if ($canonicalLoad !== null)
                @if ($this->exactRecord !== null)
                    @include('fitness.personal-record-card', ['record' => $this->exactRecord, 'units' => $this->units, 'exact' => true])
                @else
                    <flux:text>{{ __('No completed working set matches that exact value.') }}</flux:text>
                @endif
            @endif
        </section>
    @elseif (collect($configurations)->contains('tracking_mode', 'weight_reps'))
        <flux:text size="sm">{{ __('Choose a weighted recording configuration to look up an exact-load record.') }}</flux:text>
    @endif

    <section class="space-y-3" aria-labelledby="records-heading">
        <flux:heading level="2" size="lg" id="records-heading">{{ __('Best recorded sets') }}</flux:heading>
        <div class="grid min-w-0 gap-3 sm:grid-cols-2">
            @forelse ($this->records as $record)
                @include('fitness.personal-record-card', ['record' => $record, 'units' => $this->units, 'exact' => false])
            @empty
                <flux:card class="space-y-1 sm:col-span-2">
                    <flux:heading level="3">{{ __('No personal records found') }}</flux:heading>
                    <flux:text>{{ __('Finish a workout with recorded working sets or try clearing the filters.') }}</flux:text>
                </flux:card>
            @endforelse
        </div>
        {{ $this->records->links() }}
    </section>
</section>
