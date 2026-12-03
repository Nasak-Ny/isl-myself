@use('App\Support\DateDisplay')
@use('App\Support\ExerciseProgression', 'Progression')
@use('App\Support\MeasurementChart')

@php
    $stats = Progression::summary($series, $observations->total());
    $unit = __(Progression::unit($metric, $units));
    $periodLabel = DateDisplay::general($period['start']).' – '.DateDisplay::general($period['end']);
@endphp

<flux:card class="space-y-4">
    <div class="space-y-1">
        <flux:heading level="2" size="lg">{{ $metricLabel }}</flux:heading>
        <flux:text size="sm">
            {{ $periodLabel }}
            @if ($requiresLoad)
                · {{ __('Exact load (:unit)', ['unit' => __(Progression::unit('load', $units))]) }} {{ Progression::display($canonicalLoad, 'load', $units) }}
            @endif
        </flux:text>
    </div>

    @if ($stats === null || $observations->isEmpty())
        <flux:text>{{ __('No values were recorded for this metric in the selected period.') }}</flux:text>
    @else
        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="min-w-0 space-y-1">
                <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Comparable workouts') }}</dt>
                <dd class="text-lg font-semibold tabular-nums">{{ $stats['count'] }}</dd>
            </div>
            @foreach (['first' => __('First value'), 'latest' => __('Latest value')] as $key => $label)
                <div wire:key="progression-stat-{{ $key }}" class="min-w-0 space-y-1">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ $label }}</dt>
                    <dd class="font-semibold tabular-nums">{{ Progression::display($stats[$key]['value'], $metric, $units) }} {{ $unit }}</dd>
                    <dd class="text-sm tabular-nums text-zinc-600 dark:text-zinc-400">{{ DateDisplay::general($stats[$key]['date']) }}</dd>
                </div>
            @endforeach
            <div class="min-w-0 space-y-1">
                <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Change') }}</dt>
                <dd class="font-semibold tabular-nums">
                    {{ $stats['change'] === null ? '—' : Progression::displayChange($stats['change'], $metric, $units).' '.$unit }}
                </dd>
                @if ($stats['relative'] !== null)
                    <dd class="text-sm tabular-nums text-zinc-600 dark:text-zinc-400">
                        {{ Progression::displayChange($stats['relative'], 'percent', $units) }}%
                    </dd>
                @endif
            </div>
        </dl>
        @if ($stats['change'] === null)
            <flux:text size="sm">{{ __('A second recorded value is needed to calculate change.') }}</flux:text>
        @endif

        @php
            $readings = array_reverse($observations->items());
            $shownPeriod = ['start' => $readings[0]['date'], 'end' => $readings[array_key_last($readings)]['date']];
            $chart = MeasurementChart::series($shownPeriod, array_map(
                fn ($reading) => ['date' => $reading['date'], 'value' => Progression::display($reading['value'], $metric, $units)],
                $readings,
            ));
            $chartDescription = __('Each point is one workout. Workouts on the same date share a position on the date axis.');
        @endphp
        <figure class="min-w-0 space-y-2">
            @include('components.measurement-chart-plot', [
                'chartId' => 'workout-progression-chart', 'chartLabel' => $metricLabel,
                'chartDescription' => $chartDescription,
                'pointKeys' => array_column($readings, 'id'), 'pointNames' => array_column($readings, 'name'),
            ])
            <figcaption class="text-sm text-zinc-600 dark:text-zinc-400">{{ $chartDescription }}</figcaption>
        </figure>

        <details wire:ignore.self class="rounded-lg border border-zinc-200 dark:border-white/10">
            <summary class="cursor-pointer rounded-lg px-3 py-2.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2">{{ __('View recorded values') }}</summary>
            <div class="max-h-80 overflow-auto px-3 pb-2">
                <table class="w-full text-start text-sm">
                    <caption class="sr-only">{{ $metricLabel }}</caption>
                    <thead>
                        <tr class="text-zinc-600 dark:text-zinc-400">
                            <th scope="col" class="py-2 pe-3 text-start">{{ __('Workout date') }}</th>
                            <th scope="col" class="py-2 pe-3 text-start">{{ __('Workout') }}</th>
                            <th scope="col" class="py-2 text-end">{{ __('Value') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-white/10">
                        @foreach ($observations as $reading)
                            <tr wire:key="progression-observation-{{ $reading['id'] }}">
                                <td class="py-2 pe-3 tabular-nums">{{ DateDisplay::general($reading['date']) }}</td>
                                <td class="min-w-0 py-2 pe-3 wrap-anywhere">
                                    <flux:link :href="route('fitness.workouts.show', $reading['id'])" wire:navigate>{{ $reading['name'] }}</flux:link>
                                </td>
                                <td class="py-2 text-end tabular-nums">{{ Progression::display($reading['value'], $metric, $units) }} {{ $unit }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
        {{ $observations->links() }}
    @endif
</flux:card>
