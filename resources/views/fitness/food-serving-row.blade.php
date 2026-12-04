@use('App\Support\FoodCatalog')

@php
    $compatible = $option->isCompatibleWith($food);
    $personal = $option->user_id !== null;
    $name = $option->displayName($locale);
@endphp

<li wire:key="food-serving-{{ $option->id }}" data-serving-id="{{ $option->id }}"
    class="flex min-w-0 flex-wrap items-start justify-between gap-2 py-3 first:pt-0">
    <div class="min-w-0 flex-1 basis-40 space-y-1.5">
        <flux:heading level="3" class="wrap-anywhere">{{ $name }}</flux:heading>
        <flux:text size="sm" class="wrap-anywhere">
            {{ __('One portion equals :quantity', ['quantity' => FoodCatalog::quantityLabel($option->equivalent_amount, $option->reference_unit)]) }}
            @if ($option->measure_amount !== null && $option->measure_unit !== null)
                · {{ FoodCatalog::quantityLabel($option->measure_amount, $option->measure_unit) }}
            @endif
        </flux:text>
        <div class="flex flex-wrap gap-1">
            <flux:badge size="sm">{{ $personal ? __('Personal serving') : __('Shared serving') }}</flux:badge>
            @if ($option->is_estimated)
                <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
            @endif
            @unless ($compatible)
                <flux:badge size="sm" color="amber">{{ __('Needs reference review') }}</flux:badge>
            @endunless
        </div>
        @if (filled($option->source_reference))
            <flux:text size="sm" class="wrap-anywhere">{{ $option->source_reference }}</flux:text>
        @endif
    </div>
    <div class="flex flex-wrap items-center gap-1">
        @if ($compatible && ! $showArchived)
            <flux:button size="sm" class="min-h-10" wire:click="useServing({{ $option->id }})"
                :aria-label="__('Use :serving for the preview', ['serving' => $name])"
                :disabled="$selectedServingId === $option->id">{{ $selectedServingId === $option->id ? __('Selected') : __('Use serving') }}</flux:button>
        @endif
        @if ($personal && $food->archived_at === null)
            @if ($showArchived)
                <flux:button size="sm" class="min-h-10" wire:click="restoreServing({{ $option->id }})">{{ __('Restore serving') }}</flux:button>
            @else
                <flux:dropdown align="end">
                    <flux:button size="sm" class="min-h-10" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :item', ['item' => $name])" />
                    <flux:menu>
                        <flux:menu.item icon="pencil-square" wire:click="editServing({{ $option->id }})">{{ __('Edit serving') }}</flux:menu.item>
                        <flux:menu.item icon="archive-box" wire:click="confirmArchive({{ $option->id }})">{{ __('Archive serving') }}</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            @endif
        @endif
    </div>
</li>
