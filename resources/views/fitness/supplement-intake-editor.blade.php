@use('App\Models\Supplement')
@use('App\Support\DateDisplay')
@use('Carbon\CarbonImmutable')

<flux:modal name="log-supplement-intake" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'log-supplement-intake-heading')"
    x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
    class="w-[calc(100%-2rem)] min-w-0 max-w-md p-4 sm:p-6">
    @if ($editorBaseline !== null)
        @php($source = $editorBaseline['source'])
        <form wire:submit="saveIntake" wire:ignore.self x-bind:hidden="confirmation !== null" class="min-w-0 space-y-4">
            <flux:heading id="log-supplement-intake-heading" level="2" size="lg" tabindex="-1" autofocus>
                {{ $editorBaseline['kind'] === 'planned' ? __('Log intake') : __('Log unplanned intake') }}
            </flux:heading>
            <flux:error name="intake" />
            @if ($editorBaseline['kind'] === 'unplanned')
                <flux:select wire:model.live.change="draft.supplement_id" :label="__('Supplement')" required>
                    <flux:select.option value="">{{ __('Choose a supplement.') }}</flux:select.option>
                    @foreach ($available as $id => $option)
                        <flux:select.option wire:key="unplanned-supplement-{{ $id }}" :value="$id">{{ $option['supplement']->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            @if ($source !== null)
                <flux:text size="sm" class="wrap-anywhere">
                    @if ($editorBaseline['kind'] === 'planned')
                        {{ $source['name'] }} · {{ $source['label'] }} ·
                    @endif
                    <time datetime="{{ $source['date'] }}">{{ DateDisplay::general(CarbonImmutable::parse($source['date'])) }}</time>
                </flux:text>
                <flux:input wire:model="draft.amount" type="number" inputmode="decimal" min="0.001" max="9999999.999" step="0.001"
                    :label="__('Amount taken (:unit)', ['unit' => Supplement::unitLabel($source['unit'])])" required />
            @endif
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" wire:loading.attr="disabled" wire:target="saveIntake">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary" :disabled="$source === null" wire:loading.attr="disabled"
                    wire:target="saveIntake,draft.supplement_id">{{ __('Log intake') }}</flux:button>
            </div>
        </form>
        @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-supplement-intake'])
    @endif
</flux:modal>
