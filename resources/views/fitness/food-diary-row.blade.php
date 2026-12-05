@use('App\Support\FoodCatalog')

@php
    $name = $entry->displayName(app()->getLocale());
    $portion = $entry->serving_snapshot;
    $portionName = app()->isLocale('km') && filled($portion['name_km'] ?? null) ? $portion['name_km'] : ($portion['name'] ?? null);
@endphp

<li wire:key="diary-entry-{{ $entry->id }}" data-diary-entry="{{ $entry->id }}" class="flex min-w-0 items-start gap-3 py-3">
    <x-food-image :food="$entry->food" :category="$entry->food_snapshot['category']" size="compact" />
    <div class="min-w-0 flex-1 space-y-1">
        <flux:heading level="3" class="wrap-anywhere">{{ $name }}</flux:heading>
        <flux:text size="sm" class="wrap-anywhere">
            {{ FoodCatalog::quantityLabel($entry->quantity, $entry->quantity_unit) }}
            @if ($portionName !== null) · {{ $portionName }}
            @elseif (filled($entry->food_snapshot['reference_basis']['reference_label'])) · {{ $entry->food_snapshot['reference_basis']['reference_label'] }}
            @endif
            · {{ $entry->calories_kcal === null ? __('Unknown calories') : FoodCatalog::format($entry->calories_kcal).' '.__('kcal') }}
        </flux:text>
        @if (filled($entry->notes))
            <flux:text size="sm" class="whitespace-pre-line wrap-anywhere">{{ $entry->notes }}</flux:text>
        @endif
        @if ($entry->is_estimated)
            <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
        @endif
    </div>
    <flux:dropdown align="end">
        <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" class="min-h-10"
            :aria-label="__('Actions for :item', ['item' => $name])" />
        <flux:menu>
            <flux:menu.item icon="pencil-square" wire:click="editEntry({{ $entry->id }})">{{ __('Edit entry') }}</flux:menu.item>
            <flux:menu.item icon="trash" variant="danger" wire:click="confirmRemoval({{ $entry->id }})">{{ __('Remove entry') }}</flux:menu.item>
        </flux:menu>
    </flux:dropdown>
</li>
