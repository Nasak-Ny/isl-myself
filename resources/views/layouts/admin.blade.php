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

        <flux:header class="block! min-w-0 border-b border-zinc-200 bg-white px-0! dark:border-white/10 dark:bg-zinc-900">
            <div class="mx-auto flex w-full max-w-5xl flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 sm:px-6">
                <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                    <x-app-logo :href="route('admin.index')" />
                    <span class="text-sm font-medium text-zinc-600 dark:text-zinc-300">{{ __('Administration') }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <x-language-switcher />
                    <flux:dropdown position="bottom" align="end">
                        <flux:button size="sm" variant="ghost" icon="swatch" :aria-label="__('Appearance')" class="min-h-10" />
                        <flux:menu>
                            <flux:menu.radio.group x-data x-model="$flux.appearance">
                                <flux:menu.radio value="light">{{ __('Light') }}</flux:menu.radio>
                                <flux:menu.radio value="dark">{{ __('Dark') }}</flux:menu.radio>
                                <flux:menu.radio value="system">{{ __('System') }}</flux:menu.radio>
                            </flux:menu.radio.group>
                        </flux:menu>
                    </flux:dropdown>
                    <x-desktop-user-menu compact administration class="shrink-0" />
                </div>
            </div>
            <nav aria-label="{{ __('Administration navigation') }}" class="mx-auto flex w-full max-w-5xl flex-wrap items-center justify-between gap-1 px-4 pb-2 sm:px-6">
                <flux:button :href="route('admin.index')" icon="home" size="sm" variant="subtle"
                    :aria-current="request()->routeIs('admin.index') ? 'page' : null" class="min-h-10">{{ __('Overview') }}</flux:button>
                <flux:button :href="route('dashboard')" icon="arrow-left" size="sm" variant="ghost"
                    class="min-h-10">{{ __('Return to personal workspace') }}</flux:button>
            </nav>
        </flux:header>

        <flux:main id="admin-content" role="main" tabindex="-1" class="mx-auto w-full max-w-5xl min-w-0 px-4! py-6! sm:px-6!">
            {{ $slot }}
        </flux:main>

        @fluxScripts
    </body>
</html>
