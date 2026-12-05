@use('App\Support\DateDisplay')
@use('App\Support\FoodCatalog')
@use('App\Support\NutritionAnalytics', 'Analytics')

@php
    $chart = $plot['layout'];
    $chartId = 'nutrition-intake-chart';
    $unit = __(Analytics::unit($nutrient));
    $chartLabel = __(FoodCatalog::NUTRIENTS[$nutrient]);
    $chartDescription = $weekly
        ? __('Weekly averages use complete logged days. Weeks start on Monday.')
        : __('Only complete logged days are plotted. Missing and incomplete days leave gaps.');
@endphp

<flux:card class="min-w-0 space-y-4" data-nutrition-trend="{{ $weekly ? 'weekly' : 'daily' }}">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <flux:heading level="2" size="lg">{{ __('Nutrient trend') }}</flux:heading>
        <div class="w-full sm:max-w-56">
            <flux:select wire:model.live.change="nutrientInput" :label="__('Nutrient')">
                @foreach (FoodCatalog::NUTRIENTS as $key => $label)
                    <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    @if ($chart['points'] === [])
        <flux:text>{{ __('No complete logged totals for this nutrient in the selected period.') }}</flux:text>
    @else
        @include('components.measurement-chart-plot', [
            'chartLabel' => $chartLabel, 'chartDescription' => $chartDescription,
            'pointKeys' => [], 'pointNames' => $plot['names'], 'pointSequences' => $plot['sequences'],
        ])
        <flux:text size="sm">{{ $chartDescription }}</flux:text>
    @endif

    <details wire:ignore.self class="min-w-0 rounded-lg border border-zinc-200 dark:border-white/10">
        <summary class="cursor-pointer rounded-lg px-3 py-2.5 text-sm font-medium focus-visible:outline-2">
            {{ __('View chart data and targets') }}
        </summary>
        <div role="region" tabindex="0" aria-label="{{ __('Chart data and targets') }}" class="max-h-96 overflow-auto px-3 pb-2 focus-visible:outline-2">
            <table class="w-full table-fixed text-start text-sm wrap-anywhere">
                <caption class="sr-only">{{ $chartLabel }} · {{ $unit }}</caption>
                <thead>
                    <tr class="text-zinc-600 dark:text-zinc-400">
                        <th scope="col" class="w-1/3 py-2 pe-2 text-start">{{ $weekly ? __('Week') : __('Date') }}</th>
                        <th scope="col" class="w-1/3 py-2 pe-2 text-start">{{ $weekly ? __('Average logged intake') : __('Logged intake') }}</th>
                        <th scope="col" class="py-2 text-start">{{ $weekly ? __('Matched target averages') : __('Effective target') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-white/10">
                    @foreach ($rows as $row)
                        <tr wire:key="nutrition-trend-{{ $row['start']->toDateString() }}" data-nutrition-series-date="{{ $row['start']->toDateString() }}">
                            <th scope="row" class="py-2 pe-2 text-start align-top font-medium tabular-nums">
                                {{ DateDisplay::general($row['start']) }}
                                @if ($weekly)
                                    <span class="block">{{ DateDisplay::general($row['end']) }}</span>
                                @endif
                                @if ($row['partial'])
                                    <span class="block text-xs font-normal">{{ __('Partial week') }}</span>
                                @endif
                            </th>
                            <td class="py-2 pe-2 align-top tabular-nums">
                                @if ($row['loggedDays'] === 0)
                                    {{ __('No food logged') }}
                                @elseif ($row['subtotal'] !== null)
                                    {{ FoodCatalog::quantityLabel($row['subtotal'], Analytics::unit($nutrient)) }}
                                    <span class="block text-xs">{{ __('Known subtotal · incomplete') }}</span>
                                @elseif (!$weekly && $row['intake']['average'] === null)
                                    {{ __('Unknown') }}
                                @else
                                    {{ Analytics::display($row['intake']['average'], $nutrient) }}
                                @endif
                                @if ($weekly)
                                    <span class="block text-xs">{{ trans_choice(':count complete logged day|:count complete logged days', $row['intake']['days']) }}</span>
                                    @if ($row['incompleteDays'] > 0)
                                        <span class="block text-xs">{{ trans_choice(':count incomplete day|:count incomplete days', $row['incompleteDays']) }}</span>
                                    @endif
                                @endif
                                @if ($row['estimated'])
                                    <span class="block text-xs text-amber-800 dark:text-amber-300">{{ __('Includes estimates') }}</span>
                                @endif
                            </td>
                            <td class="py-2 align-top tabular-nums">
                                @if (!$weekly && $row['applicableTarget'] !== null)
                                    {{ FoodCatalog::quantityLabel($row['applicableTarget'], Analytics::unit($nutrient)) }}
                                @elseif (!$weekly)
                                    {{ __('Unspecified') }}
                                @elseif ($row['matched']['days'] === 0)
                                    {{ __('No matched days') }}
                                @else
                                    <span class="block">{{ __('Logged :amount', ['amount' => Analytics::display($row['matched']['logged'], $nutrient)]) }}</span>
                                    <span class="block">{{ __('Target :amount', ['amount' => Analytics::display($row['matched']['target'], $nutrient)]) }}</span>
                                    <span class="block text-xs">{{ trans_choice(':count matched day|:count matched days', $row['matched']['days']) }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</flux:card>
