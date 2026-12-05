@use('App\Support\DateDisplay')
@use('App\Support\FoodCatalog')
@use('App\Support\NutritionAnalytics', 'Analytics')

<flux:card class="min-w-0 space-y-3" data-nutrition-previous>
    <flux:heading level="2" size="lg">{{ __('Preceding period comparison') }}</flux:heading>
    <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-zinc-600 dark:text-zinc-400">
        <span>{{ __('Selected period') }} · {{ DateDisplay::general($period['start']) }} – {{ DateDisplay::general($period['end']) }}</span>
        <span>{{ __('Preceding period') }} · {{ DateDisplay::general($report['previousPeriod']['start']) }} – {{ DateDisplay::general($report['previousPeriod']['end']) }}</span>
    </div>
    <table class="w-full table-fixed text-sm wrap-anywhere">
        <caption class="sr-only">{{ __('Preceding period comparison') }}</caption>
        <thead>
            <tr class="text-zinc-600 dark:text-zinc-400">
                <th scope="col" class="py-2 pe-2 text-start">{{ __('Metric') }}</th>
                <th scope="col" class="py-2 pe-2 text-start">{{ __('Selected period') }}</th>
                <th scope="col" class="py-2 pe-2 text-start">{{ __('Preceding period') }}</th>
                <th scope="col" class="py-2 text-start">{{ __('Change') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-zinc-200 tabular-nums dark:divide-white/10">
            @foreach (FoodCatalog::NUTRIENTS as $field => $label)
                @php($average = $report['averages'][$field])
                <tr data-nutrition-change="{{ $field }}">
                    <th scope="row" class="py-2 pe-2 text-start align-top font-medium">{{ __($label) }}</th>
                    @foreach (['current', 'previous'] as $which)
                        <td class="py-2 pe-2 align-top">
                            {{ Analytics::display($average[$which]['average'], $field) }}
                            <span class="block text-xs text-zinc-600 dark:text-zinc-400">{{ trans_choice(':count complete logged day|:count complete logged days', $average[$which]['days']) }}</span>
                            @if ($average[$which]['estimated'])
                                <span class="block text-xs text-amber-800 dark:text-amber-300">{{ __('Includes estimates') }}</span>
                            @endif
                        </td>
                    @endforeach
                    <td class="py-2 align-top">
                        {{ Analytics::display($average['change']['amount'], $field, signed: true) }}
                        @if ($average['change']['relative'] !== null)
                            <span class="block text-xs">{{ __(':value%', ['value' => Analytics::number($average['change']['relative'], 1, signed: true)]) }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            <tr data-nutrition-change="coverage">
                <th scope="row" class="py-2 pe-2 text-start align-top font-medium">{{ __('Logging coverage') }}</th>
                @foreach ([$report['coverage'], $report['previousCoverage']] as $rangeCoverage)
                    <td class="py-2 pe-2 align-top">
                        {{ __(':value%', ['value' => Analytics::number($rangeCoverage['percent'], 1)]) }}
                        <span class="block text-xs text-zinc-600 dark:text-zinc-400">
                            {{ __(':logged of :total days', ['logged' => $rangeCoverage['logged'], 'total' => $rangeCoverage['calendar']]) }}
                        </span>
                    </td>
                @endforeach
                <td class="py-2 align-top">
                    {{ __(':value :unit', ['value' => Analytics::number($report['coverageChange']['amount'], 1, signed: true), 'unit' => __('percentage points')]) }}
                    @if ($report['coverageChange']['relative'] !== null)
                        <span class="block text-xs">{{ __(':value%', ['value' => Analytics::number($report['coverageChange']['relative'], 1, signed: true)]) }}</span>
                    @endif
                </td>
            </tr>
        </tbody>
    </table>
</flux:card>
