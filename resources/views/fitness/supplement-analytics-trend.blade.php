@use('App\Support\DateDisplay')
@use('App\Support\MeasurementChart')
@use('App\Support\SupplementAnalytics')

@php
    $chartId = 'supplement-consistency';
    $chartLabel = __('Weekly recording consistency').' · '.$scopeName;
    $chartDescription = __('Weeks without eligible slots leave gaps.');
    $readings = $groups = [];
    $group = 0;
    foreach ($weeks as $week) {
        $percentage = SupplementAnalytics::percentage($week['counts']);
        if ($percentage === null) {
            $group++;
            continue;
        }

        $readings[] = ['date' => $week['start'], 'value' => (string) $percentage];
        $groups[] = $group;
    }
    $chart = MeasurementChart::series($period, $readings, [0, 100], tickStep: 25);
    $pointSequences = [];
    foreach ($chart['points'] as $index => $point) {
        $pointSequences[$groups[$index]][] = $point;
    }
@endphp

<flux:card class="min-w-0 space-y-3">
    <div class="space-y-1">
        <flux:heading level="2" size="lg">{{ __('Supplement trends') }}</flux:heading>
        <flux:text size="sm" class="wrap-anywhere">{{ $chartLabel }}</flux:text>
    </div>

    @if ($readings === [])
        <flux:text>{{ __('No eligible slots on closed dates.') }}</flux:text>
    @else
        @include('components.measurement-chart-plot', ['unit' => '%'])
        <flux:text size="sm">{{ $chartDescription }}</flux:text>
    @endif
    <flux:text size="sm">{{ __('Recording consistency covers planned slots on closed dates in each supplement’s local calendar.') }}</flux:text>

    @if ($weeks !== [])
        <details wire:ignore.self class="min-w-0 rounded-lg border border-zinc-200 dark:border-white/10">
            <summary class="cursor-pointer rounded-lg px-3 py-2.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2">
                {{ __('View weekly values') }}
            </summary>
            <div role="region" tabindex="0" aria-label="{{ $chartLabel }}" class="max-h-80 overflow-auto px-3 pb-2 focus-visible:outline-2">
                <table class="w-full table-fixed text-sm wrap-anywhere">
                    <caption class="sr-only">{{ $chartLabel }}</caption>
                    <thead>
                        <tr class="text-zinc-600 dark:text-zinc-400">
                            <th scope="col" class="w-1/3 py-2 pe-2 text-start">{{ __('Week') }}</th>
                            <th scope="col" class="w-1/3 py-2 pe-2 text-start">{{ __('Recording consistency') }}</th>
                            <th scope="col" class="py-2 text-start">{{ __('Intakes') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-white/10">
                        @foreach ($weeks as $week)
                            @php
                                $counts = $week['counts'];
                                $percentage = SupplementAnalytics::percentage($counts);
                            @endphp
                            <tr wire:key="supplement-week-{{ $week['start']->toDateString() }}">
                                <th scope="row" class="py-2 pe-2 text-start align-top font-medium tabular-nums">
                                    {{ DateDisplay::general($week['start']) }}
                                    @if ($week['end'] > $week['start'])
                                        <span class="block">{{ DateDisplay::general($week['end']) }}</span>
                                    @endif
                                </th>
                                <td class="py-2 pe-2 align-top tabular-nums">
                                    @if ($percentage !== null)
                                        {{ __(':value%', ['value' => $percentage]) }}
                                        <flux:text size="sm">{{ __(':done of :total eligible slots recorded', ['done' => $counts['closedRecorded'], 'total' => $counts['eligible']]) }}</flux:text>
                                    @else
                                        {{ __('No eligible slots on closed dates.') }}
                                    @endif
                                </td>
                                <td class="py-2 align-top">
                                    <flux:text size="sm">{{ __(':planned planned recorded · :unplanned unplanned', ['planned' => $counts['recorded'], 'unplanned' => $counts['unplanned']]) }}</flux:text>
                                    @if ($showAmounts)
                                        @include('fitness.supplement-analytics-amounts', ['amounts' => $week['amounts']])
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</flux:card>
