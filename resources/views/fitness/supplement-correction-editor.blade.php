@use('App\Models\Supplement')
@use('App\Support\DateDisplay')
@use('App\Support\MeasurementAnalytics')

<flux:modal name="supplement-correction" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'supplement-correction-heading')"
    x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
    class="w-[calc(100%-2rem)] min-w-0 max-w-md p-4 sm:p-6">
    @if ($editorBaseline !== null)
        <form wire:submit="saveCorrection" wire:ignore.self x-bind:hidden="confirmation !== null" class="min-w-0 space-y-4">
            <flux:heading id="supplement-correction-heading" level="2" size="lg" tabindex="-1" autofocus>
                {{ $editorBaseline['recorded'] ? __('Correct intake') : __('Log intake') }}
            </flux:heading>
            <flux:text size="sm" class="wrap-anywhere">
                {{ $editorBaseline['name'] }} ·
                @if ($editorBaseline['label'] !== null)
                    {{ $editorBaseline['label'] }} ·
                @endif
                <time datetime="{{ $editorBaseline['date'] }}">{{ DateDisplay::general(MeasurementAnalytics::civilDate($editorBaseline['date'])) }}</time>
            </flux:text>
            @if ($editorBaseline['planned'] !== null)
                <flux:text size="sm">{{ __('Planned :amount', ['amount' => Supplement::quantityLabel($editorBaseline['planned'], $editorBaseline['unit'])]) }}</flux:text>
            @endif
            <flux:error name="intake" />
            <flux:input wire:model="draft.amount" type="number" inputmode="decimal" min="0.001" max="9999999.999" step="0.001"
                :label="__('Amount taken (:unit)', ['unit' => Supplement::unitLabel($editorBaseline['unit'])])" required />
            <div class="flex flex-wrap justify-end gap-2">
                @if ($editorBaseline['recorded'])
                    <flux:button type="button" variant="ghost" class="me-auto" wire:click="undoCorrection"
                        wire:confirm="{{ __('Undo this recorded intake?') }}" wire:loading.attr="disabled" wire:target="saveCorrection,undoCorrection">{{ __('Undo intake') }}</flux:button>
                @endif
                <flux:button type="button" variant="ghost" x-on:click="requestDiscard()">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveCorrection,undoCorrection">
                    {{ $editorBaseline['recorded'] ? __('Save correction') : __('Log intake') }}
                </flux:button>
            </div>
        </form>
        @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-supplement-correction'])
    @endif
</flux:modal>
