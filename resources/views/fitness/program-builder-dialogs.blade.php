@use('App\Models\WorkoutProgramDay')

<flux:modal name="edit-workout-program" :dismissible="false" :escapable="false" :closable="false" data-program-form
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'program-edit-title')"
    x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
    class="w-[calc(100%-2rem)] min-w-0 max-w-lg p-4 sm:p-6">
    @if ($editor === 'program')
        <div wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-5">
            <div class="flex min-w-0 items-start justify-between gap-3">
                <div class="min-w-0">
                    <flux:heading level="2" size="lg" id="program-edit-title" tabindex="-1" autofocus>{{ __('Edit program') }}</flux:heading>
                    <flux:text class="wrap-anywhere">{{ $program->name }}</flux:text>
                </div>
                <flux:button type="button" size="sm" variant="ghost" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
            </div>
            @include('fitness.workout-program-form', ['creating' => false])
        </div>
        @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-program-edit'])
    @endif
</flux:modal>

<flux:modal name="workout-day-editor" :dismissible="false" :escapable="false" :closable="false" data-program-form
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'program-day-title')"
    x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
    class="w-[calc(100%-2rem)] min-w-0 max-w-lg p-4 sm:p-6">
    @if ($editor === 'day')
        <form wire:submit="saveDay" wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-4">
            <div class="flex min-w-0 items-start justify-between gap-3">
                <div class="min-w-0">
                    <flux:heading level="2" size="lg" id="program-day-title" tabindex="-1" autofocus>{{ $dayId === null ? __('Add day') : __('Edit day') }}</flux:heading>
                    <flux:text class="wrap-anywhere">{{ $dayId === null ? $program->name : $program->days->find($dayId)?->name }}</flux:text>
                </div>
                <flux:button type="button" size="sm" variant="ghost" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
            </div>
            <flux:error name="program" />
            <flux:error name="dayDraft" />
            <div class="grid min-w-0 items-start gap-4 sm:grid-cols-2">
                <flux:input wire:model="dayDraft.name" :label="__('Day name')" maxlength="120" required />
                <flux:select wire:model="dayDraft.weekday" :label="__('Weekday')" :badge="__('Optional')">
                    <flux:select.option value="">{{ __('Unassigned') }}</flux:select.option>
                    @foreach (WorkoutProgramDay::WEEKDAYS as $dayNumber => $weekday)
                        <flux:select.option :value="$dayNumber">{{ __($weekday) }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:textarea wire:model="dayDraft.notes" :label="__('Notes')" :badge="__('Optional')" rows="2" maxlength="2000" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" data-editor-cancel x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary">{{ __('Save day') }}</flux:button>
            </div>
        </form>
        @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-day-edit'])
    @endif
</flux:modal>

<flux:modal name="program-exercise-editor" :dismissible="false" :escapable="false" :closable="false" data-program-form
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'program-exercise-title')"
    x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
    x-on:program-exercise-step-changed.window="$nextTick(() => { const dialog = $el.querySelector('dialog[open]'); if (dialog) { dialog.scrollTop = 0; dialog.querySelector('h2')?.focus({ preventScroll: true }); } })"
    class="w-[calc(100%-2rem)] min-w-0 max-w-3xl overflow-y-auto p-4 sm:p-6">
    @if ($editor === 'exercise')
        <div wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-4">
            <div class="flex min-w-0 items-start justify-between gap-3">
                <div class="min-w-0 space-y-1">
                    <flux:heading level="2" size="lg" id="program-exercise-title" tabindex="-1" autofocus>
                        @if ($pendingExercise !== null)
                            {{ __('Change exercise?') }}
                        @elseif ($this->detailExercise !== null)
                            {{ __('Exercise details') }}
                        @elseif ($pickerOpen)
                            {{ $entryId === null ? __('Add exercise') : __('Replace exercise') }}
                        @else
                            {{ $entryId === null ? __('Configure prescription') : __('Edit prescription') }}
                        @endif
                    </flux:heading>
                    @if ($day = $program->days->find($dayId))
                        <flux:text class="wrap-anywhere">{{ __('Workout day · :day', ['day' => $day->name]) }}</flux:text>
                    @endif
                </div>
                <flux:button type="button" size="sm" variant="ghost" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
            </div>
            <flux:error name="program" />

            @if ($pendingExercise !== null)
                <flux:text class="wrap-anywhere">{{ __('Switching to :exercise will clear prescription values that do not carry over. Other draft values will be kept.', ['exercise' => $pendingExercise['name']]) }}</flux:text>
                <div class="flex flex-wrap justify-between gap-2">
                    <flux:button type="button" variant="ghost" data-editor-cancel x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
                    <div class="flex flex-wrap gap-2">
                        <flux:button type="button" wire:click="cancelExerciseChange">{{ __('Keep current prescription') }}</flux:button>
                        <flux:button type="button" variant="primary" wire:click="confirmExerciseChange">{{ __('Change exercise') }}</flux:button>
                    </div>
                </div>
            @elseif ($this->detailExercise !== null)
                <x-exercise-details :exercise="$this->detailExercise" wire:key="program-picker-detail-{{ $detailsId }}" />
                <div class="flex flex-wrap justify-between gap-2">
                    <flux:button type="button" variant="ghost" data-editor-cancel x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
                    <div class="flex flex-wrap gap-2">
                        <flux:button type="button" wire:click="closeDetails">{{ __('Back to exercises') }}</flux:button>
                        @if (in_array($detailsId, $this->addedExerciseIds, true))
                            <flux:badge size="sm">{{ __('Already added') }}</flux:badge>
                        @else
                            <flux:button type="button" variant="primary" wire:click="chooseExercise({{ $detailsId }})">{{ __('Choose') }}</flux:button>
                        @endif
                    </div>
                </div>
            @elseif ($pickerOpen)
                @include('fitness.program-exercise-picker')
                <div class="flex flex-wrap justify-end gap-2">
                    @if ($recording !== null)
                        <flux:button type="button" variant="ghost" wire:click="closePicker">{{ __('Back to prescription') }}</flux:button>
                    @endif
                    <flux:button type="button" variant="ghost" data-editor-cancel x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
                </div>
            @elseif ($recording !== null)
                @include('fitness.program-prescription-form')
            @endif
        </div>
        @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-exercise-edit'])
    @endif
</flux:modal>
