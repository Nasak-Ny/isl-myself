<flux:modal name="diary-entry" :dismissible="false" :escapable="false" :closable="false" data-food-form
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'food-diary-heading')"
    x-on:food-diary-step.window="$nextTick(() => $el.querySelector('[data-diary-step-focus]')?.focus())"
    x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
    class="w-[calc(100%-2rem)] min-w-0 max-w-2xl p-4 sm:p-6">
    @if ($editorBaseline !== null)
        <div class="min-w-0 space-y-4" wire:ignore.self x-bind:hidden="confirmation !== null">
            <div class="flex items-start justify-between gap-3">
                <flux:heading id="food-diary-heading" level="2" size="lg" tabindex="-1" autofocus data-diary-step-focus>
                    {{ match ($editorBaseline['templateMode'] ?? null) {
                        'capture' => __('Save as template'),
                        'log' => isset($editorBaseline['templateId']) ? __('Preview meal template') : __('Use template'),
                        default => isset($editorBaseline['id']) ? __('Edit diary entry') : (
                            $choosingFood ? ($pickerTab === 'recipe' ? __('Select recipe') : __('Select food')) : __('Configure portion')
                        ),
                    } }}
                </flux:heading>
                <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
            </div>
            @if (($editorBaseline['templateMode'] ?? null) === 'capture')
                @include('fitness.food-diary-template-capture')
            @elseif (($editorBaseline['templateMode'] ?? null) === 'log')
                @include('fitness.food-diary-template-log')
            @elseif ($choosingFood)
                <flux:radio.group variant="segmented" wire:model.live="pickerTab" :aria-label="__('Diary picker')">
                    <flux:radio value="food">{{ __('Foods') }}</flux:radio>
                    <flux:radio value="recipe">{{ __('Recipes') }}</flux:radio>
                </flux:radio.group>
                @if ($pickerTab === 'recipe')
                    @include('fitness.recipe-diary-picker')
                @else
                    @include('fitness.food-diary-picker')
                @endif
            @elseif ((isset($editorBaseline['token']) && $recipeSelection !== null) || $this->editingEntry?->isRecipe())
                @include('fitness.recipe-diary-editor')
            @else
                @include('fitness.food-diary-editor', ['allowsDateCorrection' => $allowsDateCorrection])
            @endif
        </div>
        @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-diary-entry'])
    @endif
</flux:modal>

<flux:modal name="remove-diary-entry" wire:close="cancelRemoval"
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'remove-diary-entry-heading')"
    class="w-[calc(100%-2rem)] min-w-0 max-w-lg">
    @if ($pendingRemoval !== null)
        <div class="space-y-4">
            <flux:heading id="remove-diary-entry-heading" level="2" size="lg">{{ __('Remove diary entry?') }}</flux:heading>
            <flux:text class="wrap-anywhere">{{ __('Remove :food from this day?', ['food' => $pendingRemoval['name']]) }}</flux:text>
            <flux:error name="entry" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="danger" wire:click="removeEntry" wire:loading.attr="disabled" wire:target="removeEntry">{{ __('Remove entry') }}</flux:button>
            </div>
        </div>
    @endif
</flux:modal>
