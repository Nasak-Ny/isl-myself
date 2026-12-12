@use('App\Support\FoodCatalog')
@use('App\Models\FoodDiaryEntry')

@php
    $name = $entry->displayName(app()->getLocale());
    $portion = $entry->serving_snapshot;
    $portionName = app()->isLocale('km') && filled($portion['name_km'] ?? null) ? $portion['name_km'] : ($portion['name'] ?? null);
    $history = $history ?? false;
@endphp

<li wire:key="diary-entry-{{ $entry->id }}" data-diary-entry="{{ $entry->id }}" class="flex min-w-0 items-start gap-3 py-3">
    @if ($entry->isRecipe())
        <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-zinc-100 dark:bg-white/10">
            <flux:icon.book-open class="size-5 text-zinc-500 dark:text-zinc-300" aria-hidden="true" />
        </div>
    @else
        <x-food-image :food="$entry->food" :category="$entry->food_snapshot['category']" size="compact" />
    @endif
    <div class="min-w-0 flex-1 space-y-1">
        <flux:heading level="3" class="wrap-anywhere">{{ $name }}</flux:heading>
        @if ($history)
            <flux:text size="sm" class="wrap-anywhere">
                {{ __(FoodDiaryEntry::MEALS[$entry->meal_type]) }}
                @if (filled($entry->food_snapshot['brand'] ?? null)) · {{ $entry->food_snapshot['brand'] }} @endif
            </flux:text>
        @endif
        <flux:text size="sm" class="wrap-anywhere">
            {{ FoodCatalog::quantityLabel($entry->quantity, $entry->quantity_unit) }}
            @if ($portionName !== null) · {{ $portionName }}
            @elseif (filled($entry->food_snapshot['reference_basis']['reference_label'] ?? null)) · {{ $entry->food_snapshot['reference_basis']['reference_label'] }}
            @endif
            · {{ $entry->calories_kcal === null ? __('Unknown calories') : FoodCatalog::format($entry->calories_kcal).' '.__('kcal') }}
        </flux:text>
        @if (!$history && filled($entry->notes))
            <flux:text size="sm" class="whitespace-pre-line wrap-anywhere">{{ $entry->notes }}</flux:text>
        @endif
        @if ($entry->isRecipe() || $entry->is_estimated)
            <div class="flex flex-wrap gap-1.5">
                @if ($entry->isRecipe())
                    <flux:badge size="sm">{{ __('Recipe') }}</flux:badge>
                @endif
                @if ($entry->is_estimated)
                    <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
                @endif
            </div>
        @endif
    </div>
    <div class="flex shrink-0 items-center gap-1">
        @if ($history || $entry->isRecipe())
            <flux:button size="sm" variant="ghost" icon="information-circle" class="min-h-10"
                :aria-label="__('View details for :food', ['food' => $name])" wire:click="showDetails({{ $entry->id }})" />
        @endif
        <flux:dropdown align="end">
            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" class="min-h-10"
                :aria-label="__('Actions for :item', ['item' => $name])" />
            <flux:menu>
                <flux:menu.item icon="pencil-square" wire:click="editEntry({{ $entry->id }})">{{ __('Edit entry') }}</flux:menu.item>
                <flux:menu.item icon="trash" variant="danger" wire:click="confirmRemoval({{ $entry->id }})">{{ __('Remove entry') }}</flux:menu.item>
            </flux:menu>
        </flux:dropdown>
    </div>
</li>
