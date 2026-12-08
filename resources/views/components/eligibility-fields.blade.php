@php($policyVersion = \App\Support\AccountEligibility::POLICY_VERSION)
@php($samePolicy = old('policy_version', $policyVersion) === $policyVersion)

<fieldset class="min-w-0 space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
    <legend class="px-1 text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ __('policies.confirmation_title') }}</legend>

    <input type="hidden" name="policy_version" value="{{ $policyVersion }}">
    <x-policy-links :new-tab="true" />

    <flux:field>
        <flux:checkbox name="adult_confirmed" value="1" :checked="$samePolicy && old('adult_confirmed') === '1'"
            :label="__('policies.adult_label')" />
        <flux:error name="adult_confirmed" />
    </flux:field>

    <flux:field>
        <flux:checkbox name="terms_accepted" value="1" :checked="$samePolicy && old('terms_accepted') === '1'"
            :label="__('policies.terms_label')" />
        <flux:error name="terms_accepted" />
    </flux:field>

    <flux:error name="policy_version" />
</fieldset>
