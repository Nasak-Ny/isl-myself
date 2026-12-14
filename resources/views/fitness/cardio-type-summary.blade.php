@use('App\Models\CardioActivity')
@use('App\Models\WorkoutSession')
@use('App\Support\CardioMetrics')

@php
    $activities = $totals['activities'] ?? 0;
    $metrics = [
        __('Activity count') => [$activities, null],
        __('Total duration') => [WorkoutSession::durationLabel($totals['duration'] ?? 0), null],
    ];
    $distanceUnit = __(CardioMetrics::distanceUnit($system));
    $coverage = fn ($count) => __('Recorded on :recorded of :total activities', ['recorded' => $count, 'total' => $activities]);
    if (CardioActivity::allowsDistance($type)) {
        $distanceEntries = $totals['distanceEntries'] ?? 0;
        $metrics[__('Distance')] = [
            $distanceEntries === 0 ? null : CardioMetrics::displayDistance($totals['distance'], $system).' '.$distanceUnit,
            $coverage($distanceEntries),
        ];
    }
    if (in_array($type, ['running', 'walking', 'cycling'], true)) {
        $rateEntries = $totals['rateEntries'] ?? 0;
        $rate = null;
        if ($rateEntries > 0) {
            if ($type === 'cycling') {
                $rate = CardioMetrics::speed($totals['rateDuration'], $totals['rateDistance'], $system).' '.__($system === 'imperial' ? 'mph' : 'km/h');
            } else {
                $seconds = CardioMetrics::paceSeconds($totals['rateDuration'], $totals['rateDistance'], $system);
                $rate = sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60).' / '.$distanceUnit;
            }
        }
        $metrics[__($type === 'cycling' ? 'Speed' : 'Pace')] = [$rate, $coverage($rateEntries)];
    }
    if (CardioActivity::countLabel($type) !== null) {
        $countEntries = $totals['countEntries'] ?? 0;
        $metrics[__(CardioActivity::countLabel($type))] = [$countEntries === 0 ? null : $totals['count'], $coverage($countEntries)];
    }
@endphp

<div class="min-w-0 space-y-2">
    @if ($label !== null)
        <flux:heading level="4" size="sm">{{ $label }}</flux:heading>
    @endif
    <dl class="grid min-w-0 gap-x-4 gap-y-2 {{ $label === null ? 'grid-cols-2' : '' }}">
        @foreach ($metrics as $metric => [$value, $detail])
            <div>
                <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ $metric }}</dt>
                <dd class="font-medium tabular-nums">{{ $value ?? __('Not recorded') }}</dd>
                @if ($detail !== null)
                    <dd class="text-xs text-zinc-600 dark:text-zinc-300">{{ $detail }}</dd>
                @endif
            </div>
        @endforeach
    </dl>
</div>
