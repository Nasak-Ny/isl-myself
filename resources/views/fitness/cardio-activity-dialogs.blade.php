@use('App\Models\CardioActivity')
@use('App\Support\CardioMetrics')
@use('App\Support\DateDisplay')
@use('Carbon\CarbonImmutable')

<flux:modal name="cardio-editor" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'cardio-editor-heading')"
    x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
    class="w-[calc(100%-2rem)] min-w-0 max-w-lg p-4 sm:p-6">
    @if ($editorBaseline !== null)
        @php
            $editing = $editorBaseline['id'] !== null;
            $draftType = is_string($draft['activity_type'] ?? null) ? $draft['activity_type'] : '';
            $distanceUnit = CardioMetrics::distanceUnit($editorBaseline['system']);
            $lastDate = max($this->today, $editorBaseline['values']['activity_date']);
        @endphp
        <form wire:submit="saveActivity" wire:ignore.self x-bind:hidden="confirmation !== null" class="min-w-0 space-y-4">
            <div class="flex items-start justify-between gap-3">
                <flux:heading id="cardio-editor-heading" level="2" size="lg" tabindex="-1" autofocus>
                    {{ $editing ? __('Edit activity') : __('Log activity') }}
                </flux:heading>
                <flux:button type="button" variant="ghost" icon="x-mark" size="sm" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
            </div>
            <flux:error name="activity" />
            <flux:error name="draft" />
            <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
                <flux:select wire:model.live.change="draft.activity_type" :label="__('Activity type')" :placeholder="__('Choose an activity')" required>
                    @foreach (CardioActivity::TYPES as $key => $label)
                        <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="draft.activity_date" type="date" :label="__('Activity date')"
                    :min="CardioActivity::EARLIEST_DATE" :max="$lastDate" required />
            </div>
            <fieldset class="space-y-2">
                <legend class="text-sm font-medium">{{ __('Duration') }}</legend>
                <div class="grid min-w-0 items-start grid-cols-2 gap-3">
                    <flux:input wire:model="draft.minutes" type="number" inputmode="numeric" step="1" min="0" max="1440"
                        :label="__('Minutes')" required />
                    <flux:input wire:model="draft.seconds" type="number" inputmode="numeric" step="1" min="0" max="59"
                        :label="__('Seconds')" required />
                </div>
            </fieldset>
            <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
                @if (CardioActivity::allowsDistance($draftType))
                    <flux:input wire:model="draft.distance" type="number" inputmode="decimal" step="0.001" min="0.001"
                        :label="__('Distance (:unit)', ['unit' => __($distanceUnit)])" :badge="__('Optional')" />
                @elseif (CardioActivity::countLabel($draftType) !== null)
                    <flux:input wire:model="draft.activity_count" type="number" inputmode="numeric" step="1" min="1" max="1000000"
                        :label="__(CardioActivity::countLabel($draftType))" :badge="__('Optional')" />
                @endif
                <flux:select wire:model="draft.intensity" :label="__('Perceived intensity')" :badge="__('Optional')"
                    :description:trailing="__('1 is easiest and 10 is hardest.')">
                    <flux:select.option value="">{{ __('Not recorded') }}</flux:select.option>
                    @foreach (range(1, 10) as $rating)
                        <flux:select.option :value="$rating">{{ $rating }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:textarea wire:model="draft.notes" :label="__('Notes')" :badge="__('Optional')" maxlength="2000" rows="2" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveActivity">
                    {{ $editing ? __('Save') : __('Log activity') }}
                </flux:button>
            </div>
        </form>
        @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-cardio-editor'])
    @endif
</flux:modal>

<flux:modal name="remove-cardio-activity" wire:close="cancelRemoval"
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'remove-cardio-heading')"
    class="w-[calc(100%-2rem)] min-w-0 max-w-md p-4 sm:p-6">
    @if ($pendingRemoval !== null)
        <div class="min-w-0 space-y-4">
            <flux:heading id="remove-cardio-heading" level="2" size="lg">{{ __('Remove cardio activity?') }}</flux:heading>
            <flux:text>{{ __('Remove :activity on :date?', [
                'activity' => __($pendingRemoval['name']),
                'date' => DateDisplay::general(CarbonImmutable::parse($pendingRemoval['date'])),
            ]) }}</flux:text>
            <flux:error name="activity" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close><flux:button type="button" variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="button" variant="danger" wire:click="removeActivity"
                    wire:loading.attr="disabled" wire:target="removeActivity">{{ __('Remove activity') }}</flux:button>
            </div>
        </div>
    @endif
</flux:modal>
