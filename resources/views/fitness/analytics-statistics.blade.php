@use('App\Support\DateDisplay')
@use('App\Support\MeasurementAnalytics')

<dl class="grid min-w-0 grid-cols-2 gap-4 sm:gap-5 {{ ($compact ?? false) ? '' : 'lg:grid-cols-4' }}">
    @foreach (['first' => 'First reading', 'latest' => 'Latest reading'] as $key => $label)
        <div wire:key="{{ $context }}-{{ $key }}" class="min-w-0">
            <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __($label) }}</dt>
            <dd class="mt-1 text-lg font-semibold tabular-nums">{{ MeasurementAnalytics::labelValue($stats[$key]['value'], $field, $units) }}</dd>
            <dd class="text-sm text-zinc-600 tabular-nums dark:text-zinc-400">{{ DateDisplay::general($stats[$key]['date']) }}</dd>
        </div>
    @endforeach
    <div>
        <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Change') }}</dt>
        @if ($stats['change'] === null)
            <dd class="mt-1 text-sm">{{ __('At least two readings are needed to calculate change.') }}</dd>
        @else
            <dd class="mt-1 text-lg font-semibold tabular-nums">{{ MeasurementAnalytics::labelCalculated($stats['change'], $field, $units, difference: true) }}</dd>
            @if ($stats['relative'] !== null)
                <dd class="text-sm text-zinc-600 tabular-nums dark:text-zinc-400">{{ MeasurementAnalytics::signed((string) $stats['relative']->strippedOfTrailingZeros()) }}%</dd>
            @endif
        @endif
    </div>
    <div>
        <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Readings') }}</dt>
        <dd class="mt-1 text-lg font-semibold tabular-nums">{{ $stats['count'] }}</dd>
    </div>
    @foreach (['min' => 'Minimum', 'max' => 'Maximum', 'mean' => 'Average'] as $key => $label)
        <div wire:key="{{ $context }}-{{ $key }}">
            <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __($label) }}</dt>
            <dd class="mt-1 font-medium tabular-nums">
                {{ $key === 'mean'
                    ? MeasurementAnalytics::labelCalculated($stats[$key], $field, $units)
                    : MeasurementAnalytics::labelValue($stats[$key], $field, $units) }}
            </dd>
        </div>
    @endforeach
</dl>
