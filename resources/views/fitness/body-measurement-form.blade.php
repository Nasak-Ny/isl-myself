@use('App\Models\BodyMeasurement')

<form wire:submit="saveMeasurement" class="flex min-w-0 flex-col gap-5">
    <div class="flex min-w-0 items-start justify-between gap-3">
        <div class="space-y-2">
            <flux:heading id="body-measurement-heading" level="2" size="lg" tabindex="-1" autofocus>{{ $editingMeasurementId === null ? __('Log measurements') : __('Edit measurements') }}</flux:heading>
            <flux:text>{{ __('Enter at least one measurement. Leave any other fields blank.') }}</flux:text>
        </div>
        <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
    </div>

    <flux:input type="date" :label="__('Measurement date')" :disabled="! $choosingDate"
        x-bind:value="$wire.measurementDate ?? ''"
        x-on:change="
            const date = $event.target.value;
            $event.target.value = $wire.measurementDate ?? '';
            if (date !== $wire.measurementDate) requestDiscard(() => $wire.$set('measurementDate', date));
        " />
    <flux:error name="measurementDate" />
    <div wire:key="measurement-draft-{{ $draftVersion }}" class="flex min-w-0 flex-col gap-5">
        @if ($editingMeasurementId !== null)
            <flux:text size="sm" class="leading-relaxed">{{ __('A saved record was loaded for this date. You can edit its measurements.') }}</flux:text>
        @endif
        @if ($this->phaseOnDate)
            <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm">
                <flux:text>{{ __('Fitness phase for this date') }}</flux:text>
                <span class="font-medium wrap-anywhere">{{ $this->phaseOnDate->title }}</span>
            </div>
        @endif

        @if ($errors->has('record'))
            <div class="flex flex-col items-start gap-2">
                <flux:error name="record" />
                <flux:button type="button" x-on:click="requestDiscard(() => $wire.reloadMeasurement())" variant="ghost" size="sm">{{ __('Reload saved entry') }}</flux:button>
            </div>
        @endif

        <section class="flex min-w-0 flex-col gap-3">
            <flux:heading level="3">{{ __('Primary measurements') }}</flux:heading>
            <flux:error name="values" :deep="false" />
            @include('fitness.body-measurement-inputs', ['fields' => BodyMeasurement::GROUPS['primary']])
        </section>

        <div class="flex min-w-0 flex-col gap-2">
            @foreach (['composition' => 'Body composition', 'upper' => 'Upper body', 'lower' => 'Lower body'] as $group => $label)
                @php($fields = BodyMeasurement::GROUPS[$group])
                @php($expanded = array_any(array_keys($fields), fn (string $field): bool => filled($values[$field] ?? null) || $errors->has('values.'.$field)))
                <details wire:key="measurement-section-{{ $group }}" {{ $expanded ? 'open' : '' }} class="rounded-lg border border-zinc-200 bg-zinc-50/60 dark:border-white/10 dark:bg-white/5">
                    <summary class="cursor-pointer rounded-lg px-3 py-2.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2">
                        {{ __($label) }}
                    </summary>
                    <div class="flex min-w-0 flex-col gap-3 px-3 pb-3">
                        @if ($group === 'composition')
                            <flux:text size="sm" class="leading-relaxed">{{ __('Enter a body fat reading you already have.') }}</flux:text>
                        @endif
                        @include('fitness.body-measurement-inputs', ['fields' => $fields])
                    </div>
                </details>
            @endforeach
        </div>

        <flux:textarea wire:model="notes" :label="__('Notes')" :badge="__('Optional')" rows="3" maxlength="2000" />
    </div>

    <div class="flex flex-wrap justify-end gap-2">
        <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="measurementDate,reloadMeasurement">
            {{ __('Save') }}
        </flux:button>
    </div>
</form>
