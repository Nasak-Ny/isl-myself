<?php

use App\Support\PersonalSettings;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Personal profile')] class extends Component {
    #[Locked]
    public int $ownerId;

    public ?string $display_name = null;
    public ?string $date_of_birth = null;
    public ?string $gender = null;
    public ?string $bio = null;

    public function mount(): void
    {
        Gate::authorize('manage-personal-settings');

        $user = Auth::user();
        $this->ownerId = $user->id;
        $profile = $user->profile;
        $this->display_name = $profile?->display_name;
        $this->date_of_birth = $profile?->date_of_birth?->toDateString();
        $this->gender = $profile?->gender;
        $this->bio = $profile?->bio;
    }

    public function save(): void
    {
        Gate::authorize('manage-personal-settings');
        abort_unless(Auth::id() === $this->ownerId, 403);

        $user = Auth::user();
        $validated = $this->validate([
            ...PersonalSettings::profileRules($user),
            'bio' => ['nullable', 'string', 'max:500'],
        ]);

        PersonalSettings::saveProfile($user, $validated);

        Flux::toast(variant: 'success', text: __('Personal profile saved.'));
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('Personal profile')" :subheading="__('These details are private. You can leave any field blank.')">
        <form wire:submit="save" class="space-y-6">
            @include('partials.personal-profile-fields')

            <flux:textarea wire:model="bio" :label="__('Biography')" rows="4" maxlength="500" />

            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
        </form>
    </x-pages::settings.layout>
</section>
