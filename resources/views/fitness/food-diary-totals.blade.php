@use('App\Support\FoodCatalog')

<dl class="grid min-w-0 grid-cols-2 gap-x-3 gap-y-2.5 {{ $columnClasses ?? ($compact ? 'sm:grid-cols-4' : 'sm:grid-cols-4 sm:gap-4') }}">
    @foreach (FoodCatalog::NUTRIENTS as $key => $label)
        @continue(!($showLogged ?? true) && !isset($comparisons[$key]))
        @php($total = $totals[$key])
        @php($unit = $key === 'calories_kcal' ? 'kcal' : 'g')
        <div class="min-w-0">
            <dt class="text-sm text-zinc-600 wrap-anywhere dark:text-zinc-400">{{ __($label) }}</dt>
            @if ($showLogged ?? true)
                <dd data-diary-nutrient="{{ $key }}" class="font-semibold tabular-nums wrap-anywhere {{ $compact ? 'text-sm' : 'text-lg' }}">
                    {{ $total['amount'] === null ? __('Unknown') : FoodCatalog::quantityLabel($total['amount'], $unit) }}
                    @if ($total['incomplete'] && $total['amount'] !== null)
                        <span class="block text-xs font-normal text-zinc-600 dark:text-zinc-400">{{ __('Known subtotal · incomplete') }}</span>
                    @endif
                </dd>
            @endif
            @if (isset($comparisons[$key]))
                @include('fitness.nutrition-target-comparison', ['comparison' => $comparisons[$key]])
            @endif
        </div>
    @endforeach
</dl>
