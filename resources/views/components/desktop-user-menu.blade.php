@props(['compact' => false, 'administration' => false])

@php
    $account = auth()->user();
    $accountName = $administration ? $account->name : $account->displayName();
    $initials = $account->initials($accountName);
@endphp

<flux:dropdown :position="$compact ? 'bottom' : 'top'" :align="$compact ? 'end' : 'start'" {{ $attributes }}>
    @if ($compact)
        <flux:profile :$initials :chevron="false" :aria-label="__('Account menu')" />
    @else
        <flux:sidebar.profile
            :name="$accountName"
            :$initials
            :aria-label="__('Account menu')"
            icon:trailing="chevrons-up-down"
            data-test="sidebar-menu-button"
        />
    @endif

    <flux:menu class="w-60 max-w-[calc(100vw-1.5rem)]">
        <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
            <flux:avatar :name="$accountName" :$initials />
            <div class="grid min-w-0 flex-1 text-start text-sm leading-tight">
                <flux:heading class="truncate">{{ $accountName }}</flux:heading>
                <flux:text class="truncate">{{ $account->email }}</flux:text>
            </div>
        </div>

        <flux:menu.separator />

        @if ($administration)
            <flux:menu.item :href="route('profile.edit')" icon="user-circle">
                {{ __('Account') }}
            </flux:menu.item>
        @else
            <flux:menu.item :href="route('profile.edit')" icon="user-circle" wire:navigate>
                {{ __('Account') }}
            </flux:menu.item>

            @can('manage-personal-settings')
                <flux:menu.item :href="route('appearance.edit')" icon="swatch" wire:navigate>
                    {{ __('Appearance') }}
                </flux:menu.item>
            @endcan

            @can('access-admin')
                <flux:menu.item :href="route('admin.index')" icon="shield-check" data-admin-entry>
                    {{ __('Administration') }}
                </flux:menu.item>
            @endcan
        @endif

        <flux:menu.separator />

        <form method="POST" action="{{ route('logout') }}" class="w-full">
            @csrf
            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer" data-test="logout-button">
                {{ __('Log out') }}
            </flux:menu.item>
        </form>
    </flux:menu>
</flux:dropdown>
