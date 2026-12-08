@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body x-data x-on:pageshow.window="if ($event.persisted) window.location.reload()"
        class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <a href="#admin-content" class="sr-only rounded-lg bg-white px-4 py-2 text-zinc-900 focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 dark:bg-zinc-800 dark:text-zinc-100">
            {{ __('Skip to content') }}
        </a>

        <flux:sidebar sticky collapsible="mobile" class="max-w-[calc(100vw-3rem)] border-e border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" :href="route('admin.index')" />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav :aria-label="__('Administration navigation')"
                class="gap-5 pt-3 [&_[data-flux-sidebar-item]]:h-auto! [&_[data-flux-sidebar-item]]:min-h-10 [&_[data-flux-sidebar-item]]:py-2! [&_[data-content]]:whitespace-normal [&_[data-content]]:wrap-anywhere">
                <flux:sidebar.group :heading="__('Administration')">
                    <flux:sidebar.item icon="home" :href="route('admin.index')" :current="request()->routeIs('admin.index')"
                        :aria-current="request()->routeIs('admin.index') ? 'page' : null">{{ __('Overview') }}</flux:sidebar.item>
                    @can('manage-users')
                        <flux:sidebar.item icon="users" :href="route('admin.users.index')" :current="request()->routeIs('admin.users.*')"
                            :aria-current="request()->routeIs('admin.users.index') ? 'page' : null">{{ __('Users') }}</flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
                @can('manage-shared-catalogs')
                    <flux:sidebar.group :heading="__('Shared Catalogs')">
                        @foreach (\App\Support\SharedCatalog::cases() as $catalog)
                            <flux:sidebar.item :href="route($catalog->routeName())" :current="request()->routeIs($catalog->routeName())"
                                :aria-current="request()->routeIs($catalog->routeName()) ? 'page' : null">{{ $catalog->navigationLabel() }}</flux:sidebar.item>
                        @endforeach
                    </flux:sidebar.group>
                @endcan
                <flux:sidebar.item icon="arrow-left" :href="route('dashboard')">{{ __('Return to personal workspace') }}</flux:sidebar.item>
            </flux:sidebar.nav>

            <div class="mt-auto min-w-0 space-y-3 border-t border-zinc-200 pt-4 dark:border-white/10">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <x-language-switcher />
                    <flux:dropdown position="top" align="end">
                        <flux:button size="sm" variant="ghost" icon="swatch" :aria-label="__('Appearance')" class="min-h-10" />
                        <flux:menu>
                            <flux:menu.radio.group x-data x-model="$flux.appearance">
                                <flux:menu.radio value="light">{{ __('Light') }}</flux:menu.radio>
                                <flux:menu.radio value="dark">{{ __('Dark') }}</flux:menu.radio>
                                <flux:menu.radio value="system">{{ __('System') }}</flux:menu.radio>
                            </flux:menu.radio.group>
                        </flux:menu>
                    </flux:dropdown>
                </div>
                <x-desktop-user-menu administration class="hidden lg:block" />
            </div>
        </flux:sidebar>

        <flux:header class="min-w-0 flex-wrap gap-2 border-b border-zinc-200 bg-white px-3! lg:hidden! dark:border-white/10 dark:bg-zinc-900">
            <flux:sidebar.toggle icon="bars-2" :aria-label="__('Administration navigation')" />
            <x-app-logo :href="route('admin.index')" class="min-w-0 wrap-anywhere text-base!" />
            <span class="text-xs font-medium text-zinc-600 dark:text-zinc-300">{{ __('Administration') }}</span>
            <x-desktop-user-menu administration compact class="ms-auto shrink-0" />
        </flux:header>

        <flux:main id="admin-content" role="main" tabindex="-1" class="min-w-0 max-sm:p-4!">
            <div class="mx-auto min-w-0 max-w-6xl">{{ $slot }}</div>
        </flux:main>

        <flux:toast.group><flux:toast /></flux:toast.group>
        @fluxScripts
    </body>
</html>
