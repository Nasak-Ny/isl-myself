@use('App\Support\SupplementAnalytics')

<dl class="grid min-w-0 gap-x-4 gap-y-2 sm:grid-cols-3">
    <div>
        <dt class="text-sm font-medium">{{ __('Recorded planned intakes') }}</dt>
        <dd class="tabular-nums">{{ $counts['recorded'] }}</dd>
    </div>
    <div>
        <dt class="text-sm font-medium">{{ __('Unplanned intakes') }}</dt>
        <dd class="tabular-nums">{{ $counts['unplanned'] }}</dd>
    </div>
    <div>
        <dt class="text-sm font-medium">{{ __('Recording consistency') }}</dt>
        @if ($counts['eligible'] > 0)
            <dd class="tabular-nums">{{ __(':value%', ['value' => SupplementAnalytics::percentage($counts)]) }}</dd>
            <dd class="text-sm text-zinc-600 dark:text-zinc-400">{{ __(':done of :total eligible slots recorded', ['done' => $counts['closedRecorded'], 'total' => $counts['eligible']]) }}</dd>
        @else
            <dd class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('No eligible slots on closed dates.') }}</dd>
        @endif
    </div>
</dl>
