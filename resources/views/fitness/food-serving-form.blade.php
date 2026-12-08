@use('App\Models\FoodServing')
@use('App\Support\FoodCatalog')

@php
    $unit = $baseline['basis']['reference_unit'];
    $previous = $baseline['previous_basis'];
    $sharedEditor = $sharedEditor ?? false;
@endphp

<form wire:submit="{{ $sharedEditor ? 'saveCatalog' : 'saveServing' }}" wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-4">
    <div class="flex items-start justify-between gap-3">
        <flux:heading id="serving-form-heading" level="2" size="lg" tabindex="-1" autofocus>{{ $baseline['id'] === null ? __('New serving') : __('Edit serving') }}</flux:heading>
        <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
    </div>
    <flux:error name="serving" />
    @if ($sharedEditor)
        <flux:text class="wrap-anywhere">{{ $baseline['food_name'] }}</flux:text>
        <flux:error name="catalog" />
    @endif
    <flux:error name="draft" />
    @if ($previous !== null)
        <flux:callout icon="exclamation-triangle" color="amber">
            <flux:callout.text>
                {{ __('The food reference changed. Update the serving equivalent and confirm it before saving.') }}
                {{ __('Previous reference') }} · {{ FoodCatalog::quantityLabel($previous['reference_amount'], $previous['reference_unit']) }}
                @if (filled($previous['reference_label'])) · {{ $previous['reference_label'] }} @endif
            </flux:callout.text>
            <flux:callout.text>{{ __('Previous equivalent') }} · {{ FoodCatalog::quantityLabel($baseline['previous_equivalent'], $previous['reference_unit']) }}</flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
        <flux:input wire:model="draft.name" :label="__('Serving name')" maxlength="120" required />
        <flux:input wire:model="draft.name_km" :label="__('Khmer name')" :badge="__('Optional')" maxlength="120" />
    </div>
    <flux:input wire:model="draft.equivalent_amount" type="number" inputmode="decimal" step="0.001" min="0.001" max="10000"
        :label="__('Equivalent amount (:unit)', ['unit' => __(FoodCatalog::UNITS[$unit])])"
        :description="__('Enter how much of the food reference unit is in one portion.')" required />
    @if (filled($baseline['basis']['reference_label']))
        <flux:text size="sm" class="wrap-anywhere">{{ __('Reference label') }} · {{ $baseline['basis']['reference_label'] }}</flux:text>
    @endif

    <fieldset class="min-w-0 space-y-2">
        <legend class="text-sm font-semibold">{{ __('Food-specific measurement') }}</legend>
        <flux:text size="sm">{{ __('Enter a second measurement only when it describes the same portion of this food.') }}</flux:text>
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            <flux:input wire:model="draft.measure_amount" type="number" inputmode="decimal" step="0.001" min="0.001" max="10000"
                :label="__('Measured amount')" :badge="__('Optional')" />
            <flux:select wire:model="draft.measure_unit" :label="__('Measurement unit')" :badge="__('Optional')">
                <flux:select.option value="">{{ __('Choose a unit') }}</flux:select.option>
                @foreach (FoodServing::measureUnits($unit) as $measureUnit)
                    <flux:select.option :value="$measureUnit">{{ __(FoodCatalog::UNITS[$measureUnit]) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </fieldset>
    <flux:textarea wire:model="draft.source_reference" :label="__('Source reference')" :badge="__('Optional')" rows="2" maxlength="500" />
    <flux:checkbox wire:model="draft.is_estimated" :label="__('Estimated values')" />
    @if ($previous !== null)
        <flux:checkbox wire:model="draft.reviewed" :label="__('Confirm the equivalent amount for the current food reference.')" />
    @endif
    <div class="flex flex-wrap justify-end gap-2">
        <flux:button type="button" variant="ghost" data-editor-cancel x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" :wire:target="$sharedEditor ? 'saveCatalog' : 'saveServing'">{{ __('Save serving') }}</flux:button>
    </div>
</form>
