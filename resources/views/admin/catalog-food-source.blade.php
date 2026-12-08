@use('App\Support\FoodCatalog')

<div class="space-y-1 text-sm wrap-anywhere">
    <flux:text size="sm">{{ __(FoodCatalog::SOURCES[$food->source_type]) }} @if (filled($food->source_reference)) · {{ $food->source_reference }} @endif</flux:text>
    @if ($food->hasModifiedNutrition())
        <flux:badge size="sm" color="amber">{{ __('Modified nutrition values') }}</flux:badge>
    @endif
    @if ($food->source_snapshot !== null && ($food->source_snapshot['type'] !== $food->source_type || $food->source_snapshot['reference'] !== $food->source_reference))
        <flux:text size="sm">
            {{ __('Original source') }} · {{ __(FoodCatalog::SOURCES[$food->source_snapshot['type']]) }}
            @if (filled($food->source_snapshot['reference'])) · {{ $food->source_snapshot['reference'] }} @endif
        </flux:text>
    @endif
</div>
