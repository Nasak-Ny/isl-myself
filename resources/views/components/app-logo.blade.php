@props([
    'href' => '/',
    'sidebar' => false,
])

@if ($sidebar)
    <flux:sidebar.brand :$href :name="config('app.name')" :aria-label="config('app.name')" {{ $attributes }}>
        <x-slot name="logo" class="in-data-flux-sidebar-collapsed-desktop:flex! hidden" aria-hidden="true">
            <x-app-logo-icon />
        </x-slot>
    </flux:sidebar.brand>
@else
    <a href="{{ $href }}" {{ $attributes->class('inline-flex items-center text-lg font-semibold text-zinc-900 dark:text-zinc-100') }}>
        {{ config('app.name') }}
    </a>
@endif
