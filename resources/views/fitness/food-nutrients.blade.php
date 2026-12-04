@use('App\Support\FoodCatalog')

<flux:text size="sm" class="wrap-anywhere">
    {{ $food->referenceQuantity() }} @if (filled($food->reference_label)) · {{ $food->reference_label }} @endif
</flux:text>
<dl class="grid min-w-0 grid-cols-2 gap-x-3 gap-y-2 sm:grid-cols-4">
    @foreach (FoodCatalog::NUTRIENTS as $field => $label)
        @php($amount = $food->getAttribute($field))
        <div class="min-w-0">
            <dt class="text-sm text-zinc-600 wrap-anywhere dark:text-zinc-400">{{ __($label) }}</dt>
            <dd class="text-sm font-semibold tabular-nums {{ $amount === null ? 'text-zinc-600 dark:text-zinc-400' : '' }}">
                {{ $amount === null ? __('Unknown') : FoodCatalog::format($amount).' '.($field === 'calories_kcal' ? __('kcal') : __('g')) }}
            </dd>
        </div>
    @endforeach
</dl>
