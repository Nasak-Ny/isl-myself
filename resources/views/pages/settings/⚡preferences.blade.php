<?php

use App\Support\PersonalSettings;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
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

        $validated = $this->validate(PersonalSettings::preferenceRules());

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
            @include('partials.personal-preference-fields')

            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
        </form>
    </x-pages::settings.layout>
</section>
