<flux:card data-daily-activity="workouts" class="flex min-w-0 flex-col gap-3 p-4!">
    <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
        <flux:heading level="3">{{ __($summary['link']['name']) }}</flux:heading>
        <flux:badge size="sm">{{ trans_choice(':count completed workout|:count completed workouts', $summary['count']) }}</flux:badge>
    </div>
    @if ($summary['count'] === 0)
        <flux:text>{{ __('No completed workouts for this date.') }}</flux:text>
    @else
        <ul class="divide-y divide-zinc-200 dark:divide-white/10">
            @foreach ($summary['items'] as $workout)
                <li class="min-w-0 space-y-1 py-2 first:pt-0 last:pb-0">
                    <flux:link :href="route('fitness.workouts.show', $workout)" class="text-sm font-medium wrap-anywhere" wire:navigate>{{ $workout->name }}</flux:link>
                    <ul class="flex min-w-0 flex-wrap gap-x-3 gap-y-1 text-xs text-zinc-600 tabular-nums dark:text-zinc-400">
                        @if ($workout->completed_at !== null)
                            <li>{{ __('Elapsed time') }} {{ $workout->elapsedLabel() }}</li>
                        @endif
                        <li>{{ trans_choice(':count exercise|:count exercises', $workout->exercises_count) }}</li>
                        <li>{{ trans_choice(':count working set|:count working sets', $workout->working_sets) }}</li>
                    </ul>
                </li>
            @endforeach
        </ul>
        @if (count($summary['items']) < $summary['count'])
            <flux:text size="sm">{{ __('Showing :shown of :count completed workouts.', ['shown' => count($summary['items']), 'count' => $summary['count']]) }}</flux:text>
        @endif
    @endif
    <flux:button :href="route('fitness.workouts.history')" size="sm" variant="ghost" icon-trailing="chevron-right"
        class="mt-auto min-h-10 self-start" wire:navigate>{{ __('Workout history') }}</flux:button>
</flux:card>
