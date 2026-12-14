<div class="flex min-w-0 flex-col gap-3">
    @if ($showOverviewLink)
        <div class="flex justify-end">
            <flux:button :href="route('fitness.workouts.overview')" size="sm" variant="ghost"
                icon-trailing="chevron-right" class="min-h-10" wire:navigate>{{ __('Workouts overview') }}</flux:button>
        </div>
    @endif

    @if ($training['workouts'] !== null)
        @include('fitness.overview-workouts', ['workouts' => $training['workouts']])
    @endif

    @if ($training['cardio'] !== null)
        @include('fitness.overview-cardio', ['cardio' => $training['cardio']])
    @endif
</div>
