@use('App\Support\HabitTimeline')

<flux:card data-daily-activity="habits" class="flex min-w-0 flex-col gap-3 p-4!">
    <flux:heading level="3">{{ __($summary['link']['name']) }}</flux:heading>

    @if ($summary['daily'] === [] && $summary['weekly'] === [] && $summary['other'] === [])
        <flux:text>{{ __('No habit activity on this date.') }}</flux:text>
    @endif

    @foreach (['daily' => 'Daily & weekday habits', 'weekly' => 'Weekly targets', 'other' => 'Other completed check-ins'] as $group => $label)
        @if ($summary[$group] !== [])
            <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                    <flux:heading level="4">{{ __($label) }}</flux:heading>
                    @if ($group === 'daily')
                        <flux:text size="sm">{{ __(':done of :total completed', ['done' => $summary['dailyDone'], 'total' => count($summary['daily'])]) }}</flux:text>
                    @endif
                </div>
                <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                    @foreach ($summary[$group] as $row)
                        <li wire:key="journal-habit-{{ $row['id'] }}" class="flex min-w-0 flex-wrap items-center justify-between gap-x-3 gap-y-1 py-1.5">
                            <div class="min-w-0 wrap-anywhere">
                                <flux:text class="font-medium {{ $row['checked'] ? 'line-through' : '' }}">{{ $row['name'] }}</flux:text>
                                @if ($row['timezone'] !== null)
                                    <flux:text size="sm">{{ $row['timezone'] }}</flux:text>
                                @endif
                            </div>
                            <flux:badge size="sm" :color="$row['checked'] ? 'emerald' : 'zinc'">{{ __(HabitTimeline::STATES[$row['state']]) }}</flux:badge>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endforeach

    <flux:button :href="route('habits.history')" size="sm" variant="ghost" icon-trailing="chevron-right"
        class="mt-auto min-h-10 self-start" wire:navigate>{{ __('Habit history') }}</flux:button>
</flux:card>
