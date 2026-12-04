@use('App\Models\WorkoutSession')
@use('App\Support\DateDisplay')
@use('App\Support\FitnessMeasurementUnits')
@use('App\Support\MeasurementAnalytics')
@use('App\Support\WorkoutAnalytics', 'Analytics')

<flux:card class="space-y-3">
    <flux:heading level="2" size="lg">{{ $heading }}</flux:heading>
    <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-zinc-600 dark:text-zinc-400">
        <span>{{ __('Selected period') }} · {{ DateDisplay::general($period['start']) }} – {{ DateDisplay::general($period['end']) }}</span>
        <span>{{ __('Preceding period') }} · {{ DateDisplay::general($previousPeriod['start']) }} – {{ DateDisplay::general($previousPeriod['end']) }}</span>
    </div>
    <dl class="divide-y divide-zinc-200 dark:divide-white/10">
        @foreach ($metrics as [$label, $current, $previous, $type])
            @php
                $format = fn ($value) => match ($type) {
                    'duration' => WorkoutSession::durationLabel((int) $value),
                    'volume' => FitnessMeasurementUnits::displayCalculated(Analytics::volume((int) $value), 'weight', $units).' '.$volumeUnit,
                    default => (string) $value,
                };
                $change = Analytics::change($current, $previous);
                $rawDifference = $change['difference']->toInt();
                $sign = $rawDifference < 0 ? '−' : ($rawDifference > 0 ? '+' : '');
            @endphp
            <div class="grid gap-1 py-2 sm:grid-cols-2 sm:items-baseline">
                <dt class="font-medium">{{ $label }}</dt>
                <dd class="flex flex-wrap gap-x-3 gap-y-1 text-sm tabular-nums">
                    <span><span class="sr-only">{{ __('Selected period') }}</span>{{ $format($current) }}</span>
                    <span><span class="sr-only">{{ __('Preceding period') }}</span><span aria-hidden="true">/ </span>{{ $format($previous) }}</span>
                    <span><span class="sr-only">{{ __('Change') }}</span>{{ $sign }}{{ $format(abs($rawDifference)) }}
                        @if ($change['percent'] !== null)
                            ({{ MeasurementAnalytics::signed((string) $change['percent']->strippedOfTrailingZeros()) }}%)
                        @endif
                    </span>
                </dd>
            </div>
        @endforeach
    </dl>
</flux:card>
