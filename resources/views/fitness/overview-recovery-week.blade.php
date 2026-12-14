@use('App\Models\RecoveryEntry')
@use('App\Support\DateDisplay')
@use('App\Support\RecoveryAnalytics')

@php
    $sleep = $week['metrics']['sleep_duration_seconds'];
    $maxSleep = max(1, ...array_column($week['sleep'], 'average'));
@endphp

<div>
    <flux:text size="sm" class="tabular-nums">
        {{ __('Last 7 days') }} · {{ DateDisplay::general($week['period']['start']) }} – {{ DateDisplay::general($week['period']['end']) }}
    </flux:text>
    <flux:text size="sm">{{ __('Logged on :logged of :days days', ['logged' => $week['loggedDays'], 'days' => 7]) }}</flux:text>
</div>

@if ($week['loggedDays'] === 0)
    <flux:text>{{ __('No recovery check-ins in the selected period.') }}</flux:text>
@else
    <section class="min-w-0 space-y-2" aria-labelledby="fitness-recovery-sleep-heading">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <flux:heading id="fitness-recovery-sleep-heading" level="3">{{ __('Sleep duration trend') }}</flux:heading>
            <flux:text size="sm">{{ __('Recorded on :count of :total days', ['count' => $sleep['days'], 'total' => 7]) }}</flux:text>
        </div>
        @if ($sleep['days'] === 0)
            <flux:text size="sm">{{ __('No sleep duration recorded in the selected period.') }}</flux:text>
        @else
            <div aria-hidden="true" class="grid min-w-0 grid-cols-7 gap-1.5 rounded-lg border border-zinc-200 bg-zinc-50 p-2.5 dark:border-white/10 dark:bg-white/5">
                @foreach ($week['sleep'] as $day)
                    <div class="min-w-0 text-center">
                        <div class="relative h-14 border-b border-zinc-300 dark:border-zinc-500">
                            @if ($day['average'] === 0.0)
                                <span class="absolute bottom-0 left-1/2 size-1.5 -translate-x-1/2 rounded-full bg-emerald-700 dark:bg-emerald-400"></span>
                            @elseif ($day['average'] !== null)
                                <span class="absolute inset-x-1/4 bottom-0 min-h-0.5 rounded-t-sm bg-emerald-700 dark:bg-emerald-400"
                                    style="height: {{ 100 * $day['average'] / $maxSleep }}%"></span>
                            @endif
                        </div>
                        <span class="text-xs text-zinc-600 tabular-nums dark:text-zinc-400">{{ $day['start']->format('d') }}</span>
                    </div>
                @endforeach
            </div>
            <details class="min-w-0 rounded-lg border border-zinc-200 dark:border-white/10">
                <summary class="min-h-10 cursor-pointer rounded-lg px-3 py-2 text-sm font-medium focus-visible:outline-2">
                    {{ __('View recorded values') }}
                </summary>
                <dl class="divide-y divide-zinc-200 px-3 pb-2 text-sm dark:divide-white/10">
                    @foreach ($week['sleep'] as $day)
                        <div class="flex flex-wrap justify-between gap-x-3 gap-y-1 py-1.5">
                            <dt><time datetime="{{ $day['start']->toDateString() }}">{{ DateDisplay::general($day['start']) }}</time></dt>
                            <dd class="font-medium tabular-nums">{{ RecoveryAnalytics::display('sleep_duration_seconds', $day['average']) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </details>
        @endif
    </section>

    <dl class="grid min-w-0 grid-cols-2 gap-3 border-t border-zinc-200 pt-3 @sm:grid-cols-3 dark:border-white/10">
        @foreach (array_keys(RecoveryEntry::RATINGS) as $field)
            @php($rating = $week['metrics'][$field])
            <div class="min-w-0 wrap-anywhere">
                <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __(RecoveryAnalytics::METRICS[$field]['average']) }}</dt>
                <dd class="font-medium tabular-nums">{{ RecoveryAnalytics::display($field, $rating['average']) }}</dd>
                <dd class="text-xs text-zinc-600 dark:text-zinc-400">
                    {{ __('Recorded on :count of :total days', ['count' => $rating['days'], 'total' => 7]) }}
                </dd>
            </div>
        @endforeach
    </dl>
@endif

<flux:button :href="route('fitness.recovery.analytics')" size="sm" variant="ghost"
    icon-trailing="chevron-right" class="min-h-10 self-start" wire:navigate>{{ __('Recovery analytics') }}</flux:button>
