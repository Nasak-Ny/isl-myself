@use('App\Support\ExerciseClassification', 'Classification')

<div role="group" aria-label="{{ __('Filters') }}" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="sm:col-span-2 lg:col-span-4">
        <flux:input wire:model.live.debounce.400ms="filterInput.search" type="search" icon="magnifying-glass" :label="__('Search exercises')" maxlength="120" />
    </div>
    <flux:select wire:model.live.change="filterInput.source" :label="__('Catalog')">
        <flux:select.option value="all">{{ __('All exercises') }}</flux:select.option>
        <flux:select.option value="shared">{{ __('Shared exercises') }}</flux:select.option>
        <flux:select.option value="personal">{{ __('My exercises') }}</flux:select.option>
        @if ($includeArchived)
            <flux:select.option value="archived">{{ __('Archived exercises') }}</flux:select.option>
        @endif
    </flux:select>
    <flux:select wire:model.live.change="filterInput.equipment" :label="__('Equipment')">
        <flux:select.option value="">{{ __('Any equipment') }}</flux:select.option>
        @foreach (Classification::EQUIPMENT as $key => $label)
            <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
        @endforeach
    </flux:select>
    <flux:select wire:model.live.change="filterInput.muscle" :label="__('Muscle group')">
        <flux:select.option value="">{{ __('Any muscle group') }}</flux:select.option>
        @foreach (Classification::MUSCLES as $key => $label)
            <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
        @endforeach
    </flux:select>
    <flux:select wire:model.live.change="filterInput.role" :label="__('Muscle involvement')">
        <flux:select.option value="any">{{ __('Primary or secondary') }}</flux:select.option>
        <flux:select.option value="primary">{{ __('Primary only') }}</flux:select.option>
        <flux:select.option value="secondary">{{ __('Secondary only') }}</flux:select.option>
    </flux:select>
    <div class="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-4">
        <flux:button type="button" size="sm" variant="ghost" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
        <flux:error name="filterInput" />
    </div>
</div>
