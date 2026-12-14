@use('App\Support\DateDisplay')
@use('App\Support\MeasurementAnalytics')
@use('App\Support\MeasurementChart')
@use('App\Support\RecoveryAnalytics')

@php
    $sleep = $field === 'sleep_duration_seconds';
    $weekly = $days > 30;
    $chartId = 'recovery-'.str_replace('_', '-', $field);
    $buckets = RecoveryAnalytics::trend($period, $report['byDate'], $field);
    $chartLabel = $title;
    $chartDescription = __($weekly
        ? 'Weekly averages use recorded values. Weeks start on Monday. Missing weeks leave gaps.'
        : 'Each point shows a recorded day. Missing days leave gaps.');
    $readings = $groups = [];
    $group = 0;
    foreach ($buckets as $bucket) {
        if ($bucket['average'] === null) {
            $group++;
        } else {
            $value = $sleep ? $bucket['average'] / 3600 : $bucket['average'];
            $readings[] = ['date' => $bucket['start'], 'value' => rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.')];
            $groups[] = $group;
        }
    }
    $chart = MeasurementChart::series($period, $readings, $sleep ? null : [1, 5]);
    $pointSequences = [];
    foreach ($chart['points'] as $index => $point) {
        $pointSequences[$groups[$index]][] = $point;
    }
@endphp

<flux:card wire:key="{{ $chartId }}" class="min-w-0 space-y-3">
    <flux:heading level="2" size="lg">{{ $chartLabel }}</flux:heading>
    <flux:text size="sm">{{ $chartDescription }}</flux:text>
    @include('components.measurement-chart-plot', ['unit' => $sleep ? __('Hours') : __('Rating')])
    <details wire:ignore.self class="rounded-lg border border-zinc-200 dark:border-white/10">
        <summary class="cursor-pointer rounded-lg px-3 py-2.5 text-sm font-medium focus-visible:outline-2">{{ __('View recorded values') }}</summary>
        <div class="max-h-80 overflow-auto px-3 pb-2">
            <table class="w-full text-sm">
                <caption class="sr-only">{{ $chartLabel }}</caption>
                <thead>
                    <tr class="text-zinc-600 dark:text-zinc-300">
                        <th scope="col" class="py-2 pe-2 text-start">{{ __($weekly ? 'Week' : 'Date') }}</th>
                        <th scope="col" class="py-2 text-end">{{ __('Value') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-white/10">
                    @foreach ($buckets as $bucket)
                        <tr wire:key="{{ $chartId }}-{{ $bucket['start']->toDateString() }}">
                            <th scope="row" class="py-2 pe-2 text-start font-medium">
                                {{ DateDisplay::general($bucket['start']) }}
                                @if ($weekly && $bucket['end'] > $bucket['start'])
                                    – {{ DateDisplay::general($bucket['end']) }}
                                @endif
                            </th>
                            <td class="py-2 text-end tabular-nums">
                                {{ $displayMetric($field, $bucket['average']) }}
                                @if ($weekly)
                                    <span class="block text-xs text-zinc-600 dark:text-zinc-300">
                                        {{ __('Recorded on :count of :total days', ['count' => $bucket['days'], 'total' => MeasurementAnalytics::days($bucket)]) }}
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</flux:card>
