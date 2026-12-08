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


<flux:modal name="catalog-image" :dismissible="false" :escapable="false" :closable="false"
    class="w-[calc(100%-2rem)] min-w-0 max-w-lg p-4 sm:p-6">
    @if ($imageReview !== null)
        <div wire:key="catalog-image-editor-{{ $imageReview['token'] }}"
            x-data="foodIllustrationCropper(@js($imageReview['token']), @js([
                'invalid' => __('Choose a valid JPG, PNG or WebP image.'),
                'animated' => __('Choose a still image. Animated images are unsupported.'),
                'fileSize' => __('Choose an image up to 10 MiB.'),
                'dimensions' => __('Choose an image up to 8,192 pixels on each side and 40 megapixels total.'),
                'processing' => __('The crop could not be prepared. Try again or choose another image.'),
                'upload' => __('The illustration could not be uploaded. Try saving again.'),
                'save' => __('The request could not be completed. Try again.'),
            ]))"
            x-on:keydown.escape.stop.prevent="confirmation ? continueEditing() : requestDiscard()"
            x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)"
            x-on:pagehide.window="release()">
            <form x-on:submit.prevent="save()" wire:ignore.self x-bind:hidden="confirmation !== null" class="min-w-0 space-y-4">
                <div class="space-y-1">
                    <flux:heading id="catalog-image-heading" level="2" size="lg">{{ __('Food illustration') }}</flux:heading>
                    <flux:text class="wrap-anywhere">{{ $imageReview['name'] }}</flux:text>
                </div>
                <flux:text size="sm" id="catalog-image-guidance">{{ __('Choose a JPG, PNG or WebP image, then adjust the crop. Your illustration will be resized and optimized automatically.') }}</flux:text>

                <div x-show="!ready" class="flex justify-center">
                    <x-food-image :food="$this->imageFood" size="detail" />
                </div>
                <div x-cloak x-show="ready" class="mx-auto min-w-0 max-w-96 space-y-3" wire:ignore>
                    <div x-ref="crop" tabindex="0" role="group" aria-label="{{ __('Position illustration') }}" aria-describedby="catalog-crop-help"
                        x-on:pointerdown="startDrag($event)" x-on:pointermove="moveDrag($event)"
                        x-on:pointerup="stopDrag($event)" x-on:lostpointercapture="stopDrag($event)" x-on:keydown="moveWithKeys($event)"
                        class="relative aspect-square touch-none cursor-grab overflow-hidden rounded-xl border border-zinc-200 bg-zinc-100 select-none focus-visible:outline-2 focus-visible:outline-offset-3 focus-visible:outline-emerald-600 active:cursor-grabbing dark:border-white/10 dark:bg-zinc-800 dark:focus-visible:outline-emerald-400">
                        <canvas x-ref="preview" width="384" height="384" aria-hidden="true" class="pointer-events-none block size-full"></canvas>
                        <div aria-hidden="true" class="pointer-events-none absolute inset-[8.333333%] rounded-xs border border-white/85 shadow-[0_0_0_100vmax_rgba(0,0,0,0.5)]">
                            <div class="absolute inset-y-0 left-1/3 border-s border-white/40"></div>
                            <div class="absolute inset-y-0 left-2/3 border-s border-white/40"></div>
                            <div class="absolute inset-x-0 top-1/3 border-t border-white/40"></div>
                            <div class="absolute inset-x-0 top-2/3 border-t border-white/40"></div>
                        </div>
                    </div>
                    <flux:text id="catalog-crop-help" size="sm">{{ __('Drag the image or use the arrow keys to position it.') }}</flux:text>
                    <div class="space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <flux:label for="catalog-image-zoom">{{ __('Zoom') }}</flux:label>
                            <span aria-hidden="true" class="text-xs tabular-nums text-zinc-600 dark:text-zinc-400" x-text="Math.round(zoom * 100) + '%'"></span>
                        </div>
                        <input id="catalog-image-zoom" type="range" min="1" max="4" step="0.01" x-bind:value="zoom"
                            x-bind:aria-valuetext="Math.round(zoom * 100) + '%'" x-on:input="setZoom($event.target.value)" x-bind:disabled="busy"
                            class="min-h-9 w-full cursor-pointer rounded-md accent-emerald-700 focus-visible:outline-2 focus-visible:outline-emerald-600 disabled:cursor-default dark:accent-emerald-400 dark:focus-visible:outline-emerald-400" />
                    </div>
                </div>

                <input x-ref="source" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" hidden
                    aria-describedby="catalog-image-guidance" x-on:change="selectImage($event)" x-bind:disabled="busy" />
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button type="button" x-ref="choose" x-on:click="chooseImage()" x-bind:disabled="busy" aria-describedby="catalog-image-guidance">
                        <span x-show="!ready">{{ __('Choose image') }}</span>
                        <span x-cloak x-show="ready">{{ __('Change image') }}</span>
                    </flux:button>
                    <flux:button type="button" variant="ghost" x-cloak x-show="ready" x-on:click="resetCrop()" x-bind:disabled="busy">{{ __('Reset crop') }}</flux:button>
                </div>

                <p x-cloak x-show="error" x-text="error" role="alert" class="text-sm text-red-600 dark:text-red-400"></p>
                <div x-cloak x-show="showServerErrors && !error && !phase">
                    <flux:error name="illustration" />
                    <flux:error name="catalog" />
                </div>
                <div role="status" class="space-y-1 text-sm text-zinc-600 dark:text-zinc-400">
                    <p x-cloak x-show="phase === 'decoding'">{{ __('Opening image…') }}</p>
                    <p x-cloak x-show="phase === 'processing'">{{ __('Preparing crop…') }}</p>
                    <p x-cloak x-show="phase === 'uploading'">{{ __('Uploading illustration…') }}</p>
                    <p x-cloak x-show="phase === 'saving'">{{ __('Saving illustration…') }}</p>
                    <progress x-cloak x-show="phase === 'uploading'" max="100" x-bind:value="progress" aria-label="{{ __('Uploading illustration…') }}"
                        class="h-2 w-full accent-emerald-700 dark:accent-emerald-400"></progress>
                </div>

                <div class="flex flex-wrap justify-end gap-2">
                    <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="busy">{{ __('Cancel') }}</flux:button>
                    <flux:button type="submit" variant="primary" disabled x-bind:disabled="!ready || phase !== ''">{{ __('Save illustration') }}</flux:button>
                </div>
            </form>

            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'catalog-image-discard-heading'])
        </div>
    @endif
</flux:modal>
