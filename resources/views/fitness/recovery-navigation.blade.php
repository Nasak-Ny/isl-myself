@php
    $pages = [
        'fitness.recovery' => ['label' => __('Recovery'), 'icon' => 'calendar-days'],
        'fitness.recovery.history' => ['label' => __('Recovery history'), 'icon' => 'clock'],
        'fitness.recovery.analytics' => ['label' => __('Recovery analytics'), 'icon' => 'chart-bar'],
    ];
@endphp

<flux:breadcrumbs class="flex-wrap" :aria-label="__('Breadcrumbs')">
    <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
    <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
    @if ($current !== 'fitness.recovery')
        <flux:breadcrumbs.item :href="route('fitness.recovery')" wire:navigate>{{ __('Recovery') }}</flux:breadcrumbs.item>
    @endif
    <flux:breadcrumbs.item aria-current="page">{{ $pages[$current]['label'] }}</flux:breadcrumbs.item>
</flux:breadcrumbs>

<header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
    <flux:heading level="1" size="xl">{{ $pages[$current]['label'] }}</flux:heading>
    <div class="flex flex-wrap gap-2">
        @foreach ($pages as $name => $page)
            @if ($name !== $current)
                <flux:button :href="route($name)" :icon="$page['icon']" size="sm" class="min-h-10" wire:navigate>
                    {{ $page['label'] }}
                </flux:button>
            @endif
        @endforeach
    </div>
</header>
