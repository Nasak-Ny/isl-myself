@use('App\Support\DateDisplay')

<div x-data="workoutDraftGuard('closeDetails', [])" x-on:close.capture="handleEditorClose($event)"
    x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)"
    x-on:submit.window.capture="guardLanguageSwitch($event)">
    <flux:modal name="progress-photo-details" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'progress-photo-details-heading')"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-2xl p-4 sm:p-6">
        @if ($photoId !== null)
            <div x-bind:hidden="confirmation !== null" wire:ignore.self class="min-w-0 space-y-4">
                @if ($this->selectedPhoto === null)
                    <flux:heading level="2" id="progress-photo-details-heading">{{ __('This photo is no longer available.') }}</flux:heading>
                    <flux:button type="button" variant="ghost" x-on:click="requestDiscard()">{{ __('Close') }}</flux:button>
                @elseif ($dialogMode === 'edit')
                    <form wire:submit="savePhoto" class="space-y-4">
                        <flux:heading level="2" id="progress-photo-details-heading" size="lg" tabindex="-1" x-init="$nextTick(() => $el.focus())">{{ __('Edit photo details') }}</flux:heading>
                        <flux:error name="photo" />
                        @include('fitness.progress-photo-fields', ['upload' => false])
                        <div class="flex flex-wrap justify-end gap-2">
                            <flux:button type="button" variant="ghost" x-on:click="requestDiscard(() => $wire.returnToDetails())" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
                            <flux:button type="submit" variant="primary">{{ __('Save changes') }}</flux:button>
                        </div>
                    </form>
                @elseif ($dialogMode === 'delete')
                    <form wire:submit="deletePhoto" class="space-y-4">
                        <flux:heading level="2" id="progress-photo-details-heading" size="lg" tabindex="-1" x-init="$nextTick(() => $el.focus())">{{ __('Delete this photo?') }}</flux:heading>
                        <flux:text>{{ __('This permanently removes the photo and its notes from your gallery.') }}</flux:text>
                        <flux:error name="photo" />
                        <div class="flex flex-wrap justify-end gap-2">
                            <flux:button type="button" variant="ghost" wire:click="returnToDetails">{{ __('Cancel') }}</flux:button>
                            <flux:button type="submit" variant="danger">{{ __('Delete photo') }}</flux:button>
                        </div>
                    </form>
                @else
                    @php($photo = $this->selectedPhoto)
                    <div wire:key="photo-details-{{ $photo->id }}" class="min-w-0 space-y-4">
                        <header class="flex min-w-0 items-start justify-between gap-3">
                            <div class="min-w-0 space-y-1">
                                <flux:heading level="2" id="progress-photo-details-heading" size="lg" tabindex="-1" x-init="$nextTick(() => $el.focus())">{{ $angles[$photo->angle] }}</flux:heading>
                                <flux:text><time datetime="{{ $photo->photo_date->toDateString() }}">{{ DateDisplay::general($photo->photo_date) }}</time></flux:text>
                            </div>
                            <flux:dropdown>
                                <flux:button type="button" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Photo actions')" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil-square" wire:click="editPhoto">{{ __('Edit photo details') }}</flux:menu.item>
                                    <flux:menu.item icon="trash" variant="danger" wire:click="confirmDeletion">{{ __('Delete photo') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </header>
                        @include('fitness.progress-photo-image', ['variant' => 'image', 'alt' => $angles[$photo->angle]])
                        @if (filled($photo->notes))
                            <flux:text class="whitespace-pre-wrap wrap-anywhere">{{ $photo->notes }}</flux:text>
                        @endif
                        <div class="flex flex-wrap justify-end gap-2">
                            <flux:button :href="route('fitness.body-progress.photos.download', $photo->id)" icon="arrow-down-tray">{{ __('Download JPEG') }}</flux:button>
                            <flux:button type="button" variant="ghost" x-on:click="requestDiscard()">{{ __('Close') }}</flux:button>
                        </div>
                    </div>
                @endif
            </div>
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-progress-photo-details'])
        @endif
    </flux:modal>
</div>
