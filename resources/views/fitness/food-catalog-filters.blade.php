@use('App\Support\FoodCatalog')

<div role="group" aria-label="{{ __('Filters') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr]">
    <flux:input wire:model.live.debounce.400ms="filterInput.search" type="search" icon="magnifying-glass"
        :label="__('Search foods and brands')" maxlength="120" class="sm:col-span-2 lg:col-span-1" />
    <flux:select wire:model.live.change="filterInput.category" :label="__('Category')">
        <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
        @foreach (FoodCatalog::CATEGORIES as $key => $label)
            <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
        @endforeach
    </flux:select>
    <flux:select wire:model.live.change="filterInput.source" :label="__('Catalog')">
        @foreach ($sources as $key => $label)
            <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
        @endforeach
    </flux:select>
</div>
