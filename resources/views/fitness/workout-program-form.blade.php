<form wire:submit="{{ $creating ? 'createProgram' : 'saveProgram' }}" class="space-y-4">
    <flux:error name="program" />
    <flux:error name="programDraft" />
    <flux:input wire:model="programDraft.name" :label="__('Program name')" maxlength="120" required />
    <flux:textarea wire:model="programDraft.description" :label="__('Description')" :badge="__('Optional')" rows="3" maxlength="2000" />
    <div class="flex flex-wrap justify-end gap-2">
        <flux:button type="button" variant="ghost" data-editor-cancel x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
        <flux:button type="submit" variant="primary">{{ $creating ? __('Create program') : __('Save program') }}</flux:button>
    </div>
</form>
