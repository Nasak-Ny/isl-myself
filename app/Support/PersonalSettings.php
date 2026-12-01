<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserPreference;
use App\Models\UserProfile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Date;
use Illuminate\Validation\Rules\In;

class PersonalSettings
{
    /** @return array<string, list<Date|In|string>> */
    public static function profileRules(User $user): array
    {
        return [
            'display_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => [
                'nullable',
                Rule::date()->format('Y-m-d')
                    ->beforeOrEqual(self::latestBirthDate($user))
                    ->afterOrEqual(UserProfile::EARLIEST_BIRTH_DATE),
            ],
            'gender' => ['nullable', 'string', Rule::in(UserProfile::GENDERS)],
        ];
    }

    /** @return array<string, list<In|string>> */
    public static function preferenceRules(): array
    {
        return [
            'timezone' => ['required', 'string', 'timezone:all_with_bc'],
            'measurement_system' => ['required', 'string', Rule::in(UserPreference::MEASUREMENT_SYSTEMS)],
            'time_format' => ['required', 'string', Rule::in(UserPreference::TIME_FORMATS)],
        ];
    }

    /** @param array<string, string|null> $validated */
    public static function saveProfile(User $user, array $validated): void
    {
        $profile = $user->profile()->updateOrCreate([], array_map(
            fn (?string $value): ?string => blank($value) ? null : $value,
            $validated,
        ));

        $user->setRelation('profile', $profile);
    }

    public static function latestBirthDate(User $user): string
    {
        return $user->preferences->localDate()->toDateString();
    }
}
