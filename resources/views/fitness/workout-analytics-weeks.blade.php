@use('App\Support\DateDisplay')
@use('App\Support\MeasurementChart')

@php
    $weekList = array_values($weeks);
    $chartPeriod = ['start' => $weekList[0]['monday'], 'end' => $weekList[array_key_last($weekList)]['monday']];
    $chart = MeasurementChart::series($chartPeriod, array_map(
        fn ($week) => ['date' => $week['monday'], 'value' => $display($week[$metric], $metric)],
        $weekList,
    ));
    $description = __('Weeks start on Monday. Partial weeks count only dates in the selected period.');
@endphp

@include('components.measurement-chart-plot', [
    'chartLabel' => $columns[$metric], 'chartDescription' => $description,
    'pointKeys' => [], 'pointNames' => array_map(fn ($week) => $week['partial'] ? __('Partial week') : null, $weekList),
])
<flux:text size="sm">{{ $description }}</flux:text>

<details wire:ignore.self class="rounded-lg border border-zinc-200 dark:border-white/10">
    <summary class="cursor-pointer rounded-lg px-3 py-2.5 text-sm font-medium focus-visible:outline-2">{{ __('View weekly values') }}</summary>
    <div class="max-h-80 overflow-auto px-3 pb-2">
        <table class="w-full text-sm">
            <caption class="sr-only">{{ $columns[$metric] }}</caption>
            <thead>
                <tr class="text-zinc-600 dark:text-zinc-400">
                    <th scope="col" class="py-2 pe-2 text-start">{{ __('Week') }}</th>
                    @foreach ($columns as $label)
                        <th scope="col" class="px-1 py-2 text-end">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-white/10">
                @foreach ($weeks as $key => $week)
                    <tr wire:key="{{ $chartId }}-week-{{ $key }}">
                        <th scope="row" class="py-2 pe-2 text-start font-medium">
                            <span class="block">{{ DateDisplay::general($week['start']) }} – {{ DateDisplay::general($week['end']) }}</span>
                            @if ($week['partial'])
                                <span class="block font-normal text-zinc-600 dark:text-zinc-400">{{ __('Partial week') }}</span>
                            @endif
                        </th>
                        @foreach ($columns as $column => $label)
                            <td class="px-1 py-2 text-end tabular-nums">{{ $display($week[$column], $column) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</details>
