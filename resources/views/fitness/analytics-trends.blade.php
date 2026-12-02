@use('App\Models\BodyMeasurement')
@use('App\Support\DateDisplay')

<flux:card class="min-w-0">
    <form wire:submit="applyTrend" class="grid min-w-0 items-end gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <flux:select wire:model="trendFilters.field" :label="__('Measurement type')">
            @include('fitness.analytics-field-options', ['context' => 'trend'])
        </flux:select>
        @include('fitness.analytics-period-fields', ['prefix' => 'trendFilters', 'draft' => $trendFilters])
        <flux:select wire:model="trendFilters.phase" :label="__('Fitness phase')">
            <flux:select.option value="">{{ __('All phases') }}</flux:select.option>
            @foreach ($this->phaseOptions as $phase)
                <flux:select.option wire:key="trend-phase-{{ $phase->id }}" :value="$phase->id">{{ $phase->title }} · {{ DateDisplay::general($phase->start_date) }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:button type="submit" variant="primary" class="justify-self-start">{{ __('Apply filters') }}</flux:button>
    </form>
</flux:card>

@php(['period' => $period, 'field' => $field, 'readings' => $readings, 'stats' => $stats] = $this->trendData)
<flux:card class="flex min-w-0 flex-col gap-5">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <flux:heading level="3" size="lg">{{ __(BodyMeasurement::labels()[$field]) }}</flux:heading>
        @if ($period !== null)
            <flux:text class="tabular-nums">{{ DateDisplay::general($period['start']) }} – {{ DateDisplay::general($period['end']) }}</flux:text>
        @endif
    </div>
    @if ($stats === null)
        <flux:text>{{ __('No readings are available for this analysis period.') }}</flux:text>
    @else
        @include('fitness.analytics-statistics', ['context' => 'trend-stats', 'units' => $this->units])
        <x-measurement-chart :$period :$readings :$field :units="$this->units" chart-id="measurement-trend" />
    @endif
</flux:card>
