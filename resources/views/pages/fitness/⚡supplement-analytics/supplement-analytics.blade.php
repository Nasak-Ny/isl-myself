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

    @include('fitness.supplement-analytics-trend', [
        'period' => $this->period,
        'weeks' => $this->report['trend'],
        'scopeName' => $supplement === '' ? __('All supplements') : ($this->report['products'][0]['name'] ?? ''),
        'showAmounts' => count($this->report['products']) === 1,
    ])

    <div @class(['grid min-w-0 gap-4', 'md:grid-cols-2' => $this->precedingReport !== null])>
        @include('fitness.supplement-analytics-summary', ['title' => __('Selected period'), 'period' => $this->period, 'report' => $this->report])
        @if ($this->precedingReport !== null)
            @include('fitness.supplement-analytics-summary', ['title' => __('Preceding period'), 'period' => $this->precedingPeriod, 'report' => $this->precedingReport])
        @endif
    </div>
</section>
