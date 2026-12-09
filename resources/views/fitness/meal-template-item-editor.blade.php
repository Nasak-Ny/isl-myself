@use('App\Support\FoodCatalog')

@php
    $saved = $selection === null ? $this->editingItem : null;
    $food = $this->selectedFood;
    $serving = $this->selectedServing;
    $canPreview = $saved !== null || !$this->sourceChanged;
    $units = $saved === null ? $this->quantityUnits : [$saved->quantity_unit];
    $unit = $units[0] ?? null;
    $preview = $this->preview;
    $savedSourceState = $saved?->sourceState();
@endphp

<div wire:key="meal-template-item-editor" class="min-w-0 space-y-4">
    <flux:error name="entry" />
    <div class="space-y-2">
        @if ($saved !== null || $food !== null)
            <flux:heading level="3" class="wrap-anywhere">{{ ($saved ?? $food)->displayName(app()->getLocale()) }}</flux:heading>
        @endif
        @if ($saved !== null)
            <flux:text>{{ __('Uses the saved nutrition reference.') }}</flux:text>
            @if ($savedSourceState === 'changed')
                <flux:text>{{ __('The catalog values changed. Review the current values before replacing the saved nutrition.') }}</flux:text>
            @elseif ($savedSourceState === 'unavailable')
                <flux:text>{{ __('This food or serving is unavailable. Choose an active replacement or keep the saved values.') }}</flux:text>
            @endif
        @elseif (!$canPreview)
            <flux:text>{{ __('The food or serving changed. Review the current selection before saving.') }}</flux:text>
        @endif
        <div class="flex flex-wrap gap-2">
            <flux:button size="sm" wire:click="chooseAnotherFood">{{ __('Choose food') }}</flux:button>
            @if (in_array($savedSourceState, ['current', 'changed'], true) || ($selection !== null && !$canPreview))
                <flux:button size="sm" wire:click="reviewSources">{{ $savedSourceState === 'current' ? __('Change serving') : __('Review current selection') }}</flux:button>
            @endif
        </div>
    </div>
    @if ($saved === null && $canPreview)
        @include('fitness.food-picker-servings')
    @endif

    @if ($canPreview)
        <form wire:submit="save" class="min-w-0 space-y-4">
            <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
                <flux:input wire:model.live.debounce.350ms="draft.quantity" type="number" inputmode="decimal" min="0.001" max="10000" step="0.001"
                    :label="count($units) === 1 ? __('Quantity (:unit)', ['unit' => $unit === 'portion' ? __('Portions') : __(FoodCatalog::UNITS[$unit])]) : __('Quantity')" required />
                @if (count($units) > 1)
                    <flux:select wire:model.live.change="quantityUnit" :label="__('Quantity unit')">
                        @foreach ($units as $option)
                            <flux:select.option :value="$option">{{ $option === 'portion' ? __('Portions') : __(FoodCatalog::UNITS[$option]) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
            </div>
            <div aria-live="polite" class="space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
                @if ($preview === null)
                    <flux:text>{{ __('Enter a positive quantity up to 10,000 within the supported equivalent range.') }}</flux:text>
                @else
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:text>{{ __('Equivalent to :quantity', ['quantity' => FoodCatalog::quantityLabel($preview['equivalent_amount'], $preview['reference_basis']['reference_unit'])]) }}</flux:text>
                        @if ($preview['is_estimated'])
                            <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
                        @endif
                    </div>
                    @include('fitness.food-diary-totals', [
                        'totals' => array_map(fn ($amount) => ['amount' => $amount, 'incomplete' => false], $preview['nutrients']),
                        'compact' => true,
                    ])
                @endif
            </div>
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" x-on:click="requestDiscard()">{{ __('Cancel') }}</flux:button>
                <flux:button variant="primary" type="submit" :disabled="$stale">{{ $saveLabel ?? __('Save item') }}</flux:button>
            </div>
        </form>
    @endif
</div>
