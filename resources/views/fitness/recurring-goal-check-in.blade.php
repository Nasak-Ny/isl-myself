@use('App\Support\DateDisplay')
@use('App\Support\RecurringGoalCalendar')

@php
    $window = $goal->scheduleWindows->first(fn ($schedule) => $schedule->starts_at <= $goalClock);
@endphp
@if ($window !== null)
@php
    $pending = $goal->scheduleWindows->get(1);
    $period = RecurringGoalCalendar::period($goalClock->setTimezone($goal->recurrence_timezone), $window->frequency);
    $periodStart = $period['start']->toDateString();
    $completion = $goal->periodCompletions->first(fn ($record) => $record->period_start->toDateString() === $periodStart);
    $done = $completion?->completed_at !== null;
@endphp

<div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-200/70 bg-zinc-50 px-4 py-3 dark:border-white/10 dark:bg-white/5">
    <div class="flex min-w-0 flex-col items-start gap-1">
        <flux:text size="sm">{{ __(RecurringGoalCalendar::FREQUENCIES[$window->frequency]) }} · {{ __('Current period') }}</flux:text>
        <p class="font-medium tabular-nums">{{ RecurringGoalCalendar::label($goal->start_date, $period) }}</p>
        <flux:text size="sm" class="wrap-anywhere">{{ __('Schedule timezone: :timezone', ['timezone' => $goal->recurrence_timezone]) }}</flux:text>
        @if ($pending !== null)
            <flux:text size="sm">{{ __('Changes to :frequency on :date.', ['frequency' => __(RecurringGoalCalendar::FREQUENCIES[$pending->frequency]), 'date' => DateDisplay::general($pending->starts_at->setTimezone($goal->recurrence_timezone))]) }}</flux:text>
        @endif
        @if ($done)
            <flux:badge size="sm" color="emerald">{{ __('Completed') }}</flux:badge>
        @endif
    </div>

    @if (! $window->paused)
        <flux:button
            :variant="$done ? 'ghost' : 'filled'"
            wire:loading.attr="disabled"
            wire:target="checkIn"
            wire:click="checkIn({{ $goal->id }}, {{ $window->id }}, '{{ $periodStart }}', {{ $completion?->revision ?? 0 }}, {{ $done ? 'false' : 'true' }})"
        >{{ $done ? __('Undo completion') : __('Mark done') }}</flux:button>
    @endif
</div>
@endif
