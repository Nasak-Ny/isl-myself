@use('App\Support\FoodCatalog')

<dl class="grid min-w-0 grid-cols-2 gap-x-3 gap-y-2.5 {{ $compact ? 'sm:grid-cols-4' : 'sm:grid-cols-4 sm:gap-4' }}">
    @foreach (FoodCatalog::NUTRIENTS as $key => $label)
        @php($total = $totals[$key])
        <div class="min-w-0">
            <dt class="text-sm text-zinc-600 wrap-anywhere dark:text-zinc-400">{{ __($label) }}</dt>
            <dd data-diary-nutrient="{{ $key }}" class="font-semibold tabular-nums wrap-anywhere {{ $compact ? 'text-sm' : 'text-lg' }}">
                {{ $total['amount'] === null ? __('Unknown') : FoodCatalog::format($total['amount']).' '.($key === 'calories_kcal' ? __('kcal') : __('g')) }}
                @if ($total['incomplete'] && $total['amount'] !== null)
                    <span class="block text-xs font-normal text-zinc-600 dark:text-zinc-400">{{ __('Known subtotal · incomplete') }}</span>
                @endif
            </dd>
        </div>
    @endforeach
</dl>
