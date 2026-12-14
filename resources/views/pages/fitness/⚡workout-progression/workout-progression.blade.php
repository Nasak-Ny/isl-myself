@use('App\Support\ExerciseClassification', 'Classification')
@use('App\Support\ExerciseProgression', 'Progression')

@php
    $exercise = $this->exercise;
    $exerciseOptions = $this->exerciseOptions;
    $configurations = $this->configurations;
    $configuration = $this->configuration;
    $metrics = $this->metrics;
    $requiresLoad = Progression::needsExactLoad($metric);
@endphp

<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-5">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.workouts')" wire:navigate>{{ __('Strength training') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Workout progression') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <flux:heading level="1" size="xl">{{ __('Workout progression') }}</flux:heading>

    <div class="space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            <flux:input wire:model.live.debounce.400ms="exerciseSearch" maxlength="120" icon="magnifying-glass" :label="__('Search exercises')" />
            <flux:select wire:model.live="exerciseInput" :label="__('Exercise')">
                <flux:select.option value="">{{ __('Choose exercise') }}</flux:select.option>
                @foreach ($exerciseOptions as $option)
                    <flux:select.option wire:key="progression-exercise-{{ $option->id }}" :value="$option->id">
                        {{ $option->displayName(app()->getLocale()) }} · {{ __(Classification::EQUIPMENT[$option->equipment_type]) }}
                    </flux:select.option>
                @endforeach
            </flux:select>
            @if ($exerciseOptions->isEmpty() && filled($exerciseSearch))
                <flux:text size="sm" class="sm:col-span-2">{{ __('No exercises found') }}</flux:text>
            @endif
            @if (count($configurations) > 1 || ($configurations !== [] && $configuration === null))
                <flux:select wire:model.live="configurationInput" :label="__('Recording configuration')">
                    <flux:select.option value="" disabled>{{ __('Choose a recording configuration') }}</flux:select.option>
                    @foreach ($configurations as $key => $option)
                        <flux:select.option wire:key="progression-configuration-{{ $key }}" :value="$key">
                            {{ __(Classification::EQUIPMENT[$option['equipment_type']]) }} · {{ __(Classification::TRACKING[$option['tracking_mode']]) }}
                            @if ($option['load_convention'] !== null)
                                · {{ __(Classification::LOADS[$option['load_convention']]['label']) }}
                            @endif
                        </flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <flux:select wire:model.live="rangeInput.preset" :label="__('Date range')">
                @foreach (Progression::PRESETS as $preset => $label)
                    <flux:select.option :value="$preset">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
            @if ($configuration !== null)
                <flux:select wire:model.live="metricInput" :label="__('Progression metric')">
                    @foreach ($metrics as $key => $label)
                        <flux:select.option wire:key="progression-metric-{{ $key }}" :value="$key">{{ __($label) }}</flux:select.option>
                    @endforeach
                </flux:select>
                @if ($requiresLoad)
                    <flux:input wire:model.live.debounce.400ms="exactLoad" inputmode="decimal" maxlength="12"
                        :label="__('Exact load (:unit)', ['unit' => __(Progression::unit('load', $loadUnits))])" />
                @endif
            @endif
            @if (($rangeInput['preset'] ?? '') === 'custom')
                <flux:input wire:model.live.change="rangeInput.start" type="date" :label="__('Start date')" />
                <flux:input wire:model.live.change="rangeInput.end" type="date" :label="__('End date')" />
            @endif
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            @include('fitness.filter-feedback', [
                'targets' => 'exerciseSearch,exerciseInput,configurationInput,metricInput,rangeInput,exactLoad,resetFilters,gotoPage,nextPage,previousPage',
                'pending' => $rangePending ?: $errors->hasAny(['exerciseInput', 'configurationInput', 'metricInput', 'exactLoad']),
            ])
            <flux:button size="sm" variant="ghost" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
        </div>
    </div>

    @if ($exercise === null)
        <flux:card class="space-y-2">
            <flux:heading level="2">{{ __('Choose exercise') }}</flux:heading>
            <flux:text>{{ __('Exercises with completed working sets appear here after you finish a workout.') }}</flux:text>
        </flux:card>
    @elseif ($configuration === null)
        <flux:card class="space-y-2">
            <flux:heading level="2">{{ $configurations === [] ? __('No recorded performance') : __('Choose a recording configuration') }}</flux:heading>
            @if ($configurations === [])
                <flux:text>{{ __('Exercises with completed working sets appear here after you finish a workout.') }}</flux:text>
            @endif
        </flux:card>
    @else
        <header class="space-y-1">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <flux:heading level="2" size="lg" class="min-w-0 wrap-anywhere">{{ $exercise->displayName(app()->getLocale()) }}</flux:heading>
                <div class="flex flex-wrap gap-2">
                    <flux:button size="sm" variant="ghost" :href="route('fitness.workouts.exercises.history', $exercise)" wire:navigate>{{ __('Exercise history') }}</flux:button>
                    <flux:button size="sm" variant="ghost" :href="route('fitness.workouts.records', ['exercise' => $exercise->id, 'configuration' => $configurationKey])" wire:navigate>{{ __('Personal records') }}</flux:button>
                </div>
            </div>
            <flux:text size="sm" class="wrap-anywhere">
                {{ __(Classification::EQUIPMENT[$configuration['equipment_type']]) }} · {{ __(Classification::TRACKING[$configuration['tracking_mode']]) }}
                @if ($configuration['load_convention'] !== null)
                    · {{ __(Classification::LOADS[$configuration['load_convention']]['label']) }}
                @endif
            </flux:text>
        </header>
        @if ($requiresLoad && $canonicalLoad === null)
            <flux:card>
                <flux:text>{{ __('Enter the exact recorded load to see repetitions at that load.') }}</flux:text>
            </flux:card>
        @else
            @include('fitness.progression-trend', [
                'observations' => $this->observations, 'series' => $this->series,
                'units' => $this->units, 'metricLabel' => __($metrics[$metric]),
                'period' => $this->period,
            ])
        @endif
        @include('fitness.progression-comparison', [
            'comparison' => $this->comparison, 'units' => $this->units,
            'assisted' => $configuration['load_convention'] === 'assisted_weight',
        ])
    @endif
</section>
