<?php

use App\Models\UserPreference;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Preferences')] class extends Component {
    #[Locked]
    public int $ownerId;

    public string $timezone = '';
    public string $measurement_system = '';
    public string $time_format = '';

    public function mount(): void
    {
        Gate::authorize('manage-personal-settings');

        $user = Auth::user();
        $this->ownerId = $user->id;
        $preferences = $user->preferences;
        $this->timezone = $preferences->timezone;
        $this->measurement_system = $preferences->measurement_system;
        $this->time_format = $preferences->time_format;
    }

    public function save(): void
    {
        Gate::authorize('manage-personal-settings');
        abort_unless(Auth::id() === $this->ownerId, 403);

        $validated = $this->validate([
            'timezone' => ['required', 'string', 'timezone:all_with_bc'],
            'measurement_system' => ['required', 'string', Rule::in(UserPreference::MEASUREMENT_SYSTEMS)],
            'time_format' => ['required', 'string', Rule::in(UserPreference::TIME_FORMATS)],
        ]);

        $user = Auth::user();
        $preferences = $user->preferences()->updateOrCreate([], $validated);
        $user->setRelation('preferences', $preferences);

        Flux::toast(variant: 'success', text: __('Preferences saved.'));
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('Preferences')" :subheading="__('Choose your language, timezone, units, and time display.')">
        <div class="mb-6 space-y-2">
            <flux:heading>{{ __('Language') }}</flux:heading>
            <x-language-switcher />
        </div>

        <form wire:submit="save" class="space-y-6">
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

            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
        </form>
    </x-pages::settings.layout>
</section>
