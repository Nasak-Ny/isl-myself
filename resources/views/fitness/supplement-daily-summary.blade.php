@use('App\Support\DateDisplay')

@php($plannedCount = count($summary['planned']))

@if ($compact && $plannedCount === 0)
    <flux:text size="sm">{{ __('No planned intakes today.') }}</flux:text>
@elseif (! $compact && $plannedCount === 0 && $summary['unplanned'] === [])
    <flux:text size="sm">{{ __('No supplement activity on this date.') }}</flux:text>
@endif

@foreach (['planned' => 'Planned intakes', 'unplanned' => 'Unplanned intakes'] as $group => $label)
    @php($intakes = $summary[$group])
    @continue($intakes === [])

    @if ($compact && $group === 'unplanned')
        <flux:text size="sm">{{ trans_choice(':count unplanned intake|:count unplanned intakes', count($intakes)) }}</flux:text>
        @continue
    @endif

    <div class="min-w-0 space-y-2">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <p class="text-sm font-medium">{{ __($label) }}</p>
            @if ($group === 'planned')
                @php($progressLabel = __(':done of :total recorded', ['done' => $summary['recorded'], 'total' => $plannedCount]))
                <flux:text size="sm" class="tabular-nums">{{ $progressLabel }}</flux:text>
            @endif
        </div>
        @if ($compact)
            <flux:progress :value="$summary['recorded']" :max="$plannedCount" color="emerald" :aria-label="__('Planned intakes')"
                :aria-valuetext="$progressLabel" class="motion-reduce:[&>div]:transition-none" />
        @endif

        <ul class="min-w-0 divide-y divide-zinc-200 dark:divide-white/10">
            @foreach ($compact ? array_slice($intakes, 0, 3) : $intakes as $intake)
                <li wire:key="daily-supplement-{{ $intake['key'] }}" class="flex min-w-0 flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-2 first:pt-0 last:pb-0">
                    <div class="min-w-0 wrap-anywhere">
                        <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                            <p class="text-sm font-medium">{{ $intake['name'] }}</p>
                            @if ($intake['archived'])
                                <flux:badge size="sm">{{ __('Archived') }}</flux:badge>
                            @endif
                        </div>
                        @if ($intake['label'] !== null || $intake['date']->toDateString() !== $summary['date'])
                            <flux:text size="sm">
                                {{ $intake['label'] }}
                                @if ($intake['date']->toDateString() !== $summary['date'])
                                    @if ($intake['label'] !== null) · @endif
                                    <time datetime="{{ $intake['date']->toDateString() }}">{{ DateDisplay::general($intake['date']) }}</time>
                                @endif
                            </flux:text>
                        @endif
                    </div>
                    <div class="min-w-0 tabular-nums">
                        @if ($intake['planned'] !== null)
                            <flux:text size="sm">{{ __('Planned :amount', ['amount' => $intake['planned']]) }}</flux:text>
                        @endif
                        <flux:text size="sm">{{ $intake['actual'] === null ? __('Not recorded') : __('Recorded :amount', ['amount' => $intake['actual']]) }}</flux:text>
                    </div>
                </li>
            @endforeach
        </ul>

        @if ($compact && $plannedCount > 3)
            <flux:text size="sm">{{ __('Showing :first–:last of :total', ['first' => 1, 'last' => 3, 'total' => $plannedCount]) }}</flux:text>
        @endif
    </div>
@endforeach
