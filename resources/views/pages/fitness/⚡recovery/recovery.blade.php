@use('App\Models\RecoveryEntry')
@use('App\Support\DateDisplay')

@php
    $day = $this->day;
    $today = $this->today;
    $entry = $this->entry;
    $previous = $recoveryDate === RecoveryEntry::EARLIEST_DATE ? null : min($day->subDay()->toDateString(), $today);
    $next = $recoveryDate < $today ? $day->addDay()->toDateString() : null;
@endphp

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5"
    x-data="workoutDraftGuard('closeForm', ['hours', 'minutes'], { inline: true, preserveWhitespace: ['notes'] })"
    x-on:livewire:navigate.window="guardNavigation($event)"
    x-on:beforeunload.window="guardUnload($event)"
    x-on:submit.window.capture="guardLanguageSwitch($event)"
    x-on:recovery-focus.window="$nextTick(() => document.getElementById($event.detail.id)?.focus())">
    <flux:breadcrumbs class="flex-wrap" :aria-label="__('Breadcrumbs')">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Recovery') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <flux:heading level="1" size="xl">{{ __('Recovery') }}</flux:heading>

    <flux:card class="min-w-0 space-y-3 p-4! sm:p-6!">
        <div class="flex min-w-0 flex-wrap items-center justify-between gap-3">
            <flux:heading level="2" size="lg"><time datetime="{{ $recoveryDate }}">{{ DateDisplay::general($day) }}</time></flux:heading>
            <div class="flex w-full min-w-0 items-center gap-1.5 sm:w-auto" role="group" aria-label="{{ __('Recovery date') }}">
                @if ($previous === null)
                    <flux:button disabled :aria-label="__('Previous day')" variant="ghost" icon="chevron-left" class="min-h-10 shrink-0" />
                @else
                    <flux:button :href="route('fitness.recovery', ['date' => $previous])" :aria-label="__('Previous day')"
                        variant="ghost" icon="chevron-left" class="min-h-10 shrink-0" wire:navigate />
                @endif
                <div class="min-w-0 flex-1 sm:w-40 sm:flex-none">
                    <flux:input type="date" :aria-label="__('Recovery date')" :value="$recoveryDate"
                        :min="RecoveryEntry::EARLIEST_DATE" :max="$today"
                        x-on:change="const date = $el.validity.valid ? $el.value : ''; $el.value = @js($recoveryDate); if (date && date !== $el.value) Livewire.navigate(@js(route('fitness.recovery')) + '?date=' + encodeURIComponent(date))" />
                </div>
                @if ($next === null)
                    <flux:button disabled :aria-label="__('Next day')" variant="ghost" icon="chevron-right" class="min-h-10 shrink-0" />
                @else
                    <flux:button :href="route('fitness.recovery', ['date' => $next])" :aria-label="__('Next day')"
                        variant="ghost" icon="chevron-right" class="min-h-10 shrink-0" wire:navigate />
                @endif
                @if ($recoveryDate === $today)
                    <flux:button disabled size="sm" variant="subtle" class="min-h-10 shrink-0">{{ __('Today') }}</flux:button>
                @else
                    <flux:button :href="route('fitness.recovery')" size="sm" variant="subtle" class="min-h-10 shrink-0" wire:navigate>{{ __('Today') }}</flux:button>
                @endif
            </div>
        </div>
        <flux:error name="recoveryDate" />
        @if ($recoveryDate > $today && $entry !== null)
            <flux:text size="sm">{{ __('This saved entry is after your current local date.') }}</flux:text>
        @endif
    </flux:card>

    <flux:card class="min-w-0 space-y-4 p-4! sm:p-6!">
        @if ($editorBaseline !== null)
            <form wire:submit="saveEntry" wire:ignore.self data-draft-editor x-bind:hidden="confirmation !== null" class="min-w-0 space-y-4">
                <flux:heading level="2">{{ $editorBaseline['id'] === null ? __('New recovery check-in') : __('Edit recovery check-in') }}</flux:heading>
                <flux:error name="entry" />
                <flux:error name="draft" />
                <fieldset class="min-w-0 space-y-2" aria-describedby="recovery-sleep-help">
                    <legend class="text-sm font-medium">{{ __('Sleep duration') }}</legend>
                    <div class="grid min-w-0 items-start grid-cols-2 gap-3 sm:max-w-sm">
                        <flux:input id="recovery-hours" wire:model="draft.hours" type="number" min="0" max="24" step="1"
                            inputmode="numeric" :label="__('Hours')" />
                        <flux:input wire:model="draft.minutes" type="number" min="0" max="59" step="1"
                            inputmode="numeric" :label="__('Minutes')" />
                    </div>
                    <flux:text id="recovery-sleep-help" size="sm">
                        {{ __('Include all sleep that ended on this date, including naps. Leave both fields blank if unknown, or enter 0 to record no sleep.') }}
                    </flux:text>
                </fieldset>

                <div class="grid min-w-0 items-start gap-3 sm:grid-cols-3">
                    @foreach (RecoveryEntry::RATINGS as $field => $rating)
                        <flux:select wire:key="recovery-rating-{{ $field }}" :wire:model="'draft.'.$field" :label="__($rating['label'])">
                            <flux:select.option value="">{{ __('Not recorded') }}</flux:select.option>
                            @foreach ($rating['levels'] as $value => $label)
                                <flux:select.option :value="$value">{{ $value }} · {{ __($label) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endforeach
                </div>
                <flux:textarea wire:model="draft.notes" :label="__('Notes')" :badge="__('Optional')"
                    rows="3" :maxlength="RecoveryEntry::NOTES_LIMIT" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="closing"
                        wire:loading.attr="disabled" wire:target="saveEntry">{{ __('Cancel') }}</flux:button>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveEntry">{{ __('Save check-in') }}</flux:button>
                </div>
            </form>
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-recovery-entry'])
        @else
            <flux:heading level="2">{{ __('Recovery check-in') }}</flux:heading>
            @if ($entry === null)
                <flux:text>{{ __('No recovery check-in for this date.') }}</flux:text>
            @else
                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-4">
                    <div class="min-w-0">
                        <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Sleep duration') }}</dt>
                        @php($seconds = $entry->sleep_duration_seconds)
                        <dd class="font-medium tabular-nums">
                            {{ $seconds === null ? __('Not recorded') : __(':hours h :minutes min', [
                                'hours' => intdiv($seconds, 3600), 'minutes' => intdiv($seconds, 60) % 60,
                            ]) }}
                        </dd>
                    </div>
                    @foreach (RecoveryEntry::RATINGS as $field => $rating)
                        @php($level = $entry->{$field})
                        <div class="min-w-0">
                            <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __($rating['label']) }}</dt>
                            <dd class="font-medium tabular-nums">
                                {{ $level === null ? __('Not recorded') : $level.' · '.__($rating['levels'][$level]) }}
                            </dd>
                        </div>
                    @endforeach
                </dl>
                @if ($entry->notes !== null)
                    <div class="space-y-1">
                        <flux:heading level="3" size="sm">{{ __('Notes') }}</flux:heading>
                        <p class="whitespace-pre-wrap wrap-anywhere">{{ $entry->notes }}</p>
                    </div>
                @endif
            @endif

            <div class="flex flex-wrap gap-2">
                @if ($entry === null && $recoveryDate <= $today && Gate::allows('create', RecoveryEntry::class))
                    <flux:button id="recovery-edit" variant="primary" icon="plus" wire:click="editEntry"
                        wire:loading.attr="disabled" wire:target="editEntry">{{ __('New recovery check-in') }}</flux:button>
                @elseif ($entry !== null && Gate::allows('update', $entry))
                    <flux:button id="recovery-edit" variant="primary" icon="pencil-square" wire:click="editEntry"
                        wire:loading.attr="disabled" wire:target="editEntry,confirmRemoval">{{ __('Edit recovery check-in') }}</flux:button>
                @endif
                @if ($entry !== null && Gate::allows('delete', $entry))
                    <flux:button id="recovery-delete" variant="ghost" wire:click="confirmRemoval" wire:loading.attr="disabled"
                        wire:target="editEntry,confirmRemoval">{{ __('Delete check-in') }}</flux:button>
                @endif
            </div>
        @endif
    </flux:card>

    <flux:modal name="remove-recovery-entry" wire:close="cancelRemoval" class="w-[calc(100%-2rem)] min-w-0 max-w-md p-4 sm:p-6"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'remove-recovery-heading')">
        @if ($pendingRemoval !== null)
            <div class="space-y-4">
                <flux:heading id="remove-recovery-heading" level="2" size="lg">{{ __('Delete recovery check-in?') }}</flux:heading>
                <flux:text>{{ __('Delete the check-in for :date?', ['date' => DateDisplay::general($day)]) }}</flux:text>
                <flux:error name="removal" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button type="button" variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="button" variant="danger" wire:click="removeEntry" wire:loading.attr="disabled"
                        wire:target="removeEntry">{{ __('Delete check-in') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
