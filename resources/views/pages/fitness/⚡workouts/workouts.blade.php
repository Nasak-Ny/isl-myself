<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.workouts.overview')" wire:navigate>{{ __('Workouts') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Strength training') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-start justify-between gap-3">
        <flux:heading level="1" size="xl">{{ __('Strength training') }}</flux:heading>
        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('fitness.workouts.history')" icon="clock" wire:navigate>{{ __('Workout history') }}</flux:button>
            <flux:button :href="route('fitness.workouts.progression')" icon="chart-bar" wire:navigate>{{ __('Workout progression') }}</flux:button>
            <flux:button :href="route('fitness.workouts.records')" icon="trophy" wire:navigate>{{ __('Personal records') }}</flux:button>
            <flux:button :href="route('fitness.workouts.analytics')" icon="chart-bar-square" wire:navigate>{{ __('Workout analytics') }}</flux:button>
            @unless ($this->activeWorkout)
                <flux:button variant="primary" icon="plus" wire:click="startEmpty" wire:loading.attr="disabled" wire:target="startEmpty,startProgramDay">{{ __('Start empty workout') }}</flux:button>
            @endunless
        </div>
    </header>
    <flux:error name="startWorkout" />

    @if ($this->activeWorkout)
        <flux:card class="flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0 space-y-1">
                <flux:badge color="emerald" size="sm">{{ __('In progress') }}</flux:badge>
                <flux:heading level="2" size="lg" class="wrap-anywhere">{{ $this->activeWorkout->name }}</flux:heading>
            </div>
            <flux:button :href="route('fitness.workouts.show', $this->activeWorkout)" wire:navigate variant="primary" icon="play">{{ __('Resume workout') }}</flux:button>
        </flux:card>
    @else
        <div class="space-y-3">
            <flux:heading level="2" size="lg">{{ __('Start from a program day') }}</flux:heading>

            @forelse ($this->programs as $program)
                <flux:card wire:key="start-program-{{ $program->id }}" class="space-y-3">
                    <flux:heading level="3" class="wrap-anywhere">{{ $program->name }}</flux:heading>
                    <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                        @forelse ($program->days as $day)
                            <li wire:key="start-day-{{ $day->id }}" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div class="min-w-0 space-y-1">
                                    <flux:text class="wrap-anywhere">{{ $day->name }}</flux:text>
                                    <flux:text size="sm">{{ trans_choice(':count exercise|:count exercises', $day->exercises_count) }}</flux:text>
                                </div>
                                <flux:button size="sm" icon="play" wire:click="startProgramDay({{ $program->id }}, {{ $day->id }}, {{ $program->revision }})" wire:loading.attr="disabled" wire:target="startEmpty,startProgramDay" :disabled="$day->exercises_count === 0">{{ __('Start workout') }}</flux:button>
                            </li>
                        @empty
                            <li><flux:text>{{ __('No workout days yet') }}</flux:text></li>
                        @endforelse
                    </ul>
                </flux:card>
            @empty
                <flux:card>
                    <flux:text>{{ __('Create a workout program with a training day, or start an empty workout.') }}</flux:text>
                </flux:card>
            @endforelse

            {{ $this->programs->links() }}
        </div>
    @endif
</section>
