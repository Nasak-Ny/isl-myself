@use('App\Models\BodyMeasurement')

<div x-data="workoutDraftGuard('closeMeasurement', @js(array_map(fn ($field) => 'values.'.$field, array_keys(BodyMeasurement::labels()))))"
    x-on:close.capture="handleEditorClose($event)" x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
    <flux:modal name="body-measurement-form" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'body-measurement-heading')"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-xl p-4 sm:p-6">
        @if ($formOpen)
            <div wire:ignore.self x-bind:hidden="confirmation !== null">
                @include('fitness.body-measurement-form')
            </div>
            @include('fitness.workout-draft-confirmation', [
                'confirmationId' => 'discard-measurement',
                'confirmationMessage' => __('Your unsaved changes will be lost if you continue.'),
            ])
        @endif
    </flux:modal>
</div>
