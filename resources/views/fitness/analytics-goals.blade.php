@use('App\Models\Goal')
@use('App\Support\DateDisplay')
@use('App\Support\FitnessGoalMeasurement')

@if ($this->goalOptions->isEmpty())
    <flux:card>
        <flux:text>{{ __('You have no fitness goals to analyze.') }}</flux:text>
    </flux:card>
@else
    <flux:card class="min-w-0">
        <div role="group" aria-label="{{ __('Filters') }}" class="grid min-w-0 items-start gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <flux:select wire:model.live.change="goalFilters.id" :label="__('Goal')">
                @foreach ($this->goalOptions as $option)
                    <flux:select.option wire:key="analytics-goal-{{ $option->id }}" :value="$option->id">
                        {{ $option->title }} · {{ __(Goal::STATUSES[$option->status]) }}
                    </flux:select.option>
                @endforeach
            </flux:select>
            @include('fitness.analytics-period-fields', ['prefix' => 'goalFilters', 'draft' => $goalFilters])
        </div>
    </flux:card>
    @include('fitness.filter-feedback', ['targets' => 'goalFilters', 'pending' => $filterFeedback['goalFilters'] ?? null])

    @if ($this->goalData !== null)
        @php(['goal' => $selected, 'field' => $field, 'period' => $period, 'history' => $history, 'current' => $progress] = $this->goalData)
        <flux:card class="flex min-w-0 flex-col gap-4">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <flux:heading level="3" size="lg" class="wrap-anywhere">{{ $selected->title }}</flux:heading>
                    <flux:text>{{ __(Goal::KINDS[$selected->kind]) }}</flux:text>
                </div>
                <flux:badge size="sm">{{ __(Goal::STATUSES[$selected->status]) }}</flux:badge>
            </div>
            @if ($field === null)
                <flux:text>{{ __('Custom goals are evaluated manually.') }}</flux:text>
            @elseif ($selected->isEditable())
                @if ($selected->effectiveTarget === null || $selected->start_date->toDateString() > $this->today->toDateString())
                    <flux:text>{{ __('No target is effective today.') }}</flux:text>
                @else
                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <flux:text>{{ __('Current target') }}</flux:text>
                        <span class="font-semibold">{{ FitnessGoalMeasurement::describe($selected->effectiveTarget, $selected->kind, $this->units) }}</span>
                        <flux:text size="sm">{{ __('Effective :date', ['date' => DateDisplay::general($selected->effectiveTarget->effective_from)]) }}</flux:text>
                    </div>
                    @include('fitness.goal-progress-summary', ['units' => $this->units, 'showBaseline' => true])
                @endif
            @else
                <flux:text>{{ __('This goal is shown for historical review.') }}</flux:text>
            @endif
        </flux:card>

        @if ($history !== null)
            <flux:card class="flex min-w-0 flex-col gap-4">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <flux:heading level="3" size="lg">{{ __('Historical target evaluation') }}</flux:heading>
                    <flux:text class="tabular-nums">{{ DateDisplay::general($period['start']) }} – {{ DateDisplay::general($period['end']) }}</flux:text>
                </div>
                @if ($history['readings'] === [])
                    <flux:text>{{ __('No readings are available for this analysis period.') }}</flux:text>
                @endif
                @if ($history['readings'] !== [] || $history['segments'] !== [])
                    <x-measurement-chart :$period :$field :units="$this->units" chart-id="goal-history"
                        :readings="$history['readings']" :segments="$history['segments']" historical />
                @endif
                @if ($history['segments'] !== [])
                    <details class="rounded-lg border border-zinc-200 dark:border-white/10">
                        <summary class="cursor-pointer rounded-lg px-3 py-2.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2">{{ __('View target periods') }}</summary>
                        <ul class="max-h-64 divide-y divide-zinc-100 overflow-auto px-3 pb-2 dark:divide-white/10">
                            @foreach ($history['segments'] as $segment)
                                <li wire:key="target-period-{{ $segment['target']->id }}" class="flex flex-wrap justify-between gap-x-3 gap-y-1 py-2 text-sm">
                                    <span class="tabular-nums">{{ DateDisplay::general($segment['start']) }} – {{ DateDisplay::general($segment['end']) }}</span>
                                    <span class="font-medium">{{ FitnessGoalMeasurement::describe($segment['target'], $selected->kind, $this->units) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </flux:card>
        @endif
    @endif
@endif
