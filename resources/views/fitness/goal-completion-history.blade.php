@use('App\Support\RecurringGoalCalendar')

<flux:text size="sm" class="mt-1 wrap-anywhere">{{ __('Schedule timezone: :timezone', ['timezone' => $goal->recurrence_timezone]) }}</flux:text>
<ul class="mt-4 divide-y divide-zinc-200 dark:divide-white/10">
    @forelse ($history as $period)
        <li wire:key="goal-period-{{ $period['start']->toDateString() }}" class="flex flex-wrap items-baseline justify-between gap-2 py-3">
            <span class="text-sm font-medium tabular-nums">{{ RecurringGoalCalendar::label($goal->start_date, $period) }}</span>
            <flux:badge size="sm" :color="$period['state'] === 'Completed' ? 'emerald' : 'zinc'">{{ __($period['state']) }}</flux:badge>
        </li>
    @empty
        <li class="py-3"><flux:text>{{ __('No completion history yet.') }}</flux:text></li>
    @endforelse
</ul>
{{ $history->links(data: ['scrollTo' => false]) }}
