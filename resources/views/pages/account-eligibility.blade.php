<x-layouts::auth :title="__('policies.confirmation_title')">
    <main class="space-y-6">
        <x-auth-header :title="__('policies.confirmation_title')" :description="__('policies.confirmation_required')" />

        <form method="POST" action="{{ route('eligibility.store') }}" class="space-y-4">
            @csrf
            <x-eligibility-fields />
            <flux:button type="submit" variant="primary" class="w-full">{{ __('policies.continue') }}</flux:button>
        </form>

        <div class="space-y-3 border-t border-zinc-200 pt-4 dark:border-zinc-700">
            <flux:text>{{ __('policies.lifecycle_access') }}</flux:text>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <flux:link :href="route('account-data.edit')">{{ __('Account Data') }}</flux:link>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <flux:button type="submit" variant="ghost" size="sm">{{ __('Log out') }}</flux:button>
                </form>
            </div>
        </div>
    </main>
</x-layouts::auth>
