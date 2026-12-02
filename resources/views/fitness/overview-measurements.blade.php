@use('App\Models\BodyMeasurement')
@use('App\Support\DateDisplay')
@use('App\Support\MeasurementAnalytics')

@php($labels = BodyMeasurement::labels())

<flux:card data-fitness-module="body-progress" class="flex min-w-0 flex-col gap-4 border-zinc-200/80! dark:border-white/10!">
    <div class="flex min-w-0 items-center gap-2">
        <flux:icon :name="$measurements['link']['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
        <flux:heading :level="$workspace ? '2' : '3'" size="lg">{{ __($measurements['link']['name']) }}</flux:heading>
    </div>

    @if ($measurements['latestDate'] === null)
        <flux:text>{{ __('You have no measurement records yet.') }}</flux:text>
    @elseif ($workspace)
        <flux:text size="sm">{{ __('Latest measurement date :date', ['date' => DateDisplay::general($measurements['latestDate'])]) }}</flux:text>
    @endif
    <dl class="grid min-w-0 grid-cols-2 gap-3 {{ $workspace ? 'sm:grid-cols-3' : '' }}">
        @foreach ($measurements['latest'] as $field => $reading)
            <div data-latest-reading="{{ $field }}" class="min-w-0 rounded-xl border border-emerald-100/80 bg-emerald-50/60 p-3 dark:border-emerald-300/15 dark:bg-emerald-400/5">
                <dt class="text-sm leading-snug wrap-anywhere text-zinc-600 dark:text-zinc-400">{{ __($labels[$field]) }}</dt>
                @if ($reading === null)
                    <dd class="mt-1 text-sm">{{ __('No reading yet') }}</dd>
                @else
                    <dd class="mt-1 text-lg font-semibold tabular-nums">{{ MeasurementAnalytics::labelValue($reading['value'], $field, $units) }}</dd>
                    <dd class="text-sm text-zinc-600 tabular-nums dark:text-zinc-400">
                        <time datetime="{{ $reading['date']->toDateString() }}">{{ DateDisplay::general($reading['date']) }}</time>
                    </dd>
                @endif
            </div>
        @endforeach
    </dl>

    @if ($workspace)
        @php($period = $measurements['period'])
        <section data-fitness-trends class="flex min-w-0 flex-col gap-2 border-t border-zinc-100 pt-3 dark:border-white/10">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <flux:heading level="3">{{ __('Last 30 days') }}</flux:heading>
                <flux:text size="sm" class="tabular-nums">{{ DateDisplay::general($period['start']) }} – {{ DateDisplay::general($period['end']) }}</flux:text>
            </div>
            @if (array_filter($measurements['trends']) === [])
                <flux:text size="sm">{{ __('No readings are available for this analysis period.') }}</flux:text>
            @else
                <dl class="divide-y divide-zinc-100 text-sm dark:divide-white/10">
                    @foreach ($measurements['trends'] as $field => $stats)
                        <div data-fitness-trend="{{ $field }}" class="flex min-w-0 flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-2 last:pb-0">
                            <dt class="text-zinc-600 dark:text-zinc-400">{{ __($labels[$field]) }}</dt>
                            @if ($stats === null)
                                <dd>{{ __('No reading yet') }}</dd>
                            @elseif ($stats['change'] === null)
                                <dd class="flex flex-wrap items-baseline gap-x-2 gap-y-1 tabular-nums">
                                    <span class="font-medium">{{ MeasurementAnalytics::labelValue($stats['latest']['value'], $field, $units) }}</span>
                                    <span class="text-xs text-zinc-600 dark:text-zinc-400">{{ __('Single reading') }} · {{ DateDisplay::general($stats['latest']['date']) }}</span>
                                </dd>
                            @else
                                <dd class="flex flex-wrap items-baseline gap-x-2 gap-y-1 tabular-nums">
                                    <span class="font-medium">{{ MeasurementAnalytics::labelCalculated($stats['change'], $field, $units, difference: true) }}</span>
                                    <span class="text-xs text-zinc-600 dark:text-zinc-400">{{ trans_choice(':count reading|:count readings', $stats['count']) }}</span>
                                </dd>
                            @endif
                        </div>
                    @endforeach
                </dl>
            @endif
        </section>
    @elseif ($measurements['recent'] !== [])
        <section class="flex min-w-0 flex-col gap-2 border-t border-zinc-100 pt-3 dark:border-white/10">
            <flux:heading level="4">{{ __('Recent measurements') }}</flux:heading>
            <ul class="divide-y divide-zinc-100 dark:divide-white/10">
                @foreach ($measurements['recent'] as $record)
                    <li data-recent-measurement="{{ $record['date']->toDateString() }}" class="flex min-w-0 flex-col gap-1 py-2 first:pt-0 last:pb-0">
                        <time datetime="{{ $record['date']->toDateString() }}" class="text-sm font-medium tabular-nums">{{ DateDisplay::general($record['date']) }}</time>
                        @if ($record['primary'] !== [])
                            <dl class="flex min-w-0 flex-wrap gap-x-4 gap-y-1 text-sm">
                                @foreach ($record['primary'] as $field => $value)
                                    <div class="flex flex-wrap gap-x-1.5">
                                        <dt class="text-zinc-600 dark:text-zinc-400">{{ __($labels[$field]) }}</dt>
                                        <dd class="font-medium tabular-nums">{{ MeasurementAnalytics::labelValue($value, $field, $units) }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif
                        @if ($record['additional'] > 0)
                            <flux:text size="sm">{{ trans_choice(':count additional measurement|:count additional measurements', $record['additional']) }}</flux:text>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="flex min-w-0 flex-wrap gap-2">
        <flux:button :href="$measurements['link']['url']" size="sm" icon-trailing="chevron-right" wire:navigate>{{ __('Open :domain', ['domain' => __($measurements['link']['name'])]) }}</flux:button>
        <flux:button :href="route('fitness.body-progress.history')" size="sm" variant="ghost" wire:navigate>{{ __('Measurement History') }}</flux:button>
        @if ($workspace)
            <flux:button :href="route('fitness.body-progress.analytics')" size="sm" variant="ghost" wire:navigate>{{ __('Analytics') }}</flux:button>
        @endif
    </div>
</flux:card>
