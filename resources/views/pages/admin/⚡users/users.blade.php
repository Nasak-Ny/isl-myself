
@use('App\Support\AdminCapability')
@use('App\Support\AdminUserDirectory')
@use('App\Support\DateDisplay')

<section class="min-w-0 space-y-5">
    <flux:heading size="xl" level="1">{{ __('User Management') }}</flux:heading>

    <flux:card class="min-w-0 space-y-4 p-4! sm:p-5!">
        <flux:input wire:model.live.debounce.400ms="filterInput.search" type="search" icon="magnifying-glass"
            :label="__('Search by name, email or account ID')" maxlength="255" />
        <div class="grid min-w-0 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach (['status' => 'Account status', 'verification' => 'Email verification', 'onboarding' => 'Onboarding', 'privileges' => 'Account privileges'] as $key => $label)
                <flux:select wire:key="admin-account-filter-{{ $key }}" wire:model.live="filterInput.{{ $key }}" :label="__($label)">
                    @foreach (AdminUserDirectory::OPTIONS[$key] as $value => $option)
                        <flux:select.option :value="$value">{{ __($option) }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <flux:text size="sm" aria-live="polite">{{ trans_choice(':count account found|:count accounts found', $this->users->total()) }}</flux:text>
            <flux:button wire:click="resetFilters" wire:loading.attr="disabled" size="sm" variant="ghost" class="min-h-10">{{ __('Clear filters') }}</flux:button>
        </div>
    </flux:card>

    <flux:error name="accountStatus" />
    <flux:card class="min-w-0 p-0!">
        @if ($this->users->isEmpty())
            <div class="p-5">
                <flux:heading level="2">{{ __('No accounts match your filters') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Try changing or clearing the filters.') }}</flux:text>
            </div>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-white/10" aria-label="{{ __('Registered accounts') }}">
                @foreach ($this->users as $user)
                    <li wire:key="admin-user-{{ $user->id }}" data-admin-user="{{ $user->id }}" class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-2 px-4 py-3 sm:px-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] lg:items-center">
                        <div class="min-w-0 space-y-0.5">
                            <p class="font-medium wrap-anywhere">{{ $user->name }}</p>
                            <p class="text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">{{ $user->email }}</p>
                            <p class="text-xs text-zinc-600 dark:text-zinc-400">
                                {{ __('Account ID') }} {{ $user->id }}
                                @if ($user->created_at !== null)
                                    · {{ __('Registered :date', ['date' => DateDisplay::general($user->created_at->copy()->setTimezone($this->preferences->timezone))]) }}
                                @endif
                            </p>
                        </div>
                        <div class="col-span-2 row-start-2 flex min-w-0 flex-wrap gap-1.5 lg:col-span-1 lg:row-start-1 lg:col-start-2">
                            <flux:badge size="sm" :color="$user->isSuspended() ? 'amber' : 'emerald'">{{ __($user->isSuspended() ? 'Suspended' : 'Active') }}</flux:badge>
                            <flux:badge size="sm">{{ __($user->hasVerifiedEmail() ? 'Email verified' : 'Email unverified') }}</flux:badge>
                            <flux:badge size="sm">{{ __($user->hasCompletedOnboarding() ? 'Onboarding completed' : 'Onboarding incomplete') }}</flux:badge>
                            @foreach ($user->adminPermissions as $permission)
                                @if ($capability = AdminCapability::tryFrom($permission->capability))
                                    <flux:badge wire:key="admin-user-capability-{{ $permission->id }}" size="sm">{{ $capability->label() }}</flux:badge>
                                @endif
                            @endforeach
                        </div>
                        <flux:dropdown position="bottom" align="end" class="col-start-2 row-start-1 lg:col-start-3">
                            <flux:button variant="ghost" icon="ellipsis-horizontal" class="min-h-10" :aria-label="__('Actions for :name', ['name' => $user->name])" />
                            <flux:menu>
                                <flux:menu.item icon="identification" wire:click="showDetails({{ $user->id }})">{{ __('Account details') }}</flux:menu.item>
                                @if ($user->id !== $actorId && ! $user->admin_permissions_exists)
                                    @if ($user->isSuspended())
                                        <flux:menu.item icon="arrow-path" wire:click="reviewStatus({{ $user->id }}, false)">{{ __('Reactivate account') }}</flux:menu.item>
                                    @else
                                        <flux:menu.item icon="no-symbol" variant="danger" wire:click="reviewStatus({{ $user->id }}, true)">{{ __('Suspend account') }}</flux:menu.item>
                                    @endif
                                @endif
                            </flux:menu>
                        </flux:dropdown>
                    </li>
                @endforeach
            </ul>
        @endif
    </flux:card>
    {{ $this->users->links() }}

    @include('admin.user-dialog', ['user' => $this->details])
</section>
