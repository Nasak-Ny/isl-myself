<?php

namespace App\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

final class AccountEligibility
{
    public const POLICY_VERSION = '1';

    /** @return array{adult_confirmed: list<string>, terms_accepted: list<string>, policy_version: list<string|In>} */
    public static function rules(): array
    {
        return [
            'adult_confirmed' => ['accepted'],
            'terms_accepted' => ['accepted'],
            'policy_version' => ['required', 'string', Rule::in([self::POLICY_VERSION])],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'adult_confirmed.accepted' => __('policies.adult_required'),
            'terms_accepted.accepted' => __('policies.terms_required'),
            'policy_version.*' => __('policies.version_changed'),
        ];
    }
}
