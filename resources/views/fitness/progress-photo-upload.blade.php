<div wire:ignore x-data="progressPhotoUpload({
        failed: @js(__('The photo could not be saved. Please try again.')),
        expired: @js(__('Reload the page and sign in again if needed.')),
        busy: @js(__('Another photo upload is in progress.')),
        tooLarge: @js(__('Choose a photo that is 10 MiB or smaller.')),
        invalidFile: @js(__('Choose a valid still JPEG, PNG or WebP within the photo limits.')),
        singleFile: @js(__('Select one photo at a time.')),
        previewUnavailable: @js(__('Photo preview unavailable.')),
        unavailable: @js(__('Photo uploads are currently unavailable.')),
        refresh: @js(__('Photo uploaded. Reload the gallery to see it.')),
    }, @js(app()->getLocale()))" x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)"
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
                <div class="space-y-2">
                    <input type="file" name="photo" x-ref="photoInput" hidden
                        accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                        aria-label="{{ __('Photo file') }}" x-on:change="previewFile($event)" />
                    <div class="w-full min-w-0 rounded-xl border border-dashed p-4 motion-safe:transition-colors"
                        x-bind:class="dragging
                            ? 'border-emerald-600 bg-emerald-50 dark:border-emerald-400 dark:bg-emerald-950/40'
                            : 'border-zinc-300 bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-900/40'"
                        x-on:dragover.prevent="dragOver($event)" x-on:dragleave="dragLeave($event)" x-on:drop.prevent="dropFiles($event)">
                        <div x-show="!file" class="flex flex-col items-center gap-3 py-3 text-center">
                            <div class="grid size-11 place-items-center rounded-xl border border-zinc-200 bg-white text-zinc-600 dark:border-white/10 dark:bg-zinc-800 dark:text-zinc-300">
                                <flux:icon.arrow-up-tray class="size-5" aria-hidden="true" />
                            </div>
                            <div class="space-y-1">
                                <flux:heading level="3">{{ __('Drag and drop a photo') }}</flux:heading>
                                <flux:text id="progress-photo-file-hint">{{ __('JPEG, PNG or WebP, up to 10 MiB.') }}</flux:text>
                            </div>
                            <flux:button type="button" size="sm" class="min-h-11"
                                x-ref="browsePhotos" x-on:click="$refs.photoInput.click()"
                                aria-describedby="progress-photo-file-hint progress-photo-file-error">{{ __('Browse files') }}</flux:button>
                        </div>

                        <div x-cloak x-show="file" class="min-w-0 space-y-3">
                            <div x-show="previewUrl && !previewMissing" class="min-w-0 rounded-lg bg-zinc-100 dark:bg-zinc-800">
                                <img x-bind:src="previewUrl || null" x-on:load="previewLoaded($el.src)" x-on:error="previewFailed($el.src)"
                                    alt="{{ __('Preview of selected photo') }}" draggable="false"
                                    class="mx-auto h-auto max-h-56 w-auto max-w-full rounded-lg object-contain" />
                            </div>
                            <div class="flex min-w-0 flex-wrap items-center justify-between gap-x-3 gap-y-2">
                                <div class="min-w-0 flex-1 basis-40" role="status">
                                    <p class="text-sm font-medium wrap-anywhere" x-text="file?.name"></p>
                                    <flux:text size="sm" x-text="fileSize"></flux:text>
                                </div>
                                <div class="flex flex-wrap gap-1">
                                    <flux:button type="button" size="sm" class="min-h-11" variant="ghost" x-ref="replacePhoto"
                                        x-on:click="$refs.photoInput.click()" aria-describedby="progress-photo-file-error">{{ __('Replace photo') }}</flux:button>
                                    <flux:button type="button" size="sm" class="min-h-11" variant="ghost"
                                        x-on:click="removeFile()">{{ __('Remove photo') }}</flux:button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p id="progress-photo-file-error" x-cloak x-show="errors.photo" x-text="errors.photo" role="alert" class="text-sm text-red-600 dark:text-red-400"></p>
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
                <flux:button type="submit" variant="primary" disabled :loading="false" x-bind:disabled="!canUpload">{{ __('Upload photo') }}</flux:button>
            </div>
        </form>
        @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-progress-photo-upload'])
    </flux:modal>
</div>
