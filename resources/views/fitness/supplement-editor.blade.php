@use('App\Models\Supplement')
@use('App\Models\SupplementScheduleWindow')

<flux:modal name="edit-supplement" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'edit-supplement-heading')"
    x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
    class="w-[calc(100%-2rem)] min-w-0 max-w-xl p-4 sm:p-6">
    @if ($editorBaseline !== null)
        @php($editableSlots = is_array($draft['slots'] ?? null) ? array_filter($draft['slots'], 'is_array') : [])
        <form wire:submit="saveSupplement" wire:ignore.self x-bind:hidden="confirmation !== null" class="min-w-0 space-y-4">
            <flux:heading id="edit-supplement-heading" level="2" size="lg" tabindex="-1" autofocus>
                {{ $editorBaseline['id'] === null ? __('New supplement') : __('Edit supplement') }}
            </flux:heading>
            <flux:error name="supplement" />
            <flux:error name="draft" />
            <flux:error name="statusAction" />
            <flux:input wire:model="draft.name" :label="__('Supplement name')" :maxlength="Supplement::NAME_LIMIT" required />
            <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
                <flux:input wire:model="draft.default_amount" type="number" inputmode="decimal" min="0.001" max="9999999.999"
                    step="0.001" :label="__('Default amount')" required />
                <flux:field>
                    <flux:label>{{ __('Unit') }}</flux:label>
                    <flux:select wire:model="draft.unit" :disabled="$editorBaseline['unitLocked']" required>
                        <flux:select.option value="">{{ __('Choose a unit') }}</flux:select.option>
                        @foreach (Supplement::UNITS as $unit => $label)
                            <flux:select.option :value="$unit">{{ __($label) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @if ($editorBaseline['unitLocked'])
                        <flux:description>{{ __('The unit is fixed after it is used in a schedule or intake.') }}</flux:description>
                    @endif
                    <flux:error name="draft.unit" />
                </flux:field>
            </div>

            <flux:text size="sm" class="wrap-anywhere">{{ __('Schedule timezone: :timezone', ['timezone' => $editorBaseline['timezone']]) }}</flux:text>
            @if ($editorBaseline['id'] !== null)
                <flux:text size="sm">{{ __('Schedule edits take effect at the next local midnight.') }}</flux:text>
            @endif

            <div class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading level="3">{{ __('Intake slots') }}</flux:heading>
                    @if (count($editableSlots) < SupplementScheduleWindow::LIMIT)
                        <flux:button type="button" size="sm" icon="plus" class="min-h-10" wire:click="addSlot" wire:loading.attr="disabled"
                            wire:target="addSlot,removeSlot,saveSupplement">{{ __('Add slot') }}</flux:button>
                    @endif
                </div>
                <flux:error name="draft.slots" />
                @if ($editableSlots === [])
                    <flux:text size="sm">{{ __('Add a slot for each planned intake, or leave the schedule empty.') }}</flux:text>
                @endif
                @foreach ($editableSlots as $key => $slot)
                    <fieldset wire:key="supplement-slot-{{ $key }}" class="min-w-0 space-y-3 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
                        <legend class="px-1 text-sm font-medium wrap-anywhere">{{ __('Intake slot :number', ['number' => $loop->iteration]) }}</legend>
                        <flux:error :name="'draft.slots.'.$key" />
                        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
                            <flux:input :wire:model="'draft.slots.'.$key.'.label'" :label="__('Slot label')" :maxlength="SupplementScheduleWindow::LABEL_LIMIT" required />
                            <flux:input :wire:model="'draft.slots.'.$key.'.amount'" :label="__('Planned amount')" type="number"
                                inputmode="decimal" min="0.001" max="9999999.999" step="0.001" required />
                        </div>
                        <flux:select :wire:model.live.change="'draft.slots.'.$key.'.mode'" :label="__('Schedule')">
                            <flux:select.option value="daily">{{ __('Daily') }}</flux:select.option>
                            <flux:select.option value="weekdays">{{ __('Selected weekdays') }}</flux:select.option>
                        </flux:select>
                        @if (($slot['mode'] ?? null) === 'weekdays')
                            <fieldset class="min-w-0 space-y-2">
                                <legend class="text-sm font-medium">{{ __('Weekdays') }}</legend>
                                <div class="grid min-w-0 grid-cols-2 gap-2 sm:grid-cols-3">
                                    @foreach (SupplementScheduleWindow::WEEKDAYS as $day => $label)
                                        <flux:checkbox wire:key="supplement-slot-{{ $key }}-weekday-{{ $day }}"
                                            :wire:model="'draft.slots.'.$key.'.weekdays.'.$day" :label="__($label)" />
                                    @endforeach
                                </div>
                                <flux:error :name="'draft.slots.'.$key.'.weekdays'" />
                                <flux:error :name="'draft.slots.'.$key.'.weekdays.*'" />
                            </fieldset>
                        @endif
                        <flux:button type="button" size="sm" variant="ghost" class="min-h-10" wire:click="removeSlot(@js((string) $key))"
                            wire:loading.attr="disabled" wire:target="addSlot,removeSlot,saveSupplement">{{ __('Remove slot') }}</flux:button>
                    </fieldset>
                @endforeach
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" x-on:click="requestDiscard()">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveSupplement,addSlot,removeSlot">{{ __('Save supplement') }}</flux:button>
            </div>
        </form>
        @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-supplement'])
    @endif
</flux:modal>
