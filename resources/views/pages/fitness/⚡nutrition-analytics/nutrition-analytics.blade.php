@use('App\Support\DateDisplay')
@use('App\Support\FoodCatalog')
@use('App\Support\NutritionAnalytics', 'Analytics')

@php
    $period = $this->period;
    $report = $this->report;
    $coverage = $report['coverage'];
    $target = $report['targets'][$nutrient];
@endphp

<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-5">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.nutrition')" wire:navigate>{{ __('Food Diary') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Nutrition Analytics') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>
    <flux:heading level="1" size="xl">{{ __('Nutrition Analytics') }}</flux:heading>

    <div class="space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-3">
            @include('fitness.analytics-period-fields', ['prefix' => 'rangeInput', 'draft' => $rangeInput])
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:text size="sm" role="status" data-nutrition-period>
                {{ DateDisplay::general($period['start']) }} – {{ DateDisplay::general($period['end']) }}
            </flux:text>
            <flux:button size="sm" variant="ghost" wire:click="resetRange">{{ __('Reset date range') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['targets' => 'rangeInput,resetRange', 'pending' => $rangePending])
    </div>

    <section class="min-w-0 space-y-3" aria-labelledby="nutrition-intake-heading">
        <flux:heading level="2" size="lg" id="nutrition-intake-heading">{{ __('Average logged intake') }}</flux:heading>
        @if ($coverage['logged'] === 0)
            <flux:text>{{ __('No food logged in this period.') }}</flux:text>
        @endif
        <div class="grid min-w-0 grid-cols-2 gap-2.5 lg:grid-cols-4 lg:gap-4">
            @foreach (FoodCatalog::NUTRIENTS as $field => $label)
                @php($average = $report['averages'][$field]['current'])
                <flux:card class="min-w-0 space-y-1 p-3! sm:p-4!" data-nutrition-average="{{ $field }}">
                    <flux:heading level="3" class="wrap-anywhere">{{ __($label) }}</flux:heading>
                    <p class="text-lg font-semibold tabular-nums wrap-anywhere">{{ Analytics::display($average['average'], $field) }}</p>
                    <flux:text size="sm">{{ trans_choice(':count complete logged day|:count complete logged days', $average['days']) }}</flux:text>
                    @if ($average['estimated'])
                        <flux:badge size="sm" color="amber">{{ __('Includes estimates') }}</flux:badge>
                    @endif
                </flux:card>
            @endforeach
        </div>
    </section>

    @include('fitness.nutrition-analytics-trend', ['rows' => $this->trend, 'weekly' => $this->weekly, 'plot' => $this->chart])

    <flux:card class="min-w-0 space-y-3" data-nutrition-target-summary>
        <div class="flex min-w-0 flex-wrap items-center gap-2">
            <flux:heading level="2" size="lg">{{ __('Historical target comparison') }}</flux:heading>
            <flux:badge size="sm">{{ __(FoodCatalog::NUTRIENTS[$nutrient]) }}</flux:badge>
            @if ($target['estimated'])
                <flux:badge size="sm" color="amber">{{ __('Includes estimates') }}</flux:badge>
            @endif
        </div>
        @if ($target['days'] === 0)
            <flux:text>{{ __('No complete logged days with an applicable target for this nutrient.') }}</flux:text>
        @else
            <dl class="grid min-w-0 grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ([
                    __('Matched average intake') => Analytics::display($target['logged'], $nutrient),
                    __('Matched average target') => Analytics::display($target['target'], $nutrient),
                    __('Logged share of target') => __(':value%', ['value' => Analytics::number($target['percent'], 1)]),
                    __('Matched days') => $target['days'],
                ] as $label => $value)
                    <div class="min-w-0">
                        <dt class="text-sm text-zinc-600 wrap-anywhere dark:text-zinc-400">{{ $label }}</dt>
                        <dd class="font-semibold tabular-nums wrap-anywhere">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
            <flux:text size="sm">{{ __('The percentage compares total logged intake with total applicable targets on the same complete days.') }}</flux:text>
        @endif
    </flux:card>

    @include('fitness.nutrition-analytics-coverage', ['coverage' => $coverage, 'months' => $this->months, 'calendarMonth' => $this->calendarMonth, 'days' => $report['days']])

    @include('fitness.nutrition-analytics-comparison', ['report' => $report, 'period' => $period])
</section>
