<flux:breadcrumbs class="flex-wrap">
    <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
    <flux:breadcrumbs.item :href="route('fitness.workouts.overview')" wire:navigate>{{ __('Workouts') }}</flux:breadcrumbs.item>
    @isset($page)
        <flux:breadcrumbs.item :href="route('fitness.workouts.cardio')" wire:navigate>{{ __('Cardio') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ $page }}</flux:breadcrumbs.item>
    @else
        <flux:breadcrumbs.item aria-current="page">{{ __('Cardio') }}</flux:breadcrumbs.item>
    @endisset
</flux:breadcrumbs>
