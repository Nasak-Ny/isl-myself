<div class="grid min-w-0 items-start gap-3 sm:grid-cols-[minmax(0,1fr)_10rem]">
    <flux:input wire:model="draft.name" :label="__('Recipe name')" maxlength="120" required />
    <flux:input wire:model="draft.serving_yield" type="number" inputmode="decimal" min="0.001" max="10000" step="0.001"
        :label="__('Serving yield')" :description:trailing="__('Servings in the full batch')" required />
</div>
<flux:field variant="inline">
    <flux:checkbox wire:model="draft.is_yield_estimated" />
    <flux:label>{{ __('Estimated yield') }}</flux:label>
    <flux:error name="draft.is_yield_estimated" />
</flux:field>
