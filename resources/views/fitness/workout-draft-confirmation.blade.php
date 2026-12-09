<div hidden wire:ignore.self x-bind:hidden="confirmation === null" class="space-y-4">
    <flux:heading level="2" size="lg" id="{{ $confirmationId }}" data-discard-heading tabindex="-1">{{ __('Discard unsaved changes?') }}</flux:heading>
    <flux:text>{{ $confirmationMessage ?? __('You have unsaved changes. If you close this form, your changes will be lost.') }}</flux:text>
    <div class="flex flex-wrap justify-end gap-2">
        <flux:button type="button" variant="ghost" x-on:click="continueEditing()" x-bind:disabled="closing">{{ __('Continue editing') }}</flux:button>
        <flux:button type="button" variant="danger" x-on:click="discardChanges()" x-bind:disabled="closing">{{ __('Discard changes') }}</flux:button>
    </div>
</div>
