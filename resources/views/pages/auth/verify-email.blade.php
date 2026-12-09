<x-layouts::auth :title="__('Email verification')">
    <div class="mt-4 flex flex-col gap-6">
        <x-auth-header :title="__('Email verification')" :description="__('Verify your email address to continue.')" />

        <div class="space-y-2 text-center">
            <p class="text-sm font-medium wrap-anywhere">{{ auth()->user()->getEmailForVerification() }}</p>
            <flux:link :href="route('profile.edit', ['from' => 'verification'])">{{ __('Change email address') }}</flux:link>
        </div>

        @if (session('status') === 'verification-email-updated')
            <flux:text role="status" class="text-center">
                {{ __('Email address updated. Use Resend verification email to send a link to the new address.') }}
            </flux:text>
        @elseif (session('status') === 'verification-link-sent')
            <flux:text role="status" class="text-center font-medium text-green-600 dark:text-green-400">
                {{ __('A new verification link has been sent to your email address.') }}
            </flux:text>
        @endif

        <div class="flex flex-col items-center justify-between space-y-3">
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <flux:button type="submit" variant="primary" class="w-full">
                    {{ __('Resend verification email') }}
                </flux:button>
            </form>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:button variant="ghost" type="submit" class="text-sm cursor-pointer" data-test="logout-button">
                    {{ __('Log out') }}
                </flux:button>
            </form>
        </div>
    </div>
</x-layouts::auth>
