@use('App\Models\BodyMeasurement')
@use('App\Support\DateDisplay')
@use('App\Support\FitnessGoalMeasurement')
@use('App\Support\FitnessGoalProgress')
@use('App\Support\MeasurementAnalytics')
@use('App\Support\MeasurementChart')

@props(['period', 'readings', 'field', 'units', 'chartId', 'segments' => [], 'historical' => false])

@php($chart = MeasurementChart::layout($period, $readings, $field, $units, $segments))
@php($unit = __(MeasurementAnalytics::unit($field, $units)))

<figure class="flex min-w-0 flex-col gap-4">
    <svg viewBox="0 0 528 270" class="mx-auto block w-full max-w-3xl text-zinc-600 dark:text-zinc-300" role="img"
        aria-labelledby="{{ $chartId }}-title {{ $chartId }}-description">
        <title id="{{ $chartId }}-title">{{ __(BodyMeasurement::labels()[$field]) }}</title>
        <desc id="{{ $chartId }}-description">{{ __('Dots are saved readings. Lines connect observations across unrecorded days.') }}</desc>
        <text x="78" y="21" fill="currentColor" font-size="18">{{ $unit }}</text>
        @foreach ($chart['values'] as $tick)
            <g wire:key="{{ $chartId }}-y-{{ $loop->index }}">
                <line x1="78" x2="502" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}" class="stroke-zinc-200 dark:stroke-zinc-700" />
                <text x="71" y="{{ $tick['y'] + 6 }}" text-anchor="end" fill="currentColor" font-size="17">{{ $tick['label'] }}</text>
            </g>
        @endforeach
        @foreach ($chart['dates'] as $tick)
            <g wire:key="{{ $chartId }}-x-{{ $loop->index }}">
                <line x1="{{ $tick['x'] }}" x2="{{ $tick['x'] }}" y1="32" y2="222" class="stroke-zinc-200 dark:stroke-zinc-700" />
                <text x="{{ $tick['x'] }}" y="251" text-anchor="{{ $tick['anchor'] }}" fill="currentColor" font-size="18">{{ DateDisplay::general($tick['date']) }}</text>
            </g>
        @endforeach
        @foreach ($chart['thresholds'] as $threshold)
            <g wire:key="{{ $chartId }}-target-{{ $loop->index }}" class="stroke-amber-700 dark:stroke-amber-300">
                <title>{{ $threshold['label'] }}</title>
                @if ($threshold['revision'])
                    <line x1="{{ $threshold['x'] }}" x2="{{ $threshold['x'] }}" y1="32" y2="222" stroke-dasharray="2 5" opacity=".55" />
                @endif
                @if ($threshold['upper'] !== null)
                    <rect x="{{ $threshold['x'] }}" y="{{ $threshold['upper'] }}"
                        width="{{ $threshold['until'] - $threshold['x'] }}" height="{{ $threshold['lower'] - $threshold['upper'] }}"
                        class="fill-amber-200/35 stroke-none dark:fill-amber-300/15" />
                    <line x1="{{ $threshold['x'] }}" x2="{{ $threshold['until'] }}" y1="{{ $threshold['upper'] }}" y2="{{ $threshold['upper'] }}" stroke-width="1.5" stroke-dasharray="5 4" />
                @endif
                <line x1="{{ $threshold['x'] }}" x2="{{ $threshold['until'] }}" y1="{{ $threshold['lower'] }}" y2="{{ $threshold['lower'] }}" stroke-width="1.5" stroke-dasharray="5 4" />
            </g>
        @endforeach
        @if (count($chart['points']) > 1)
            <polyline points="{{ implode(' ', array_map(fn ($point) => $point['x'].','.$point['y'], $chart['points'])) }}"
                class="fill-none stroke-emerald-700 dark:stroke-emerald-300" stroke-width="2.25" />
        @endif
        @foreach ($chart['points'] as $point)
            <circle wire:key="{{ $chartId }}-reading-{{ $point['date']->toDateString() }}" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="4"
                class="fill-emerald-700 stroke-white dark:fill-emerald-300 dark:stroke-zinc-900" stroke-width="1.5">
                <title>{{ DateDisplay::general($point['date']) }} · {{ $point['value'] }} {{ $unit }}</title>
            </circle>
        @endforeach
    </svg>

    <figcaption class="flex flex-wrap gap-x-5 gap-y-2 text-sm text-zinc-600 dark:text-zinc-400">
        @if ($readings !== [])
            <span>{{ __('Dots are saved readings. Lines connect observations across unrecorded days.') }}</span>
        @endif
        @if ($chart['thresholds'] !== [])
            <span class="font-medium text-amber-800 dark:text-amber-300">{{ __('Dashed lines and bands show effective targets.') }}</span>
        @endif
    </figcaption>

    @if ($readings !== [])
        <details class="rounded-lg border border-zinc-200 dark:border-white/10">
            <summary class="cursor-pointer rounded-lg px-3 py-2.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2">{{ __('View recorded values') }}</summary>
            <div class="max-h-80 overflow-auto px-3 pb-2">
                <table class="w-full text-start text-sm">
                    <caption class="sr-only">{{ __(BodyMeasurement::labels()[$field]) }}</caption>
                    <thead>
                        <tr class="text-start text-zinc-600 dark:text-zinc-400">
                            <th scope="col" class="py-2 pe-3 text-start">{{ __('Measurement date') }}</th>
                            <th scope="col" class="py-2 pe-3 text-start">{{ __('Reading') }}</th>
                            @if ($historical)
                                <th scope="col" class="py-2 text-start">{{ __('Effective target') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-white/10">
                        @foreach ($readings as $reading)
                            <tr wire:key="{{ $chartId }}-table-{{ $reading['date']->toDateString() }}">
                                <th scope="row" class="py-2 pe-3 text-start font-normal tabular-nums">{{ DateDisplay::general($reading['date']) }}</th>
                                <td class="py-2 pe-3 font-medium tabular-nums">{{ MeasurementAnalytics::labelValue($reading['value'], $field, $units) }}</td>
                                @if ($historical)
                                    <td class="py-2">
                                        @if ($reading['target'] !== null)
                                            {{ FitnessGoalMeasurement::describe($reading['target'], $field === 'weight_kg' ? 'body_weight' : 'waist_circumference', $units) }}
                                            <span class="block text-xs text-zinc-600 dark:text-zinc-400">{{ FitnessGoalProgress::label($reading['evaluation']['state'], false) }}</span>
                                        @else
                                            {{ __('No target effective on this date.') }}
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</figure>
