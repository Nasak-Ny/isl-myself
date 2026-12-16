@use('App\Support\DateDisplay')
@use('App\Support\SupplementAnalytics')

@php
    $counts = $week['counts'];
    $percentage = SupplementAnalytics::percentage($counts);
    $chartLabel = __('Daily recording consistency');
@endphp

<div>
    <flux:text size="sm" class="tabular-nums">
        {{ __('Last 7 days') }} · {{ DateDisplay::general($week['period']['start']) }} – {{ DateDisplay::general($week['period']['end']) }}
    </flux:text>
    <flux:heading level="3">{{ __('Recording consistency') }}</flux:heading>
    @if ($percentage !== null)
        <p class="text-xl font-semibold tabular-nums">{{ __(':value%', ['value' => $percentage]) }}</p>
        <flux:text size="sm">{{ __(':done of :total eligible slots recorded', ['done' => $counts['closedRecorded'], 'total' => $counts['eligible']]) }}</flux:text>
    @endif
</div>

@include('fitness.supplement-consistency-plot', [
    'chartId' => 'fitness-supplement-consistency',
    'chartLabel' => $chartLabel,
    'chartDescription' => __('Dates without eligible slots leave gaps.'),
    'period' => $week['period'],
    'buckets' => $week['days'],
])
<flux:text size="sm">{{ __('Recording consistency covers planned slots on closed dates in each supplement’s local calendar.') }}</flux:text>

@if ($week['days'] !== [])
    <details class="min-w-0 rounded-lg border border-zinc-200 dark:border-white/10">
        <summary class="min-h-10 cursor-pointer rounded-lg px-3 py-2 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2">
            {{ __('View daily values') }}
        </summary>
        <dl class="divide-y divide-zinc-200 px-3 pb-2 text-sm dark:divide-white/10">
            @foreach ($week['days'] as $day)
                @php($rate = SupplementAnalytics::percentage($day['counts']))
                <div class="flex min-w-0 flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-1.5">
                    <dt><time datetime="{{ $day['start']->toDateString() }}">{{ DateDisplay::general($day['start']) }}</time></dt>
                    <dd class="min-w-0 tabular-nums">
                        @if ($rate !== null)
                            <span class="font-medium">{{ __(':value%', ['value' => $rate]) }}</span>
                            <span class="block text-xs text-zinc-600 dark:text-zinc-400">{{ __(':done of :total eligible slots recorded', [
                                'done' => $day['counts']['closedRecorded'], 'total' => $day['counts']['eligible'],
                            ]) }}</span>
                        @else
                            {{ __('No eligible slots on closed dates.') }}
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </details>
@endif
