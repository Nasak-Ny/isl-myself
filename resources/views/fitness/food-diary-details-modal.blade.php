<flux:modal name="food-history-details" wire:close="closeDetails" class="w-[calc(100%-2rem)] min-w-0 max-w-2xl p-4 sm:p-6"
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'history-entry-heading')">
    @if ($detailsId !== null)
        @if ($this->details?->isRecipe())
            @include('fitness.recipe-diary-details', ['entry' => $this->details])
        @elseif ($this->details !== null)
            @include('fitness.food-history-details', ['entry' => $this->details])
        @else
            <flux:heading level="2" id="history-entry-heading">{{ __('This entry is no longer available.') }}</flux:heading>
        @endif
    @endif
</flux:modal>
