@use('App\Support\DateDisplay')
@use('App\Support\HabitAnalytics')

<flux:card class="min-w-0 space-y-4">
    <div class="space-y-1">
        <flux:heading level="2" size="lg">{{ $title }}</flux:heading>
        <flux:text size="sm">{{ DateDisplay::general($period['start']) }} – {{ DateDisplay::general($period['end']) }}</flux:text>
    </div>
    <dl class="grid min-w-0 gap-4 sm:grid-cols-3 md:grid-cols-1 lg:grid-cols-3">
        <div class="min-w-0 space-y-1">
            <dt class="text-sm font-medium">{{ __('Habit completions') }}</dt>
            <dd class="text-xl font-semibold tabular-nums">{{ $totals['completions'] }}</dd>
        </div>
        <div class="min-w-0 space-y-1">
            <dt class="text-sm font-medium">{{ __('Daily scheduled completion rate') }}</dt>
            @if ($totals['scheduled'] > 0)
                <dd class="text-xl font-semibold tabular-nums">{{ __(':value%', ['value' => HabitAnalytics::percentage($totals['dailyDone'], $totals['scheduled'])]) }}</dd>
                <dd class="text-sm text-zinc-600 dark:text-zinc-400">{{ __(':done of :total scheduled days', ['done' => $totals['dailyDone'], 'total' => $totals['scheduled']]) }}</dd>
            @else
                <dd class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('No closed scheduled dates.') }}</dd>
            @endif
        </div>
        <div class="min-w-0 space-y-1">
            <dt class="text-sm font-medium">{{ __('Weekly target attainment') }}</dt>
            @if ($totals['weeklyTarget'] > 0)
                <dd class="text-xl font-semibold tabular-nums">{{ __(':value%', ['value' => HabitAnalytics::percentage($totals['weeklyCredited'], $totals['weeklyTarget'])]) }}</dd>
                <dd class="text-sm text-zinc-600 dark:text-zinc-400">{{ __(':done of :total weekly targets met', ['done' => $totals['weeksMet'], 'total' => $totals['weeks']]) }}</dd>
                <dd class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Completed days in closed weeks: :count', ['count' => $totals['weeklyDays']]) }}</dd>
            @else
                <dd class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('No closed weekly targets.') }}</dd>
            @endif
        </div>
    </dl>
</flux:card>
