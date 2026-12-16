@use('App\Support\DateDisplay')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5">
    @include('fitness.supplement-report-header', ['title' => __('Supplement analytics'), 'otherRoute' => 'fitness.supplements.history', 'otherIcon' => 'clock', 'otherLabel' => __('Supplement history')])

    <flux:card class="min-w-0 space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            @include('fitness.supplement-report-filter', ['model' => 'supplementInput'])
            @include('fitness.analytics-period-fields', ['prefix' => 'rangeInput', 'draft' => $rangeInput])
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:checkbox wire:model.live="comparePeriod" :label="__('Compare preceding period')" />
            <flux:button size="sm" variant="ghost" wire:click="resetRange">{{ __('Reset date range') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['targets' => 'rangeInput,supplementInput,comparePeriod,resetRange', 'pending' => $rangePending])
    </flux:card>

    <div @class(['grid min-w-0 gap-4', 'md:grid-cols-2' => $this->precedingReport !== null])>
        @include('fitness.supplement-analytics-summary', ['title' => __('Selected period'), 'period' => $this->period, 'report' => $this->report])
        @if ($this->precedingReport !== null)
            @include('fitness.supplement-analytics-summary', ['title' => __('Preceding period'), 'period' => $this->precedingPeriod, 'report' => $this->precedingReport])
        @endif
    </div>

    <flux:card class="min-w-0 space-y-3">
        <flux:heading level="2" size="lg">{{ __('Supplement trends') }}</flux:heading>
        @if ($this->report['trend'] === [])
            <flux:text>{{ __('Select one supplement to see its trends.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                @foreach ($this->report['trend'] as $week)
                    <li wire:key="supplement-week-{{ $week['start']->toDateString() }}" class="space-y-2 py-3">
                        <flux:heading level="3">{{ DateDisplay::general($week['start']) }} – {{ DateDisplay::general($week['end']) }}</flux:heading>
                        @include('fitness.supplement-analytics-metrics', ['counts' => $week['counts']])
                        @include('fitness.supplement-analytics-amounts', ['amounts' => $week['amounts']])
                    </li>
                @endforeach
            </ul>
        @endif
    </flux:card>
    <flux:text size="sm">{{ __('Recording consistency covers planned slots on closed dates in each supplement’s local calendar.') }}</flux:text>
</section>
