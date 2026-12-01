@php
    $profileUser = auth()->user();
    $savedBirthDate = $profileUser->profile?->date_of_birth;
@endphp

<flux:input
    wire:model="display_name"
    :label="__('Display name')"
    :placeholder="$profileUser->name"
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
    :max="\App\Support\PersonalSettings::latestBirthDate($profileUser)"
    autocomplete="bday"
    class="dark:[color-scheme:dark]"
/>

@if ($savedBirthDate)
    <flux:text class="-mt-4">
        {{ __('Saved date of birth: :date', ['date' => \App\Support\DateDisplay::dateOfBirth($savedBirthDate, app()->getLocale())]) }}
    </flux:text>
@endif

<flux:select wire:model="gender" :label="__('Gender')">
    <flux:select.option value="">{{ __('Leave unset') }}</flux:select.option>
    <flux:select.option value="male">{{ __('Male') }}</flux:select.option>
    <flux:select.option value="female">{{ __('Female') }}</flux:select.option>
</flux:select>
