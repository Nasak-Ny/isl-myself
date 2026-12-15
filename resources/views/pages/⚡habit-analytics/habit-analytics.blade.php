
@use('App\Support\DateDisplay')
@use('App\Support\HabitAnalytics')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5">
    @include('pages.habit-report-header', ['title' => __('Habit analytics'), 'otherRoute' => 'habits.history', 'otherIcon' => 'clock', 'otherLabel' => __('Habit history')])

    <flux:card class="min-w-0 space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            <flux:select wire:model.live.change="habitInput" :label="__('Habit')">
                <flux:select.option value="">{{ __('All habits') }}</flux:select.option>
                @foreach ($this->habits as $option)
                    <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                @endforeach
            </flux:select>
            @include('fitness.analytics-period-fields', ['prefix' => 'rangeInput', 'draft' => $rangeInput])
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:checkbox wire:model.live="comparePeriod" :label="__('Compare preceding period')" />
            <flux:button size="sm" variant="ghost" wire:click="resetRange">{{ __('Reset date range') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['targets' => 'rangeInput, habitInput, comparePeriod, resetRange', 'pending' => $rangePending])
    </flux:card>

    <div @class(['grid min-w-0 gap-4', 'md:grid-cols-2' => $this->precedingReport !== null])>
        @include('pages.habit-analytics-summary', ['title' => __('Selected period'), 'period' => $this->period, 'totals' => $this->report['totals']])
        @if ($this->precedingReport !== null)
            @include('pages.habit-analytics-summary', ['title' => __('Preceding period'), 'period' => $this->precedingPeriod, 'totals' => $this->precedingReport['totals']])
        @endif
    </div>

    <flux:card class="min-w-0 space-y-3">
        <flux:heading level="2" size="lg">{{ __('Habit trends') }}</flux:heading>
        @if ($this->report['trend'] === [])
            <flux:text>{{ __('Select one habit to see its trends.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                @foreach ($this->report['trend'] as $week)
                    @php($totals = $week['totals'])
                    <li class="grid gap-x-4 gap-y-1 py-3 sm:grid-cols-2">
                        <flux:heading level="3" class="sm:col-span-2">{{ DateDisplay::general($week['start']) }} – {{ DateDisplay::general($week['end']) }}</flux:heading>
                        <flux:text size="sm">{{ __('Check-ins: :count', ['count' => $totals['completions']]) }}</flux:text>
                        @if ($totals['scheduled'] > 0)
                            <flux:text size="sm">{{ __('Daily scheduled completion: :rate%', ['rate' => HabitAnalytics::percentage($totals['dailyDone'], $totals['scheduled'])]) }}</flux:text>
                        @endif
                        @if ($totals['weeklyTarget'] > 0)
                            <flux:text size="sm">{{ __('Weekly target attainment: :rate%', ['rate' => HabitAnalytics::percentage($totals['weeklyCredited'], $totals['weeklyTarget'])]) }}</flux:text>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </flux:card>
    <flux:text size="sm">{{ __('Daily rates include closed scheduled dates. Weekly targets are reported when the week closes.') }}</flux:text>
</section>
