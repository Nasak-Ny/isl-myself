@use('App\Support\FoodCatalog')

<dl class="grid min-w-0 grid-cols-2 gap-3 sm:grid-cols-4">
    @foreach (FoodCatalog::NUTRIENTS as $key => $label)
        @php($amount = $targetValues[$key])
        <div class="min-w-0">
            <dt class="text-sm text-zinc-600 wrap-anywhere dark:text-zinc-400">{{ __($label) }}</dt>
            <dd class="text-sm font-semibold tabular-nums wrap-anywhere">
                {{ $amount === null ? __('Unspecified') : FoodCatalog::quantityLabel($amount, $key === 'calories_kcal' ? 'kcal' : 'g') }}
            </dd>
        </div>
    @endforeach
</dl>
