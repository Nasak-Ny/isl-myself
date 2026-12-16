<div wire:ignore x-data="progressPhotoUpload({
        failed: @js(__('The photo could not be saved. Please try again.')),
        expired: @js(__('Reload the page and sign in again if needed.')),
        busy: @js(__('Another photo upload is in progress.')),
        tooLarge: @js(__('Choose a photo that is 10 MiB or smaller.')),
        unavailable: @js(__('Photo uploads are currently unavailable.')),
        refresh: @js(__('Photo uploaded. Reload the gallery to see it.')),
    })" x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)"
    x-on:submit.window.capture="guardLanguageSwitch($event)">
    <flux:modal name="progress-photo-upload" :closable="false" :dismissible="false" :escapable="false"
        x-init="$nextTick(() => setupDialog($el))" x-on:close="if (!uploading) resetUpload()"
        x-on:keydown.escape.stop.prevent="confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-xl p-4 sm:p-6">
        <form x-ref="form" method="post" enctype="multipart/form-data" action="{{ route('fitness.body-progress.photos.store', [], false) }}"
            x-on:submit.prevent="upload()" x-bind:hidden="confirmation !== null"
            x-on:input="inputsChanged($event)" class="min-w-0 space-y-4">
            @csrf
            <flux:heading level="2" id="progress-photo-upload-heading" size="lg">{{ __('Upload photo') }}</flux:heading>
            <fieldset x-bind:disabled="uploading || saved" class="min-w-0 space-y-4">
                <flux:field>
                    <flux:label for="progress-photo-file">{{ __('Photo file') }}</flux:label>
                    <input id="progress-photo-file" type="file" name="photo" accept="image/jpeg,image/png,image/webp" required
                        x-on:change="previewFile($event)" x-bind:aria-invalid="Boolean(errors.photo)"
                        aria-describedby="progress-photo-file-hint progress-photo-file-error"
                        class="block w-full min-w-0 truncate rounded-lg text-sm text-zinc-600 outline-offset-2 focus-visible:outline-2 focus-visible:outline-emerald-600 file:me-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:font-medium file:text-zinc-900 dark:text-zinc-300 dark:file:bg-zinc-700 dark:file:text-zinc-100" />
                    <flux:description id="progress-photo-file-hint">{{ __('JPEG, PNG or WebP, up to 10 MiB.') }}</flux:description>
                    <p id="progress-photo-file-error" x-cloak x-show="errors.photo" x-text="errors.photo" role="alert" class="text-sm text-red-600 dark:text-red-400"></p>
                </flux:field>
                <div x-cloak x-show="previewUrl" class="min-w-0 rounded-lg bg-zinc-100 dark:bg-zinc-800">
                    <img x-show="!previewMissing" x-on:error="previewMissing = true" x-bind:src="previewUrl || null"
                        alt="{{ __('Preview of selected photo') }}" class="mx-auto h-auto max-h-60 max-w-full rounded-lg object-contain" />
                    <p x-show="previewMissing" class="p-3 text-sm text-zinc-600 dark:text-zinc-300">{{ __('Photo preview unavailable.') }}</p>
                </div>
                @include('fitness.progress-photo-fields', ['upload' => true])
            </fieldset>
            <div x-cloak x-show="uploading" role="status" class="space-y-1">
                <flux:text x-text="progress === 100 ? @js(__('Processing photo…')) : @js(__('Uploading photo…'))"></flux:text>
                <progress class="block w-full accent-emerald-600" max="100" x-bind:value="progress" aria-label="{{ __('Upload progress') }}"></progress>
            </div>
            <p x-cloak x-show="errors.general" x-text="errors.general" role="alert" class="text-sm text-red-600 dark:text-red-400"></p>
            <p x-cloak x-show="saved && !uploading && !errors.general" role="status" class="text-sm">{{ __('Photo uploaded.') }}</p>
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="uploading || closing" x-text="saved ? @js(__('Close')) : @js(__('Cancel'))">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary" x-bind:disabled="uploading || saved || closing">{{ __('Upload photo') }}</flux:button>
            </div>
        </form>
        @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-progress-photo-upload'])
    </flux:modal>
</div>
