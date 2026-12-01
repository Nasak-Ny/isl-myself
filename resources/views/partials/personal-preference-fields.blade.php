<div class="space-y-2" x-data="{ browserTimezone: Intl.DateTimeFormat().resolvedOptions().timeZone ?? '' }">
    <flux:input
        wire:model="timezone"
        :label="__('Timezone')"
        :description="__('Search by city or enter a timezone identifier.')"
        list="personal-settings-timezones"
        autocomplete="off"
        required
    />

    <datalist id="personal-settings-timezones" x-ref="timezones">
        @foreach (DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC) as $timezoneIdentifier)
            <option value="{{ $timezoneIdentifier }}"></option>
        @endforeach
    </datalist>

    <flux:button
        type="button"
        size="sm"
        x-cloak
        x-show="browserTimezone !== $wire.timezone && Array.from($refs.timezones.options).some(option => option.value === browserTimezone)"
        x-on:click="$wire.timezone = browserTimezone"
        class="max-w-full"
    >
        {{ __('Use browser timezone') }} <span x-text="browserTimezone"></span>
    </flux:button>
</div>

<div class="grid gap-6 sm:grid-cols-2">
    <flux:select wire:model="measurement_system" :label="__('Measurement system')">
        <flux:select.option value="metric">{{ __('Metric (kg, cm, km)') }}</flux:select.option>
        <flux:select.option value="imperial">{{ __('Imperial (lb, ft, in, mi)') }}</flux:select.option>
    </flux:select>

    <flux:select wire:model="time_format" :label="__('Time format')">
        <flux:select.option value="12h">{{ __('12-hour (6:30 PM)') }}</flux:select.option>
        <flux:select.option value="24h">{{ __('24-hour (18:30)') }}</flux:select.option>
    </flux:select>
</div>
