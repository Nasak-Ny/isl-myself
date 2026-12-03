@use('App\Support\FitnessMeasurementUnits')

<flux:modal name="workout-picker" wire:close="closePicker" class="w-full max-w-3xl">
    @if ($pickerOpen)
        <div class="space-y-4">
            <flux:heading level="2" size="lg">{{ __('Add exercise') }}</flux:heading>
            <flux:error name="workout" />
            @if ($this->detailExercise)
                <x-exercise-details :exercise="$this->detailExercise" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:button wire:click="closeExerciseDetails">{{ __('Back to exercises') }}</flux:button>
                    @if (in_array($detailsId, $this->addedExerciseIds, true))
                        <flux:badge size="sm">{{ __('Already added') }}</flux:badge>
                    @else
                        <flux:button variant="primary" wire:click="chooseExercise({{ $detailsId }})" wire:loading.attr="disabled" wire:target="chooseExercise">{{ __('Choose') }}</flux:button>
                    @endif
                </div>
            @else
                @include('fitness.program-exercise-picker')
            @endif
        </div>
    @endif
</flux:modal>

<flux:modal name="workout-exercise-details" wire:close="closeExerciseDetails" class="w-full max-w-2xl">
    @if (! $pickerOpen && $this->detailExercise)
        <x-exercise-details :exercise="$this->detailExercise" />
        <div class="mt-4 flex justify-end">
            <flux:button :href="route('fitness.workouts.progression', ['exercise' => $this->detailExercise->id])" icon="chart-bar" wire:navigate>{{ __('Workout progression') }}</flux:button>
        </div>
    @endif
</flux:modal>

<flux:modal name="workout-details" :dismissible="false" :escapable="false" :closable="false" data-program-form
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'workout-details-heading')"
    x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
    class="w-[calc(100%-2rem)] min-w-0 max-w-lg">
    @if ($detailsTarget !== null)
        <form wire:submit="saveWorkoutDetails" wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-4">
            <div class="flex items-start justify-between gap-2">
                <flux:heading level="2" size="lg" id="workout-details-heading" tabindex="-1" autofocus>
                    {{ match ($detailsTarget) {
                        'session' => $correcting ? __('Correct workout') : __('Edit workout details'),
                        'exercise' => __('Edit exercise notes'),
                        default => $correcting ? __('Correct set') : __('Edit set notes'),
                    } }}
                </flux:heading>
                <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
            </div>
            <flux:error name="workout" />
            <flux:error name="details" />
            @if ($correctionLabel !== null)
                <flux:text class="wrap-anywhere">{{ $correctionLabel }}</flux:text>
            @endif
            @if ($detailsTarget === 'session')
                <flux:input wire:model="details.name" :label="__('Workout name')" maxlength="120" required />
                @if ($correcting)
                    <flux:input wire:model="details.workout_date" type="date" :label="__('Workout date')" required />
                    <flux:text size="sm">{{ __('The workout date is the calendar day you trained. Changing it keeps the original elapsed time.') }}</flux:text>
                @endif
            @endif
            @if ($correcting && $detailsTarget === 'set')
                @if ($correctionMode !== null)
                    <div class="grid grid-cols-1 items-start gap-3 sm:grid-cols-2">
                        @if ($correctionMode === 'weight_reps')
                            <flux:input wire:model="details.load" inputmode="decimal" maxlength="12"
                                :label="__('Weight (:unit)', ['unit' => __(FitnessMeasurementUnits::unit('weight', $unitSystem))])" required />
                        @endif
                        @if ($correctionMode === 'duration')
                            <flux:input wire:model="details.duration" inputmode="numeric" maxlength="4" :label="__('Duration (seconds)')" required />
                        @else
                            <flux:input wire:model="details.reps" inputmode="numeric" maxlength="4" :label="__('Reps')" required />
                        @endif
                    </div>
                @endif
                <flux:select wire:model="details.set_type" :label="__('Set type')">
                    <flux:select.option value="working">{{ __('Working set') }}</flux:select.option>
                    <flux:select.option value="warmup">{{ __('Warm-up') }}</flux:select.option>
                </flux:select>
            @endif
            <flux:textarea wire:model="details.notes" :label="__('Notes')" rows="3" maxlength="2000" />
            @if ($editRest)
                <flux:input wire:model="details.rest_seconds" type="number" inputmode="numeric" min="0" max="3600" :label="__('Rest (seconds)')" />
            @endif
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" x-on:click="requestDiscard()">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveWorkoutDetails">{{ $correcting ? __('Save correction') : __('Save') }}</flux:button>
            </div>
        </form>
        @include('fitness.workout-draft-confirmation', ['confirmationId' => 'workout-details-discard'])
    @endif
</flux:modal>

<flux:modal name="workout-review" wire:close="closeReview" class="w-full max-w-lg">
    @if ($review !== null)
        <div class="space-y-4">
            <flux:heading level="2" size="lg">
                {{ match ($review) {
                    'finish' => __('Finish workout'),
                    'cancel' => __('Cancel workout'),
                    'remove-exercise' => __('Remove exercise'),
                    default => __('Remove set'),
                } }}
            </flux:heading>
            <flux:error name="workout" />
            @if ($review === 'finish')
                <flux:text class="wrap-anywhere">{{ $workout->name }}</flux:text>
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <dt class="text-zinc-600 dark:text-zinc-400">{{ __('Elapsed time') }}</dt>
                        <dd class="font-semibold tabular-nums" @if ($active) x-text="elapsed()" @endif>{{ $workout->elapsedLabel() }}</dd>
                    </div>
                    @foreach ([
                        __('Completed exercises') => $completedExercises,
                        __('Completed sets') => $completed,
                        __('Pending sets') => $pending,
                        __('Skipped sets') => $skipped,
                    ] as $label => $value)
                        <div>
                            <dt class="text-zinc-600 dark:text-zinc-400">{{ $label }}</dt>
                            <dd class="font-semibold">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
                <flux:textarea wire:model="finishNotes" :label="__('Notes')" rows="2" maxlength="2000" />
                @if ($completed === 0)
                    <flux:text>{{ __('Complete at least one set before finishing.') }}</flux:text>
                @elseif ($pending > 0)
                    <flux:text>{{ __('Finishing will mark unfinished sets as skipped.') }}</flux:text>
                @endif
            @elseif ($review === 'cancel')
                <flux:text>{{ __('Cancel this workout? The session will become read-only.') }}</flux:text>
            @elseif ($review === 'remove-exercise')
                @php($removedExercise = $workout->exercises->find($removeExerciseId))
                @if ($removedExercise !== null)
                    <flux:text class="wrap-anywhere">{{ __('Remove :exercise and all its sets from this workout?', ['exercise' => $removedExercise->displayName(app()->getLocale())]) }}</flux:text>
                    @if ($removedExercise->sets->contains('status', 'completed'))
                        <flux:text>{{ __('Recorded results for this exercise will be permanently deleted.') }}</flux:text>
                    @endif
                    @if ($removeExerciseHasDrafts)
                        <flux:text>{{ __('Unsaved set inputs for this exercise will be discarded.') }}</flux:text>
                    @endif
                @endif
            @else
                <flux:text>{{ __('Remove this set and its saved values?') }}</flux:text>
            @endif
            @if (in_array($review, ['finish', 'cancel'], true))
                <flux:text x-show="hasSetDrafts()" x-cloak>{{ __('Unconfirmed set inputs will be discarded.') }}</flux:text>
            @endif
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Back to workout') }}</flux:button></flux:modal.close>
                @if ($review === 'remove')
                    <flux:button variant="danger" wire:click="removeConfirmedSet" wire:loading.attr="disabled" wire:target="removeConfirmedSet">{{ __('Remove set') }}</flux:button>
                @elseif ($review === 'remove-exercise')
                    <flux:button variant="danger" wire:click="removeConfirmedExercise" wire:loading.attr="disabled" wire:target="removeConfirmedExercise" :disabled="$removedExercise === null">{{ __('Remove exercise') }}</flux:button>
                @else
                    <flux:button :variant="$review === 'cancel' ? 'danger' : 'primary'" wire:click="confirmEnd"
                        wire:loading.attr="disabled" wire:target="confirmEnd" :disabled="$review === 'finish' && $completed === 0">
                        {{ $review === 'cancel' ? __('Cancel workout') : ($pending > 0 ? __('Finish and skip unfinished sets') : __('Finish workout')) }}
                    </flux:button>
                @endif
            </div>
        </div>
    @endif
</flux:modal>

<flux:modal name="workout-discard" class="w-full max-w-sm">
    <div class="space-y-4">
        <flux:heading level="2" size="lg">{{ __('Discard unsaved changes?') }}</flux:heading>
        <flux:text>{{ __('Unconfirmed set inputs will be discarded.') }}</flux:text>
        <div class="flex flex-wrap justify-end gap-2">
            <flux:modal.close><flux:button variant="ghost">{{ __('Continue editing') }}</flux:button></flux:modal.close>
            <flux:button variant="danger" x-on:click="acceptDraftAction()">{{ __('Discard changes') }}</flux:button>
        </div>
    </div>
</flux:modal>
