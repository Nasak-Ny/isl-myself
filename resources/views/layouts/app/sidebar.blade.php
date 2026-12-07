@props(['title' => null, 'domains' => null])
@use('App\Support\FeatureRegistry')
@use('Illuminate\Support\Arr')

@php
    $domains ??= app(\App\Support\WorkspaceNavigation::class)->domainsFor(auth()->user());
    $journal = $domains[FeatureRegistry::DAILY_JOURNAL]['link'] ?? null;
    $lifeDomains = Arr::except($domains, [FeatureRegistry::DAILY_JOURNAL]);
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <a href="#workspace-content" class="sr-only rounded-lg bg-white px-4 py-2 text-zinc-900 focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 dark:bg-zinc-800 dark:text-zinc-100">
            {{ __('Skip to content') }}
        </a>

        <flux:sidebar sticky collapsible="mobile" class="max-w-[calc(100vw-3rem)] border-e border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" :href="route('dashboard')" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav :aria-label="__('Workspace navigation')" class="gap-6 pt-3 [&_[data-flux-sidebar-item]]:h-auto! [&_[data-flux-sidebar-item]]:min-h-10 [&_[data-flux-sidebar-item]]:py-2! [&_[data-content]]:whitespace-normal [&_[data-content]]:wrap-anywhere">
                <flux:sidebar.group :heading="__('Workspace')">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" :aria-current="request()->routeIs('dashboard') ? 'page' : null" wire:navigate>
                        {{ __('Overview') }}
                    </flux:sidebar.item>
                    @if ($journal !== null)
                        <flux:sidebar.item :icon="$journal['icon']" :href="$journal['url']" :current="request()->routeIs('journal.*')"
                            :aria-current="request()->routeIs($journal['route']) ? 'page' : null" wire:navigate>
                            {{ __($journal['name']) }}
                        </flux:sidebar.item>
                    @endif
                </flux:sidebar.group>

                @if ($lifeDomains !== [])
                    <flux:sidebar.group :heading="__('Life domains')">
                        @foreach ($lifeDomains as $domain)
                            @if ($link = $domain['link'])
                                <flux:sidebar.item :icon="$link['icon']" :href="$link['url']" :current="request()->routeIs($link['route'])" :aria-current="request()->routeIs($link['route']) ? 'page' : null" wire:navigate>
                                    {{ __($link['name']) }}
                                </flux:sidebar.item>
                            @else
                                <div class="flex items-start gap-3 px-3 py-2 text-sm font-medium text-zinc-600 dark:text-zinc-300">
                                    <flux:icon :name="$domain['icon']" class="mt-0.5 size-4 shrink-0 text-emerald-700 dark:text-emerald-400" aria-hidden="true" />
                                    <span class="min-w-0 wrap-anywhere">{{ __($domain['name']) }}</span>
                                </div>
                            @endif

                            @foreach ($domain['modules'] as $module)
                                <flux:sidebar.item :icon="$module['icon']" :href="$module['url']" :current="request()->routeIs($module['route'])" :aria-current="request()->routeIs($module['route']) ? 'page' : null" class="ps-7!" wire:navigate>
                                    {{ __($module['name']) }}
                                </flux:sidebar.item>
                            @endforeach
                        @endforeach
                    </flux:sidebar.group>
                @endif

                <flux:sidebar.group :heading="__('Personal')">
                    <flux:sidebar.item icon="cog-6-tooth" :href="route('profile.edit')" :current="request()->is('settings/*') && ! request()->routeIs('modules.edit')" :aria-current="request()->routeIs('profile.edit') ? 'page' : null" wire:navigate>
                        {{ __('Settings') }}
                    </flux:sidebar.item>

                    @can('manage-personal-settings')
                        <flux:sidebar.item icon="squares-2x2" :href="route('modules.edit')" :current="request()->routeIs('modules.edit')" :aria-current="request()->routeIs('modules.edit') ? 'page' : null" wire:navigate>
                            {{ __('My Modules') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <div class="mt-auto hidden min-w-0 flex-col gap-3 border-t border-zinc-200 pt-4 lg:flex dark:border-white/10">
                <x-language-switcher class="px-1" />
                <x-desktop-user-menu />
            </div>
        </flux:sidebar>

        <flux:header class="min-w-0 flex-wrap gap-2 border-b border-zinc-200 bg-white px-3! lg:hidden! dark:border-white/10 dark:bg-zinc-900">
            <flux:sidebar.toggle icon="bars-2" />
            <x-app-logo :href="route('dashboard')" wire:navigate class="min-w-0 wrap-anywhere text-base!" />
            <x-language-switcher class="ms-auto" />
            <x-desktop-user-menu compact class="shrink-0" />
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
