@use('App\Support\FoodCatalog')

@php
    $serving = ($draft['reference_unit'] ?? null) === 'serving';
    $estimate = ($draft['source_type'] ?? null) === 'estimate';
    $sharedEditor = $sharedEditor ?? false;
    $lockedBasis = $sharedEditor && $editingId !== null;
    $documentedSource = in_array($draft['source_type'] ?? null, ['database', 'label', 'other'], true);
@endphp

<form wire:submit="{{ $sharedEditor ? 'saveCatalog' : 'saveFood' }}" wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-5">
    <div class="flex items-start justify-between gap-3">
        <flux:heading id="food-form-heading" level="2" size="lg" tabindex="-1" autofocus>{{ $editingId === null ? __('New food') : __('Edit food') }}</flux:heading>
        <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
    </div>
    <flux:error name="food" />
    @if ($sharedEditor)
        <flux:error name="catalog" />
    @endif
    <flux:error name="draft" />

    <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
        <flux:input wire:model="draft.name" :label="__('Food name')" maxlength="120" required />
        <flux:input wire:model="draft.name_km" :label="__('Khmer name')" :badge="__('Optional')" maxlength="120" />
        <flux:select wire:model="draft.category" :label="__('Category')">
            @foreach (FoodCatalog::CATEGORIES as $key => $label)
                <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:input wire:model="draft.brand" :label="__('Brand')" :badge="__('Optional')" maxlength="120" />
    </div>
    <flux:textarea wire:model="draft.description" :label="__('Description')" :badge="__('Optional')" rows="2" maxlength="2000" />

    <fieldset class="min-w-0 space-y-3">
        <legend class="text-sm font-semibold">{{ __('Nutritional reference') }}</legend>
        @if ($lockedBasis)
            <flux:text size="sm">{{ __('Create a replacement food to change its reference basis.') }}</flux:text>
        @endif
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            <flux:input wire:model="draft.reference_amount" type="number" inputmode="decimal" min="0.001" max="10000" step="0.001"
                :label="__('Reference amount')" :disabled="$lockedBasis" required />
            <flux:select wire:model.live.change="draft.reference_unit" :label="__('Reference unit')" :disabled="$lockedBasis">
                @foreach (FoodCatalog::UNITS as $key => $label)
                    <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <flux:input wire:model="draft.reference_label" :label="__('Reference label')" :badge="$serving ? null : __('Optional')"
            :required="$serving" :disabled="$lockedBasis" maxlength="120" :description="$serving ? __('Describe what the serving contains.') : null" />
        <div class="grid min-w-0 items-start gap-3 grid-cols-2">
            @foreach (FoodCatalog::NUTRIENTS as $field => $label)
                <flux:input :wire:model="'draft.'.$field" type="number" inputmode="decimal" min="0" step="0.001"
                    :label="__($label)" :badge="$field === 'calories_kcal' ? __('kcal') : __('g')" />
            @endforeach
        </div>
        <flux:text size="sm">{{ __('Enter at least one known value. Leave unknown values blank.') }}</flux:text>
        <flux:error name="draft.nutrition" />
    </fieldset>

    <fieldset class="min-w-0 space-y-3">
        <legend class="text-sm font-semibold">{{ __('Nutrition source') }}</legend>
        @if ($lockedBasis)
            <flux:text size="sm">{{ __('Corrections keep the original source and label the changed nutrition values.') }}</flux:text>
        @endif
        <flux:select wire:model.live.change="draft.source_type" :label="__('Source type')">
            @foreach (FoodCatalog::SOURCES as $key => $label)
                <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:textarea wire:model="draft.source_reference" :label="__('Source reference')" :badge="$documentedSource ? null : __('Optional')"
            :required="$documentedSource" :description="__('Add the database record ID, product label details, or other reference.')" rows="2" maxlength="500" />
        @unless ($estimate)
            <flux:checkbox wire:model="draft.is_estimated" :label="__('Estimated values')" />
        @endunless
    </fieldset>

    <div class="flex flex-wrap justify-end gap-2">
        <flux:button type="button" variant="ghost" data-editor-cancel x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
        <flux:button type="submit" variant="primary">{{ __('Save food') }}</flux:button>
    </div>
</form>
