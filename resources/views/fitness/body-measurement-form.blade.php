@use('App\Models\BodyMeasurement')

<form wire:submit="saveMeasurement" class="flex min-w-0 flex-col gap-5">
    <div class="flex min-w-0 flex-col gap-2">
        <flux:heading level="2" size="lg">{{ $editingMeasurementId === null ? __('Log measurements') : __('Edit measurements') }}</flux:heading>
        <flux:text>{{ __('Enter at least one measurement. Leave any other fields blank.') }}</flux:text>
    </div>

    <flux:input wire:model.live="measurementDate" type="date" :label="__('Measurement date')" :disabled="! $choosingDate" />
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
                <flux:button type="button" wire:click="reloadMeasurement" variant="ghost" size="sm">{{ __('Reload saved entry') }}</flux:button>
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
        <flux:modal.close>
            <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
        </flux:modal.close>
        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="measurementDate,reloadMeasurement">
            {{ __('Save') }}
        </flux:button>
    </div>
</form>
