@use('App\Support\DateDisplay')
@use('Carbon\CarbonImmutable')

<flux:modal name="remove-journal-entry" wire:close="cancelRemoval"
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'remove-journal-heading')"
    class="w-[calc(100%-2rem)] min-w-0 max-w-lg">
    @if ($pendingRemoval !== null)
        <div class="space-y-4">
            <flux:heading id="remove-journal-heading" level="2" size="lg">{{ __('Delete journal entry?') }}</flux:heading>
            <flux:text>{{ __('Permanently delete the journal entry for :date?', ['date' => DateDisplay::general(CarbonImmutable::parse($pendingRemoval['date']))]) }}</flux:text>
            <flux:error name="removal" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="danger" wire:click="removeEntry" wire:loading.attr="disabled" wire:target="removeEntry">{{ __('Delete entry') }}</flux:button>
            </div>
        </div>
    @endif
</flux:modal>
