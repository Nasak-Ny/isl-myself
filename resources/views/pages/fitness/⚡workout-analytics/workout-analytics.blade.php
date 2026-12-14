@use('App\Models\WorkoutSession')
@use('App\Support\DateDisplay')
@use('App\Support\WorkoutAnalytics', 'Analytics')

@php
    $period = $this->period;
    $activity = $this->activity;
    $summary = $activity['summary'];
    $frequency = $this->frequency;
    $weeklyMetric = $activityMetric === 'working' ? 'working' : 'workouts';
    $weeklyLabels = ['workouts' => __('Completed workouts'), 'working' => __('Completed working sets')];
@endphp

<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-5">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.workouts')" wire:navigate>{{ __('Strength training') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Workout analytics') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <flux:heading level="1" size="xl">{{ __('Workout analytics') }}</flux:heading>

    <div class="space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-3">
            <flux:select wire:model.live="rangeInput.preset" :label="__('Date range')">
                @foreach (Analytics::PRESETS as $preset => $label)
                    <flux:select.option :value="$preset">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
            @if (($rangeInput['preset'] ?? '') === 'custom')
                <flux:input wire:model.live.change="rangeInput.start" type="date" :max="$this->today->toDateString()" :label="__('Start date')" />
                <flux:input wire:model.live.change="rangeInput.end" type="date" :max="$this->today->toDateString()" :label="__('End date')" />
            @endif
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:switch wire:model.live="comparePeriod" :label="__('Compare preceding period')" />
            <flux:button size="sm" variant="ghost" wire:click="resetRange">{{ __('Reset date range') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['targets' => 'rangeInput,resetRange,comparePeriod', 'pending' => $rangePending])
    </div>

    <flux:card class="space-y-4">
        <div class="space-y-1">
            <flux:heading level="2" size="lg">{{ __('Training overview') }}</flux:heading>
            <flux:text size="sm">{{ DateDisplay::general($period['start']) }} – {{ DateDisplay::general($period['end']) }}</flux:text>
        </div>
        @if ($summary['workouts'] === 0)
            <flux:text>{{ __('No completed workouts in this period.') }}</flux:text>
        @endif
        <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            @foreach ([
                __('Completed workouts') => $summary['workouts'],
                __('Training days') => $summary['trainingDays'],
                __('Completed working sets') => $summary['working'],
                __('Completed warm-up sets') => $summary['warmup'],
                __('Total elapsed time') => WorkoutSession::durationLabel($summary['elapsed']),
                __('Average elapsed time') => $summary['averageElapsed'] === null ? '—' : WorkoutSession::durationLabel($summary['averageElapsed']),
                __('Average workouts per week') => (string) $summary['workoutsPerWeek']->strippedOfTrailingZeros(),
                __('Average working sets per workout') => $summary['workingPerWorkout'] === null ? '—' : (string) $summary['workingPerWorkout']->strippedOfTrailingZeros(),
            ] as $label => $value)
                <div class="min-w-0 space-y-1">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ $label }}</dt>
                    <dd class="text-lg font-semibold tabular-nums">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        <flux:text size="sm">{{ __('Elapsed time includes rest and interruptions.') }}</flux:text>
    </flux:card>

    @if ($comparePeriod)
        @php($previous = $this->previousActivity)
        @include('fitness.workout-analytics-comparison', [
            'heading' => __('Training period comparison'), 'previousPeriod' => $this->previousPeriod,
            'metrics' => [
                [__('Completed workouts'), $summary['workouts'], $previous['workouts'], 'count'],
                [__('Training days'), $summary['trainingDays'], $previous['trainingDays'], 'count'],
                [__('Total elapsed time'), $summary['elapsed'], $previous['elapsed'], 'duration'],
                [__('Completed working sets'), $summary['working'], $previous['working'], 'count'],
            ],
        ])
    @endif

    <flux:card class="min-w-0 space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <flux:heading level="2" size="lg">{{ __('Weekly activity') }}</flux:heading>
            <div class="w-full sm:max-w-xs">
                <flux:select wire:model.live="activityMetric" :label="__('Weekly metric')">
                    @foreach ($weeklyLabels as $key => $label)
                        <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>
        @include('fitness.workout-analytics-weeks', [
            'chartId' => 'weekly-workout-activity', 'weeks' => $activity['weeks'],
            'metric' => $weeklyMetric, 'columns' => $weeklyLabels, 'unit' => $weeklyMetric === 'working' ? __('sets') : __('workouts'),
            'display' => fn (int $value, string $key): string => (string) $value,
        ])
    </flux:card>

    <div class="grid min-w-0 items-start gap-4 lg:grid-cols-2">
        @include('fitness.workout-analytics-calendar', ['days' => $activity['days'], 'months' => $this->months, 'calendarMonth' => $this->calendarMonth])

        <flux:card class="min-w-0 space-y-3">
            <flux:heading level="2" size="lg">{{ __('Most performed exercises') }}</flux:heading>
            <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                @forelse ($frequency as $exercise)
                    <li wire:key="workout-frequency-{{ $exercise->id }}" class="space-y-1 py-2.5">
                        <flux:link :href="route('fitness.workouts.exercises.history', $exercise)" class="wrap-anywhere" wire:navigate>{{ $exercise->displayName(app()->getLocale()) }}</flux:link>
                        <flux:text size="sm">{{ trans_choice(':count workout|:count workouts', $exercise->workouts) }} · {{ trans_choice(':count working set|:count working sets', $exercise->working_sets) }}</flux:text>
                    </li>
                @empty
                    <li><flux:text>{{ __('No exercises with working sets in this period.') }}</flux:text></li>
                @endforelse
            </ul>
            {{ $frequency->links() }}
        </flux:card>
    </div>

    @include('fitness.workout-analytics-workload')
</section>
