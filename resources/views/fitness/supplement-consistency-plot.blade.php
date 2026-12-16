@use('App\Support\MeasurementChart')
@use('App\Support\SupplementAnalytics')

@php
    $readings = $groups = [];
    $group = 0;
    foreach ($buckets as $bucket) {
        $percentage = SupplementAnalytics::percentage($bucket['counts']);
        if ($percentage === null) {
            $group++;
            continue;
        }

        $readings[] = ['date' => $bucket['start'], 'value' => (string) $percentage];
        $groups[] = $group;
    }
    $chart = MeasurementChart::series($period, $readings, [0, 100], tickStep: 25);
    $pointSequences = [];
    foreach ($chart['points'] as $index => $point) {
        $pointSequences[$groups[$index]][] = $point;
    }
@endphp

@if ($readings === [])
    <flux:text size="sm">{{ __('No eligible slots on closed dates.') }}</flux:text>
@else
    @include('components.measurement-chart-plot', ['unit' => '%'])
    <flux:text size="sm">{{ $chartDescription }}</flux:text>
@endif
