@use('App\Models\WorkoutSession')
@use('App\Support\DateDisplay')
@use('App\Support\ExerciseClassification', 'Classification')
@use('App\Support\FitnessMeasurementUnits')
@use('App\Support\WorkoutAnalytics', 'Analytics')

@php
    $exercise = $this->exercise;
    $configuration = $this->configuration;
    $configurations = $this->configurations;
    $metric = $configuration === null ? null : Analytics::workloadMetric($configuration);
    $units = $this->preferences?->measurement_system ?? 'metric';
    $volumeUnit = __(FitnessMeasurementUnits::unit('weight', $units)).' × '.__('reps');
@endphp

<section class="min-w-0 space-y-4">
    <flux:card class="min-w-0 space-y-4">
        <flux:heading level="2" size="lg">{{ __('Exercise workload') }}</flux:heading>
        <div class="grid min-w-0 gap-3 sm:grid-cols-2">
            <flux:input wire:model.live.debounce.400ms="exerciseSearch" maxlength="120" icon="magnifying-glass" :label="__('Search exercises')" />
            <flux:select wire:model.live="exerciseInput" :label="__('Exercise')">
                <flux:select.option value="">{{ __('Choose exercise') }}</flux:select.option>
                @foreach ($this->exerciseOptions as $option)
                    <flux:select.option wire:key="workload-exercise-{{ $option->id }}" :value="$option->id">{{ $option->displayName(app()->getLocale()) }} · {{ __(Classification::EQUIPMENT[$option->equipment_type]) }}</flux:select.option>
                @endforeach
            </flux:select>
            @if (count($configurations) > 1 || ($configurations !== [] && $configuration === null))
                <div class="sm:col-span-2">
                    <flux:select wire:model.live="configurationInput" :label="__('Recording configuration')">
                        <flux:select.option value="" disabled>{{ __('Choose a recording configuration') }}</flux:select.option>
                        @foreach ($configurations as $key => $option)
                            <flux:select.option wire:key="workload-config-{{ $key }}" :value="$key">
                                {{ __(Classification::EQUIPMENT[$option['equipment_type']]) }} · {{ __(Classification::TRACKING[$option['tracking_mode']]) }}
                                @if ($option['load_convention'] !== null)
                                    · {{ __(Classification::LOADS[$option['load_convention']]['label']) }}
                                @endif
                            </flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            @endif
        </div>
        @include('fitness.filter-feedback', [
            'targets' => 'exerciseSearch,exerciseInput,configurationInput,rangeInput,resetRange,gotoPage,nextPage,previousPage',
            'pending' => $errors->hasAny(['exerciseInput', 'configurationInput']),
        ])

        @if ($configuration === null)
            <flux:text>{{ __('Choose an exercise and its recording configuration to see workload.') }}</flux:text>
        @else
            <div class="flex flex-wrap items-center justify-between gap-2">
                <flux:text size="sm" class="wrap-anywhere">
                    {{ $exercise->displayName(app()->getLocale()) }} · {{ __(Classification::EQUIPMENT[$configuration['equipment_type']]) }}
                    · {{ __(Classification::TRACKING[$configuration['tracking_mode']]) }}
                    @if ($configuration['load_convention'] !== null)
                        · {{ __(Classification::LOADS[$configuration['load_convention']]['label']) }}
                    @endif
                </flux:text>
                <flux:link :href="route('fitness.workouts.progression', ['exercise' => $exercise->id])" wire:navigate>{{ __('Workout progression') }}</flux:link>
            </div>
            @if ($metric === null)
                <flux:text>{{ __('Review recorded assistance in Workout Progression.') }}</flux:text>
            @else
                @php
                    $workload = $this->workload;
                    $total = $workload['summary'];
                    $label = match ($metric) {
                        'volume_cents' => __(Analytics::VOLUME_LABELS[$configuration['load_convention']]),
                        'seconds' => __('Total working duration'),
                        default => __('Total working reps'),
                    };
                    $display = fn (int $value, string $key): string => $key === 'volume_cents'
                        ? FitnessMeasurementUnits::displayCalculated(Analytics::volume($value), 'weight', $units)
                        : (string) $value;
                    $unit = match ($metric) { 'volume_cents' => $volumeUnit, 'seconds' => __('s'), default => __('reps') };
                    $columns = [$metric => $label, 'sets' => __('Completed working sets')];
                    if ($metric === 'volume_cents') {
                        $columns['reps'] = __('Total working reps');
                    }
                @endphp
                @if ($total['sets'] === 0)
                    <flux:text>{{ __('No eligible sets for this configuration in the selected period.') }}</flux:text>
                @else
                    <dl class="flex flex-wrap gap-x-6 gap-y-3">
                        <div>
                            <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ $label }}</dt>
                            <dd class="text-lg font-semibold tabular-nums">{{ $display($total[$metric], $metric) }} {{ $unit }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Completed working sets') }}</dt>
                            <dd class="text-lg font-semibold tabular-nums">{{ $total['sets'] }}</dd>
                        </div>
                        @if ($metric === 'volume_cents')
                            <div>
                                <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Total working reps') }}</dt>
                                <dd class="text-lg font-semibold tabular-nums">{{ $total['reps'] }}</dd>
                            </div>
                        @endif
                    </dl>
                    @if ($metric === 'volume_cents')
                        <flux:text size="sm">{{ __('Load-volume adds recorded load × repetitions for each eligible set using its saved convention.') }}</flux:text>
                    @endif
                    @include('fitness.workout-analytics-weeks', ['chartId' => 'weekly-exercise-workload', 'weeks' => $workload['weeks']])

                    @php($workouts = $this->workloadWorkouts)
                    <div class="space-y-2">
                        <flux:heading level="3">{{ __('Workload per workout') }}</flux:heading>
                        <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                            @foreach ($workouts as $record)
                                <li wire:key="workload-workout-{{ $record->id }}" class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2">
                                    <div class="min-w-0">
                                        <flux:link class="wrap-anywhere" :href="route('fitness.workouts.show', $record)" wire:navigate>{{ $record->name }}</flux:link>
                                        <flux:text size="sm">{{ DateDisplay::general($record->workout_date) }} · {{ trans_choice(':count working set|:count working sets', $record->sets) }}
                                            @if ($metric === 'volume_cents') · {{ __(':count reps', ['count' => $record->reps]) }} @endif
                                        </flux:text>
                                    </div>
                                    <span class="text-sm font-medium tabular-nums">{{ $display((int) $record->{$metric}, $metric) }} {{ $unit }}</span>
                                </li>
                            @endforeach
                        </ul>
                        {{ $workouts->links() }}
                    </div>
                @endif
            @endif
        @endif
    </flux:card>
    @if ($comparePeriod && $metric === 'volume_cents')
        @include('fitness.workout-analytics-comparison', [
            'heading' => __('Load-volume period comparison'), 'previousPeriod' => $this->previousPeriod,
            'metrics' => [[$label, $total['volume_cents'], $this->previousVolume, 'volume']],
        ])
    @endif
</section>
