@use('App\Models\WorkoutSession')
@use('App\Support\DateDisplay')

@php
    $headingLevel = $workspace ? '2' : '3';
    $subheadingLevel = $workspace ? '3' : '4';
    $activeWorkout = $workouts['active'];
    $statistics = $workouts['statistics'];
@endphp

<flux:card data-fitness-module="workouts" class="flex min-w-0 flex-col gap-4 border-zinc-200/80! lg:col-span-2 dark:border-white/10!">
    <header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 items-center gap-2">
            <flux:icon :name="$workouts['link']['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
            <flux:heading :level="$headingLevel" size="lg">{{ __($workouts['link']['name']) }}</flux:heading>
        </div>
        @if ($activeWorkout !== null)
            <flux:button :href="route('fitness.workouts.show', $activeWorkout)" variant="primary" icon="play" wire:navigate>{{ __('Resume workout') }}</flux:button>
        @elseif ($workouts['canStart'])
            <flux:button :href="$workouts['link']['url']" variant="primary" icon="play" wire:navigate>{{ __('Start workout') }}</flux:button>
        @endif
    </header>

    @if ($activeWorkout !== null)
        <div class="flex min-w-0 flex-wrap items-center justify-between gap-x-5 gap-y-3 rounded-xl border border-emerald-100 bg-emerald-50/60 p-3 dark:border-emerald-400/20 dark:bg-emerald-400/5">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:heading :level="$subheadingLevel" class="min-w-0 wrap-anywhere">{{ $activeWorkout->name }}</flux:heading>
                    <flux:badge size="sm" color="emerald">{{ __('In progress') }}</flux:badge>
                </div>
                <flux:text size="sm">
                    <time datetime="{{ $activeWorkout->workout_date->toDateString() }}">{{ DateDisplay::general($activeWorkout->workout_date) }}</time>
                </flux:text>
            </div>
            <dl class="flex flex-wrap gap-x-4 gap-y-2 text-sm">
                @foreach ([
                    'Completed sets' => $activeWorkout->completed_sets,
                    'Pending sets' => $activeWorkout->pending_sets,
                    'Skipped sets' => $activeWorkout->skipped_sets,
                ] as $label => $value)
                    <div>
                        <dt class="text-zinc-600 dark:text-zinc-400">{{ __($label) }}</dt>
                        <dd class="font-semibold tabular-nums">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    @endif

    @if ($workspace)
        <div class="flex min-w-0 flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <flux:heading :level="$subheadingLevel">{{ __('Last 30 days') }}</flux:heading>
            <flux:text size="sm">{{ DateDisplay::general($workouts['period']['start']) }} – {{ DateDisplay::general($workouts['period']['end']) }}</flux:text>
        </div>
        <dl class="grid min-w-0 grid-cols-2 gap-3 rounded-xl border border-zinc-200 p-3 sm:grid-cols-4 sm:p-4 dark:border-white/10">
            @foreach ([
                'Completed workouts' => $workouts['count'],
                'Training days' => $statistics['trainingDays'],
                'Total elapsed time' => WorkoutSession::durationLabel($statistics['elapsed']),
                'Completed working sets' => $statistics['working'],
            ] as $label => $value)
                <div class="min-w-0 space-y-1">
                    <dt class="text-sm text-zinc-600 wrap-anywhere dark:text-zinc-400">{{ __($label) }}</dt>
                    <dd class="text-lg font-semibold tabular-nums">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        <flux:text size="sm">{{ __('Elapsed time includes rest and interruptions.') }}</flux:text>
    @endif

    <div @class([
        'grid min-w-0 items-start gap-4 border-t border-zinc-200 pt-4 dark:border-white/10',
        'lg:grid-cols-2' => $workspace,
        'sm:grid-cols-[minmax(8rem,1fr)_minmax(0,3fr)]' => ! $workspace,
    ])>
        @if ($workspace)
            <div class="min-w-0 space-y-2">
                <flux:heading level="3">{{ __('Weekly activity') }}</flux:heading>
                @if ($workouts['count'] === 0)
                    <flux:text>{{ __('No completed workouts in this period.') }}</flux:text>
                @else
                    @include('fitness.workout-analytics-weeks', [
                        'chartId' => 'fitness-overview-workout-weeks', 'weeks' => $workouts['weeks'],
                        'metric' => 'workouts', 'columns' => ['workouts' => __('Completed workouts')], 'unit' => __('workouts'),
                        'display' => fn (int $value, string $key): string => (string) $value,
                    ])
                @endif
            </div>
        @else
            <dl class="min-w-0 space-y-0.5">
                <dt class="text-sm text-zinc-600 dark:text-zinc-400">
                    {{ __('Completed workouts') }}
                    <span class="block">{{ __('Last 7 days') }}</span>
                </dt>
                <dd class="text-xl font-semibold tabular-nums">{{ $workouts['count'] }}</dd>
            </dl>
        @endif

        <div class="min-w-0 space-y-2">
            <flux:heading :level="$subheadingLevel">{{ $workspace ? __('Recent completed workouts') : __('Latest completed workout') }}</flux:heading>
            @if ($workouts['recent'] === [])
                <flux:text>{{ __('Finish a workout to see it here.') }}</flux:text>
            @else
                <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                    @foreach ($workouts['recent'] as $workout)
                        <li class="min-w-0 py-2 first:pt-0 last:pb-0">
                            <a href="{{ route('fitness.workouts.show', $workout) }}" wire:navigate
                                class="inline-flex min-h-10 max-w-full items-center gap-2 rounded-sm text-sm font-semibold hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                                <span class="min-w-0 wrap-anywhere">{{ $workout->name }}</span>
                                <flux:icon.chevron-right variant="mini" class="size-4 shrink-0 text-zinc-500 dark:text-zinc-400" aria-hidden="true" />
                            </a>
                            <ul class="flex flex-wrap gap-x-3 gap-y-1 text-sm text-zinc-600 dark:text-zinc-400">
                                <li><time datetime="{{ $workout->workout_date->toDateString() }}">{{ DateDisplay::general($workout->workout_date) }}</time></li>
                                @if ($workout->completed_at !== null)
                                    <li class="tabular-nums">{{ __('Elapsed time') }} {{ $workout->elapsedLabel() }}</li>
                                @endif
                                <li>{{ trans_choice(':count working set|:count working sets', $workout->working_sets) }}</li>
                            </ul>
                        </li>
                    @endforeach
                </ul>
                @unless ($workspace)
                    <flux:text size="sm">{{ __('Elapsed time includes rest and interruptions.') }}</flux:text>
                @endunless
            @endif
        </div>
    </div>

    @if ($workspace)
        <div role="group" aria-label="{{ __('Workout shortcuts') }}" class="flex min-w-0 flex-wrap gap-2 border-t border-zinc-200 pt-4 dark:border-white/10">
            @foreach ([
                'fitness.workouts' => 'Workouts',
                'fitness.workouts.history' => 'Workout history',
                'fitness.workouts.progression' => 'Workout progression',
                'fitness.workouts.records' => 'Personal records',
                'fitness.workouts.analytics' => 'Workout analytics',
            ] as $destination => $label)
                <flux:button :href="route($destination)" size="sm" icon-trailing="chevron-right" wire:navigate>{{ __($label) }}</flux:button>
            @endforeach
        </div>
    @endif
</flux:card>
