@use('App\Support\DateDisplay')
@use('App\Support\MeasurementAnalytics')
@use('App\Support\RecoveryAnalytics')

@php
    $period = $this->period;
    $report = $this->report;
    $previous = $this->precedingReport;
    $days = MeasurementAnalytics::days($period);
    $dateRange = fn ($range) => DateDisplay::general($range['start']).' – '.DateDisplay::general($range['end']);
    $displayMetric = function (string $field, ?float $average): string {
        if ($average === null) {
            return __('Not recorded');
        }
        if ($field !== 'sleep_duration_seconds') {
            return __(':value / 5', ['value' => number_format($average, 1)]);
        }
        $seconds = (int) round($average);
        return __($seconds % 60 === 0 ? ':hours h :minutes min' : ':hours h :minutes min :seconds s', [
            'hours' => intdiv($seconds, 3600), 'minutes' => intdiv($seconds, 60) % 60, 'seconds' => $seconds % 60,
        ]);
    };
@endphp

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5">
    @include('fitness.recovery-navigation', ['current' => 'fitness.recovery.analytics'])

    <flux:card class="min-w-0 space-y-3">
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

    <flux:card class="min-w-0 space-y-4">
        <flux:heading level="2" size="lg">{{ __('Recovery summary') }}</flux:heading>
        <div class="space-y-2">
            <div aria-live="polite">
                <flux:text>{{ __('Selected period') }} · {{ $dateRange($period) }}</flux:text>
                <flux:text size="sm">{{ __('Logged on :logged of :days days', ['logged' => $report['loggedDays'], 'days' => $days]) }}</flux:text>
            </div>
            @if ($previous !== null)
                <div>
                    <flux:text>{{ __('Preceding period') }} · {{ $dateRange($this->precedingPeriod) }}</flux:text>
                    <flux:text size="sm">{{ __('Logged on :logged of :days days', ['logged' => $previous['loggedDays'], 'days' => $days]) }}</flux:text>
                </div>
            @endif
        </div>
        <dl class="grid min-w-0 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (RecoveryAnalytics::METRICS as $field => $labels)
                @php($metric = $report['metrics'][$field])
                <div class="min-w-0 rounded-lg bg-zinc-50 px-3 py-2.5 dark:bg-white/5">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ __($labels['average']) }}</dt>
                    <dd class="text-lg font-semibold tabular-nums">{{ $displayMetric($field, $metric['average']) }}</dd>
                    <dd class="text-sm text-zinc-600 dark:text-zinc-300">
                        {{ __('Recorded on :count of :total days', ['count' => $metric['days'], 'total' => $days]) }}
                    </dd>
                    @if ($previous !== null)
                        @php($previousMetric = $previous['metrics'][$field])
                        <dd class="mt-2 border-t border-zinc-200 pt-2 text-sm tabular-nums text-zinc-600 dark:border-white/10 dark:text-zinc-300">
                            <span class="block">{{ __('Preceding period') }} · {{ $displayMetric($field, $previousMetric['average']) }}</span>
                            {{ __('Recorded on :count of :total days', ['count' => $previousMetric['days'], 'total' => $days]) }}
                        </dd>
                    @endif
                </div>
            @endforeach
        </dl>
        @if ($report['loggedDays'] === 0)
            <flux:text>{{ __('No recovery check-ins in the selected period.') }}</flux:text>
        @elseif (array_sum(array_column($report['metrics'], 'days')) === 0)
            <flux:text>{{ __('Trends appear when you record sleep duration or ratings.') }}</flux:text>
        @endif
    </flux:card>

    @foreach (RecoveryAnalytics::METRICS as $field => $labels)
        @if ($report['metrics'][$field]['days'] > 0)
            @include('fitness.recovery-trend', ['title' => __($labels['trend'])])
        @endif
    @endforeach
</section>
