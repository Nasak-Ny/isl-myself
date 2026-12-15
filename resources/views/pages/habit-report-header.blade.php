<flux:breadcrumbs class="flex-wrap" :aria-label="__('Breadcrumbs')">
    <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
    <flux:breadcrumbs.item :href="route('habits.index')" wire:navigate>{{ __('Habits') }}</flux:breadcrumbs.item>
    <flux:breadcrumbs.item aria-current="page">{{ $title }}</flux:breadcrumbs.item>
</flux:breadcrumbs>
<header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
    <flux:heading level="1" size="xl">{{ $title }}</flux:heading>
    <flux:button :href="route($otherRoute)" :icon="$otherIcon" class="min-h-10" wire:navigate>{{ $otherLabel }}</flux:button>
</header>
