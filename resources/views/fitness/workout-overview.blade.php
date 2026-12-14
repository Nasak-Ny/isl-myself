<x-layouts::app :title="__('Workouts')" :$domains>
    <div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-5">
        <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
            <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item aria-current="page">{{ __('Workouts') }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        <flux:heading level="1" size="xl">{{ __('Workouts') }}</flux:heading>

        @if ($training['workouts'] !== null || $training['cardio'] !== null)
            @include('fitness.overview-training', ['workspace' => true, 'showOverviewLink' => false])
        @else
            <flux:card class="flex min-w-0 flex-col items-start gap-3">
                <flux:heading level="2">{{ __('No workout modules are visible') }}</flux:heading>
                <flux:button :href="route('modules.edit')" size="sm" icon-trailing="chevron-right" wire:navigate>{{ __('My Modules') }}</flux:button>
            </flux:card>
        @endif
    </div>
</x-layouts::app>
