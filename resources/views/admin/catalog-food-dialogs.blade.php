<flux:modal name="catalog-details" wire:close="closeDetails" class="w-[calc(100%-2rem)] min-w-0 max-w-lg"
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'catalog-details-heading')">
    @if ($this->detailFood !== null)
        @php($food = $this->detailFood)
        <div class="min-w-0 space-y-4">
            <div class="flex min-w-0 items-start gap-3">
                <x-food-image :$food />
                <div class="min-w-0 space-y-1">
                    <flux:heading id="catalog-details-heading" level="2" size="lg" class="wrap-anywhere">{{ $food->displayName(app()->getLocale()) }}</flux:heading>
                    @if (filled($food->description))
                        <flux:text size="sm" class="wrap-anywhere whitespace-pre-line">{{ $food->description }}</flux:text>
                    @endif
                </div>
            </div>
            @include('fitness.food-nutrients')
            @include('admin.catalog-food-source')
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Close') }}</flux:button></flux:modal.close>
                <flux:button :href="route('admin.servings.index', ['food' => $food->id])" icon-trailing="chevron-right">{{ __('Manage servings') }}</flux:button>
            </div>
        </div>
    @endif
</flux:modal>

<flux:modal name="catalog-image" :dismissible="false" :escapable="false" :closable="false" class="w-[calc(100%-2rem)] min-w-0 max-w-lg"
    x-data="{ confirmingDiscard: false }"
    x-on:close.capture="confirmingDiscard = false"
    x-effect="$el.querySelector('dialog').setAttribute('aria-labelledby', confirmingDiscard ? 'catalog-image-discard-heading' : 'catalog-image-heading')"
    x-on:keydown.escape.stop.prevent="confirmingDiscard ? $refs.keepImage.click() : $refs.cancelImage.click()">
    @if ($imageReview !== null)
        <form wire:submit="saveImage" x-show="!confirmingDiscard" class="min-w-0 space-y-4">
            <flux:heading id="catalog-image-heading" level="2" size="lg">{{ __('Food illustration') }}</flux:heading>
            <flux:text class="wrap-anywhere">{{ $imageReview['name'] }}</flux:text>
            @if ($this->imagePreview !== null)
                <img src="{{ $this->imagePreview }}" alt="{{ __('New illustration preview') }}" width="128" height="128"
                    class="size-32 rounded-xl border border-zinc-200 object-contain dark:border-white/10" />
            @else
                <x-food-image :food="$this->imageFood" size="detail" />
            @endif
            <flux:input type="file" accept="image/png" wire:model="illustration" :label="__('Upload PNG')"
                :description="__('A square 320 × 320 px PNG works best. Maximum 2 MB and 1,024 pixels per side.')" />
            <flux:text size="sm" wire:loading wire:target="illustration" role="status">{{ __('Uploading illustration…') }}</flux:text>
            <flux:error name="catalog" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" x-ref="cancelImage" wire:loading.attr="disabled" wire:target="illustration,saveImage"
                    x-on:click="if ($wire.illustration === null) { $wire.closeImage() } else { confirmingDiscard = true; $nextTick(() => $refs.imageDiscardHeading.focus()) }">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="illustration,saveImage">{{ __('Save illustration') }}</flux:button>
            </div>
        </form>
        <div x-cloak x-show="confirmingDiscard" class="space-y-4">
            <flux:heading id="catalog-image-discard-heading" level="2" size="lg" tabindex="-1" x-ref="imageDiscardHeading">{{ __('Discard unsaved changes?') }}</flux:heading>
            <flux:text>{{ __('You have unsaved changes. If you close this form, your changes will be lost.') }}</flux:text>
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" x-ref="keepImage"
                    x-on:click="confirmingDiscard = false; $nextTick(() => $refs.cancelImage.focus())">{{ __('Continue editing') }}</flux:button>
                <flux:button type="button" variant="danger" wire:click="closeImage" wire:loading.attr="disabled" wire:target="closeImage">{{ __('Discard changes') }}</flux:button>
            </div>
        </div>
    @endif
</flux:modal>
