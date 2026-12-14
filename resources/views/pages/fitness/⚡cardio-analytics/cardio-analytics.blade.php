@use('App\Models\CardioActivity')
@use('App\Models\WorkoutSession')
@use('App\Support\DateDisplay')

@php
    $report = $this->report;
    $previous = $this->precedingReport;
    $period = $this->period;
    $system = $this->measurementSystem;
    $dateRange = fn ($range) => DateDisplay::general($range['start']).' – '.DateDisplay::general($range['end']);
    $summary = [
        'activities' => __('Activity count'),
        'activeDays' => __('Active days'),
        'duration' => __('Total duration'),
    ];
@endphp

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5">
    @include('fitness.cardio-breadcrumbs', ['page' => __('Cardio analytics')])

    <header class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ __('Cardio analytics') }}</flux:heading>
        <flux:button :href="route('fitness.workouts.cardio.history')" icon="clock" class="min-h-10" wire:navigate>
            {{ __('Cardio history') }}
        </flux:button>
    </header>

    <flux:card class="space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-3">
            @include('fitness.analytics-period-fields', ['prefix' => 'rangeInput', 'draft' => $rangeInput])
        </div>
        <flux:error name="rangeInput" />
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:checkbox wire:model.live="comparePeriod" :label="__('Compare preceding period')" />
            <flux:button type="button" variant="ghost" size="sm" wire:click="resetRange" wire:loading.attr="disabled"
                wire:target="rangeInput, resetRange">{{ __('Reset date range') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['pending' => $rangePending, 'targets' => 'rangeInput, resetRange, comparePeriod'])
    </flux:card>

    <flux:card class="space-y-3">
        <flux:heading level="2" size="lg">{{ __('Cardio summary') }}</flux:heading>
        <flux:text aria-live="polite">{{ __('Selected period') }} · {{ $dateRange($period) }}</flux:text>
        @if ($previous !== null)
            <flux:text>{{ __('Preceding period') }} · {{ $dateRange($this->precedingPeriod) }}</flux:text>
        @endif
        <dl class="grid gap-3 sm:grid-cols-3">
            @foreach ($summary as $key => $label)
                <div class="min-w-0 rounded-lg bg-zinc-50 px-3 py-2.5 dark:bg-white/5">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ $label }}</dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{ $key === 'duration' ? WorkoutSession::durationLabel($report[$key]) : $report[$key] }}
                    </dd>
                    @if ($previous !== null)
                        <dd class="text-sm tabular-nums text-zinc-600 dark:text-zinc-300">
                            {{ __('Preceding period') }} · {{ $key === 'duration' ? WorkoutSession::durationLabel($previous[$key]) : $previous[$key] }}
                        </dd>
                    @endif
                </div>
            @endforeach
        </dl>
        @if ($report['activities'] === 0)
            <flux:text>{{ __('No cardio activities in the selected period.') }}</flux:text>
        @endif
    </flux:card>

    @if ($report['activities'] > 0)
        @include('fitness.cardio-duration-trend', ['durationByDate' => $report['durationByDate']])
    @endif

    @if ($report['activities'] > 0 || ($previous['activities'] ?? 0) > 0)
        <section class="space-y-3" aria-labelledby="cardio-breakdown-heading">
            <flux:heading id="cardio-breakdown-heading" level="2" size="lg">{{ __('Activity breakdown') }}</flux:heading>
            <div class="grid min-w-0 gap-3 sm:grid-cols-2">
                @foreach (CardioActivity::TYPES as $type => $name)
                    @if (isset($report['types'][$type]) || isset($previous['types'][$type]))
                        <flux:card wire:key="cardio-breakdown-{{ $type }}" class="min-w-0 space-y-3">
                            <flux:heading level="3">{{ __($name) }}</flux:heading>
                            <div @class(['grid min-w-0 gap-3', 'grid-cols-2' => $previous !== null])>
                                @include('fitness.cardio-type-summary', ['totals' => $report['types'][$type] ?? null, 'label' => $previous === null ? null : __('Selected period')])
                                @if ($previous !== null)
                                    @include('fitness.cardio-type-summary', ['totals' => $previous['types'][$type] ?? null, 'label' => __('Preceding period')])
                                @endif
                            </div>
                        </flux:card>
                    @endif
                @endforeach
            </div>
        </section>
    @endif
</section>
