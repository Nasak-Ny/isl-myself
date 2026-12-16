@use('App\Models\Supplement')

<flux:text size="sm" class="tabular-nums">
    @if ($amounts === [])
        {{ __('No recorded amounts.') }}
    @else
        {{ implode(' · ', array_map(fn ($amount, $unit) => Supplement::quantityLabel((string) $amount, $unit), array_values($amounts), array_keys($amounts))) }}
    @endif
</flux:text>
