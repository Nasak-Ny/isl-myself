<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5"
    @if ($openShortcut) wire:init="newActivity" @endif
    x-data="workoutDraftGuard('closeEditor', ['minutes', 'seconds', 'distance', 'activity_count', 'intensity'])"
    x-on:close.capture="handleEditorClose($event)" x-on:livewire:navigate.window="guardNavigation($event)"
    x-on:beforeunload.window="guardUnload($event)">
    @include('fitness.cardio-breadcrumbs')

    <header class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ __('Cardio') }}</flux:heading>
        <div class="flex flex-wrap items-center gap-2">
            <flux:button :href="route('fitness.workouts.cardio.history')" icon="clock" class="min-h-10" wire:navigate>
                {{ __('Cardio history') }}
            </flux:button>
            <flux:button :href="route('fitness.workouts.cardio.analytics')" icon="chart-bar" class="min-h-10" wire:navigate>
                {{ __('Cardio analytics') }}
            </flux:button>
            <flux:button type="button" variant="primary" icon="plus" class="min-h-10" wire:click="newActivity"
                wire:loading.attr="disabled" wire:target="newActivity">{{ __('Log activity') }}</flux:button>
        </div>
    </header>

    @include('fitness.cardio-activity-list')
    @include('fitness.cardio-activity-dialogs')
</section>
