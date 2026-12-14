@use('App\Support\WorkspaceNavigation')
@use('Illuminate\Support\Arr')
@use('Illuminate\Support\Str')

@php
    $lifeDomains = Arr::except($domains, WorkspaceNavigation::WORKSPACE_FEATURES);
@endphp

<div class="flex min-w-0 flex-col gap-6" data-workspace-domain-navigation>
    <flux:sidebar.group :heading="__('Workspace')">
        <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" :aria-current="request()->routeIs('dashboard') ? 'page' : null" wire:navigate>
            {{ __('Overview') }}
        </flux:sidebar.item>
        @foreach (WorkspaceNavigation::WORKSPACE_FEATURES as $key)
            @if ($link = $domains[$key]['link'] ?? null)
                <flux:sidebar.item :icon="$link['icon']" :href="$link['url']" :current="request()->routeIs(Str::beforeLast($link['route'], '.').'.*')"
                    :aria-current="request()->routeIs($link['route']) ? 'page' : null" wire:navigate>
                    {{ __($link['name']) }}
                </flux:sidebar.item>
            @endif
        @endforeach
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

                @include('partials.workspace-sidebar-modules', ['modules' => $domain['modules']])
            @endforeach
        </flux:sidebar.group>
    @endif
</div>
