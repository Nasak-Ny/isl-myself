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
    @include('components.measurement-chart-plot', [
        'chartLabel' => __(BodyMeasurement::labels()[$field]),
        'chartDescription' => __('Dots are saved readings. Lines connect observations across unrecorded days.'),
        'pointKeys' => [],
        'pointNames' => [],
    ])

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
