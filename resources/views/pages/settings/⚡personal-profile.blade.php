<?php

use App\Models\UserProfile;
use App\Support\DateDisplay;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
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

        $validated = $this->validate([
            'display_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => [
                'nullable',
                Rule::date()->format('Y-m-d')->beforeOrEqual($this->latestBirthDate)->afterOrEqual(UserProfile::EARLIEST_BIRTH_DATE),
            ],
            'gender' => ['nullable', 'string', Rule::in(UserProfile::GENDERS)],
            'bio' => ['nullable', 'string', 'max:500'],
        ]);

        $user = Auth::user();
        $profile = $user->profile()->updateOrCreate([], array_map(
            fn (?string $value): ?string => blank($value) ? null : $value,
            $validated,
        ));

        $user->setRelation('profile', $profile);
        unset($this->savedBirthDate);

        Flux::toast(variant: 'success', text: __('Personal profile saved.'));
    }

    #[Computed]
    public function latestBirthDate(): string
    {
        return Auth::user()->preferences->localDate()->toDateString();
    }

    #[Computed]
    public function savedBirthDate(): ?string
    {
        $date = Auth::user()->profile?->date_of_birth;

        return $date === null ? null : DateDisplay::dateOfBirth($date, app()->getLocale());
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('Personal profile')" :subheading="__('These details are private. You can leave any field blank.')">
        <form wire:submit="save" class="space-y-6">
            <flux:input
                wire:model="display_name"
                :label="__('Display name')"
                :placeholder="auth()->user()->name"
                :description="__('Your account name is used when this is blank.')"
                maxlength="100"
                autocomplete="nickname"
            />

            <flux:input
                wire:model="date_of_birth"
                :label="__('Date of birth')"
                :description="__('Use the calendar or edit the month and year directly in the field.')"
                type="date"
                :min="\App\Models\UserProfile::EARLIEST_BIRTH_DATE"
                :max="$this->latestBirthDate"
                autocomplete="bday"
                class="dark:[color-scheme:dark]"
            />

            @if ($this->savedBirthDate)
                <flux:text class="-mt-4">
                    {{ __('Saved date of birth: :date', ['date' => $this->savedBirthDate]) }}
                </flux:text>
            @endif

            <flux:select wire:model="gender" :label="__('Gender')">
                <flux:select.option value="">{{ __('Leave unset') }}</flux:select.option>
                <flux:select.option value="male">{{ __('Male') }}</flux:select.option>
                <flux:select.option value="female">{{ __('Female') }}</flux:select.option>
            </flux:select>

            <flux:textarea wire:model="bio" :label="__('Biography')" rows="4" maxlength="500" />

            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
        </form>
    </x-pages::settings.layout>
</section>
