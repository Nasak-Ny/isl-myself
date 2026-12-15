@use('App\Support\DateDisplay')
@use('App\Support\HabitTimeline')
@use('App\Support\MeasurementAnalytics')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5">
    @include('pages.habit-report-header', ['title' => __('Habit history'), 'otherRoute' => 'habits.analytics', 'otherIcon' => 'chart-bar', 'otherLabel' => __('Habit analytics')])

    <flux:card class="min-w-0 space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            <flux:select wire:model.live.change="filterInput.habit" :label="__('Habit')">
                <flux:select.option value="">{{ __('All habits') }}</flux:select.option>
                @foreach ($this->habits as $habit)
                    <flux:select.option :value="$habit->id">{{ $habit->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live.change="filterInput.category" :label="__('Category')">
                <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
                @foreach ($this->categories as $category)
                    <flux:select.option :value="$category">{{ $category }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model.live.change="filterInput.start" type="date" :label="__('Start date')" />
            <flux:input wire:model.live.change="filterInput.end" type="date" :label="__('End date')" />
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:text aria-live="polite">{{ __('Dates found: :count', ['count' => $this->entries->total()]) }}</flux:text>
            <flux:button type="button" variant="ghost" size="sm" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['pending' => $filtersPending, 'targets' => 'filterInput,resetFilters'])
    </flux:card>

    @if ($calendar = $this->calendar)
        @include('pages.habit-history-calendar')
    @elseif ($this->entries->isNotEmpty())
        <flux:text>{{ __('Select one habit to see its completion calendar.') }}</flux:text>
    @endif

    @if ($correction === null)
        <flux:error name="checkIn" />
        <flux:error name="date" />
    @endif

    @if ($this->entries->isEmpty())
        <flux:card><flux:text>{{ __('No habit dates match these filters.') }}</flux:text></flux:card>
    @else
        <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10">
            @foreach ($this->entries as ['habit' => $habit, 'day' => $day])
                <li wire:key="habit-history-{{ $habit->id }}-{{ $day['date']->toDateString() }}"
                    class="flex min-w-0 flex-wrap items-center justify-between gap-3 p-4">
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-baseline gap-2">
                            <flux:heading level="3" class="wrap-anywhere">{{ $habit->name }}</flux:heading>
                            <flux:badge size="sm" :color="$day['checked'] ? 'emerald' : 'zinc'">{{ __(HabitTimeline::STATES[$day['state']]) }}</flux:badge>
                            @if ($habit->status === 'archived')
                                <flux:badge size="sm">{{ __('Archived') }}</flux:badge>
                            @endif
                        </div>
                        <flux:text size="sm">
                            <time datetime="{{ $day['date']->toDateString() }}">{{ DateDisplay::general($day['date']) }}</time>
                            @if ($habit->category !== null) · {{ $habit->category }} @endif
                            · {{ $habit->timezone }}
                        </flux:text>
                    </div>
                    @if ($day['canCorrect'])
                        <flux:button type="button" variant="ghost" size="sm" class="min-h-10"
                            wire:click="openCorrection({{ $habit->id }}, '{{ $day['date']->toDateString() }}')"
                            :aria-label="__('Correct :habit for :date', ['habit' => $habit->name, 'date' => DateDisplay::general($day['date'])])">
                            {{ __('Correct check-in') }}
                        </flux:button>
                    @endif
                </li>
            @endforeach
        </ul>
        {{ $this->entries->links() }}
    @endif

    <flux:modal name="habit-correction" wire:close="closeCorrection" class="w-[calc(100%-2rem)] min-w-0 max-w-md p-4 sm:p-6"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'habit-correction-heading')">
        @if ($correction !== null)
            <div class="space-y-4">
                <flux:heading id="habit-correction-heading" level="2" size="lg">{{ $correction['checked'] ? __('Mark complete?') : __('Clear this completion?') }}</flux:heading>
                <flux:text class="wrap-anywhere">
                    {{ $correction['name'] }} · {{ DateDisplay::general(MeasurementAnalytics::civilDate($correction['date'])) }} · {{ $correction['timezone'] }}
                </flux:text>
                <flux:error name="checkIn" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button type="button" variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="button" variant="primary" wire:click="saveCorrection" wire:loading.attr="disabled" wire:target="saveCorrection">{{ __('Save correction') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
