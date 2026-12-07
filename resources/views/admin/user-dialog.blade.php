@use('App\Support\AdminCapability')
@use('App\Support\DateDisplay')

<flux:modal name="admin-user-details" wire:close="closeDialog" class="w-[calc(100%-2rem)] min-w-0 max-w-lg p-4 sm:p-6"
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'admin-user-dialog-heading')"
    x-on:account-status-review.window="$nextTick(() => $el.querySelector('#admin-user-dialog-heading')?.focus())">
    @if ($user !== null)
        <div class="min-w-0 space-y-4">
            <flux:heading id="admin-user-dialog-heading" level="2" size="lg" tabindex="-1" autofocus>
                {{ __($statusReview === null ? 'Account details' : ($statusReview['suspend'] ? 'Suspend account' : 'Reactivate account')) }}
            </flux:heading>
            <flux:text class="wrap-anywhere">{{ $user->name }} · {{ __('Account ID') }} {{ $user->id }}</flux:text>
            @if ($statusReview !== null)
                <flux:text>{{ __($statusReview['suspend']
                    ? 'Suspending this account will block access and invalidate existing authentication sessions. Personal records will be preserved. You can reactivate the account later.'
                    : 'Reactivating this account allows the user to sign in again. Earlier sessions stay invalid.') }}</flux:text>
                <flux:error name="accountStatus" />
                <form class="flex flex-wrap justify-end gap-2" wire:submit="confirmStatus">
                    <flux:modal.close><flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" :variant="$statusReview['suspend'] ? 'danger' : 'primary'" wire:loading.attr="disabled">
                        {{ __($statusReview['suspend'] ? 'Suspend account' : 'Reactivate account') }}
                    </flux:button>
                </form>
            @else
                <dl class="grid min-w-0 gap-3 sm:grid-cols-2">
                    @foreach ([
                        __('Email') => $user->email,
                        __('Registration') => $user->created_at ? DateDisplay::accountTimestamp($user->created_at, $this->preferences) : __('Unknown'),
                        __('Email verification') => $user->email_verified_at ? __('Verified').' · '.DateDisplay::accountTimestamp($user->email_verified_at, $this->preferences) : __('Unverified'),
                        __('Onboarding') => __($user->hasCompletedOnboarding() ? 'Completed' : 'Incomplete'),
                        __('Account status') => $user->suspended_at ? __('Suspended').' · '.DateDisplay::accountTimestamp($user->suspended_at, $this->preferences) : __('Active'),
                    ] as $label => $value)
                        <div class="min-w-0">
                            <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ $label }}</dt>
                            <dd class="wrap-anywhere">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
                @php
                    $capabilities = $user->adminPermissions->map(fn ($permission) => AdminCapability::tryFrom($permission->capability))->filter();
                @endphp
                <div class="min-w-0 space-y-2">
                    <flux:heading level="3">{{ __('Administrative capabilities') }}</flux:heading>
                    @if ($capabilities->isEmpty())
                        <flux:text>{{ __('No administrative capabilities') }}</flux:text>
                    @else
                        <ul class="flex flex-wrap gap-1.5">
                            @foreach ($capabilities as $capability)
                                <li><flux:badge size="sm">{{ $capability->label() }}</flux:badge></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
        </div>
    @endif
</flux:modal>
