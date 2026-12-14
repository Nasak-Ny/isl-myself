@use('App\Models\WorkoutSession')
@use('App\Support\CardioAnalytics')
@use('App\Support\DateDisplay')
@use('App\Support\MeasurementAnalytics')
@use('App\Support\MeasurementChart')

@php
    $buckets = CardioAnalytics::durationTrend($period, $durationByDate);
    $weekly = MeasurementAnalytics::days($period) > 30;
    $chartLabel = __('Cardio duration trend');
    $chartDescription = $weekly
        ? __('Weeks start on Monday. Partial weeks count only dates in the selected period.')
        : __('The chart shows total duration for each day with recorded activity.');
    $readings = $groups = [];
    $group = 0;
    foreach ($buckets as $bucket) {
        if ($bucket['duration'] === null) {
            $group++;
        } else {
            $readings[] = ['date' => $bucket['start'], 'value' => number_format($bucket['duration'] / 60, 2, '.', '')];
            $groups[] = $group;
        }
    }
    $chart = MeasurementChart::series($period, $readings);
    $pointSequences = [];
    foreach ($chart['points'] as $index => $point) {
        $pointSequences[$groups[$index]][] = $point;
    }
@endphp

<flux:card class="min-w-0 space-y-3">
    <flux:heading level="2" size="lg">{{ $chartLabel }}</flux:heading>
    <flux:text size="sm">{{ $chartDescription }}</flux:text>
    @include('components.measurement-chart-plot', ['chartId' => 'cardio-duration', 'unit' => __('Minutes')])
    <details wire:ignore.self class="rounded-lg border border-zinc-200 dark:border-white/10">
        <summary class="cursor-pointer rounded-lg px-3 py-2.5 text-sm font-medium focus-visible:outline-2">{{ __('View duration values') }}</summary>
        <div class="max-h-80 overflow-auto px-3 pb-2">
            <table class="w-full text-sm">
                <caption class="sr-only">{{ $chartLabel }}</caption>
                <thead>
                    <tr class="text-zinc-600 dark:text-zinc-300">
                        <th scope="col" class="py-2 text-start">{{ __($weekly ? 'Week' : 'Date') }}</th>
                        <th scope="col" class="py-2 text-end">{{ __('Total duration') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-white/10">
                    @foreach ($buckets as $bucket)
                        <tr wire:key="cardio-duration-{{ $bucket['start']->toDateString() }}">
                            <th scope="row" class="py-2 pe-2 text-start font-medium">
                                {{ DateDisplay::general($bucket['start']) }}
                                @if ($weekly && $bucket['end'] > $bucket['start'])
                                    – {{ DateDisplay::general($bucket['end']) }}
                                @endif
                            </th>
                            <td class="py-2 text-end tabular-nums">
                                {{ $bucket['duration'] === null ? __('Not recorded') : WorkoutSession::durationLabel($bucket['duration']) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</flux:card>
