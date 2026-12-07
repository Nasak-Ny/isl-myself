@use('App\Support\DateDisplay')
@use('App\Support\FoodCatalog')
@use('App\Support\FoodDiaryTotals')
@use('App\Support\NutritionAnalytics', 'Analytics')

@php
    $field = 'calories_kcal';
    $logged = [];
    $targets = [];
    foreach ($week['days'] as $date => $day) {
        $logged[$date] = FoodDiaryTotals::completeAmount($day['totals'], $field);
        $targets[$date] = $day['targets'][$field] ?? null;
    }
    $maximum = max(1, ...array_map('floatval', [...array_values($logged), ...array_values($targets)]));
    $hasLogged = array_filter($logged, fn ($amount) => $amount !== null) !== [];
    $hasTargets = array_filter($targets) !== [];
@endphp

<section data-fitness-nutrition-week aria-labelledby="fitness-nutrition-week-heading" class="min-w-0 space-y-3 border-t border-zinc-200 pt-4 dark:border-white/10">
    <header class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
        <flux:heading id="fitness-nutrition-week-heading" level="3">{{ __('Last 7 days') }}</flux:heading>
        <flux:text size="sm" class="tabular-nums">{{ DateDisplay::general($week['period']['start']) }} – {{ DateDisplay::general($week['period']['end']) }}</flux:text>
    </header>

    <dl class="grid min-w-0 grid-cols-2 gap-3 text-sm">
        @foreach ([$field => 'Average logged calories', 'protein_g' => 'Average logged protein'] as $nutrient => $label)
            @php($intake = $week['averages'][$nutrient])
            <div class="min-w-0 wrap-anywhere" data-fitness-nutrition-average="{{ $nutrient }}">
                <dt class="text-zinc-600 dark:text-zinc-400">{{ __($label) }}</dt>
                <dd class="font-semibold tabular-nums">{{ Analytics::display($intake['average'], $nutrient) }}</dd>
                <dd class="text-xs text-zinc-600 dark:text-zinc-400">
                    {{ trans_choice(':count complete logged day|:count complete logged days', $intake['days']) }}
                    @if ($intake['estimated'])
                        <span class="block text-amber-800 dark:text-amber-300">{{ __('Includes estimates') }}</span>
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
    <flux:text size="sm" data-fitness-nutrition-coverage>
        {{ __('Logged on :logged of :days days', ['logged' => $week['coverage']['logged'], 'days' => $week['coverage']['calendar']]) }}
        · {{ __(':value%', ['value' => Analytics::number($week['coverage']['percent'], 1)]) }}
    </flux:text>

    @if ($week['coverage']['logged'] === 0)
        <flux:text size="sm">{{ __('No food logged in this period.') }}</flux:text>
    @elseif (!$hasLogged)
        <flux:text size="sm">{{ __('No complete logged totals for this nutrient in the selected period.') }}</flux:text>
    @endif

    @if ($hasLogged || $hasTargets)
        <div aria-hidden="true" class="min-w-0 rounded-lg border border-zinc-200 bg-zinc-50 p-2.5 dark:border-white/10 dark:bg-white/5">
            <div class="mb-3 flex flex-wrap gap-x-3 gap-y-1 text-xs text-zinc-700 dark:text-zinc-300">
                <span class="inline-flex items-center gap-1.5">
                    <span class="h-2.5 w-1.5 rounded-sm bg-emerald-700 dark:bg-emerald-400"></span>{{ __('Logged calories') }}
                </span>
                @if ($hasTargets)
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-3 border-t-2 border-dashed border-zinc-700 dark:border-zinc-200"></span>{{ __('Effective target') }}
                    </span>
                @endif
            </div>
            <div class="grid grid-cols-7 gap-1.5">
                @foreach ($week['days'] as $date => $day)
                    <div class="min-w-0 text-center">
                        <div class="relative h-16 border-b border-zinc-300 dark:border-zinc-500">
                            @if ($logged[$date] !== null)
                                <span class="absolute inset-x-1/4 bottom-0 min-h-0.5 rounded-t-sm bg-emerald-700 dark:bg-emerald-400"
                                    style="height: {{ 100 * (float) $logged[$date] / $maximum }}%"></span>
                            @endif
                            @if ($targets[$date] !== null)
                                <span class="absolute inset-x-0 border-t-2 border-dashed border-zinc-700 dark:border-zinc-200"
                                    style="bottom: {{ 100 * (float) $targets[$date] / $maximum }}%"></span>
                            @endif
                        </div>
                        <span class="text-xs text-zinc-600 tabular-nums dark:text-zinc-400">{{ $day['date']->format('d') }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($week['coverage']['logged'] > 0 || $hasTargets)
        <details class="min-w-0 rounded-lg border border-zinc-200 dark:border-white/10">
            <summary class="min-h-10 cursor-pointer rounded-lg px-3 py-2 text-sm font-medium focus-visible:outline-2">
                {{ __('View chart data and targets') }}
            </summary>
            <div class="px-3 pb-2">
                <table class="w-full table-fixed text-start text-sm wrap-anywhere">
                    <caption class="sr-only">{{ __('Logged calories') }}</caption>
                    <thead>
                        <tr class="text-zinc-600 dark:text-zinc-400">
                            <th scope="col" class="w-[34%] py-2 pe-2 text-start">{{ __('Date') }}</th>
                            <th scope="col" class="w-[36%] py-2 pe-2 text-start">{{ __('Logged intake') }}</th>
                            <th scope="col" class="py-2 text-start">{{ __('Effective target') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-white/10">
                        @foreach ($week['days'] as $date => $day)
                            @php($calories = $day['totals']['nutrients'][$field])
                            <tr data-fitness-nutrition-date="{{ $date }}">
                                <th scope="row" class="py-2 pe-2 text-start align-top font-medium tabular-nums">
                                    <time datetime="{{ $date }}" class="text-xs whitespace-nowrap sm:text-sm">{{ DateDisplay::general($day['date']) }}</time>
                                </th>
                                <td class="py-2 pe-2 align-top tabular-nums">
                                    @if ($day['totals']['count'] === 0)
                                        {{ __('No food logged') }}
                                    @elseif ($calories['amount'] === null)
                                        {{ __('Unknown') }}
                                    @else
                                        {{ FoodCatalog::quantityLabel($calories['amount'], 'kcal') }}
                                        @if ($calories['incomplete'])
                                            <span class="block text-xs">{{ __('Known subtotal · incomplete') }}</span>
                                        @endif
                                    @endif
                                    @if ($day['totals']['estimated'])
                                        <span class="block text-xs text-amber-800 dark:text-amber-300">{{ __('Includes estimates') }}</span>
                                    @endif
                                </td>
                                <td class="py-2 align-top tabular-nums">{{ $targets[$date] === null ? __('Unspecified') : FoodCatalog::quantityLabel($targets[$date], 'kcal') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    <flux:button :href="route('fitness.nutrition.analytics')" size="sm" variant="ghost" icon-trailing="chevron-right" class="min-h-10" wire:navigate>
        {{ __('Nutrition Analytics') }}
    </flux:button>
</section>
