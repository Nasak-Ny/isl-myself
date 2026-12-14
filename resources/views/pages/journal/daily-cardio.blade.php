@use('App\Models\WorkoutSession')

@php($preview = $summary['preview'])

<flux:card data-daily-activity="cardio" class="flex min-w-0 flex-col gap-3 p-4!">
    <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
        <flux:heading level="3">{{ __($summary['link']['name']) }}</flux:heading>
        <flux:badge size="sm">{{ trans_choice(':count cardio activity|:count cardio activities', $preview['activities']) }}</flux:badge>
    </div>

    @if ($preview['activities'] === 0)
        <flux:text>{{ __('No cardio activities for this date.') }}</flux:text>
    @else
        <flux:text size="sm" class="tabular-nums">{{ __('Total duration') }} · {{ WorkoutSession::durationLabel($preview['duration']) }}</flux:text>
        @include('fitness.cardio-preview', ['activities' => $preview['recent'], 'system' => $summary['units'], 'showDate' => false])
        @if (count($preview['recent']) < $preview['activities'])
            <flux:text size="sm">{{ __('Showing :shown of :count cardio activities.', ['shown' => count($preview['recent']), 'count' => $preview['activities']]) }}</flux:text>
        @endif
    @endif

    <flux:button :href="route('fitness.workouts.cardio.history')" size="sm" variant="ghost" icon-trailing="chevron-right"
        class="mt-auto min-h-10 self-start" wire:navigate>{{ __('Cardio history') }}</flux:button>
</flux:card>
