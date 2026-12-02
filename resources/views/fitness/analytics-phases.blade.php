@use('App\Models\BodyMeasurement')
@use('App\Models\FitnessPhase')
@use('App\Support\DateDisplay')

@if ($this->phaseOptions->isEmpty())
    <flux:card>
        <flux:text>{{ __('You have no fitness phases to analyze.') }}</flux:text>
    </flux:card>
@else
    <flux:card class="min-w-0">
        <div role="group" aria-label="{{ __('Filters') }}" class="grid min-w-0 items-start gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <flux:select wire:model.live.change="phaseFilters.field" :label="__('Measurement type')">
                @include('fitness.analytics-field-options', ['context' => 'phase'])
            </flux:select>
            @foreach (['first' => 'Fitness phase', 'second' => 'Comparison phase'] as $slot => $label)
                @php($otherSlot = $slot === 'first' ? 'second' : 'first')
                <div wire:key="phase-{{ $slot }}-filters" class="flex min-w-0 flex-col gap-3">
                    <flux:select :wire:model.live.change="'phaseFilters.'.$slot" :label="__($label)">
                        @if ($slot === 'second')
                            <flux:select.option value="">{{ __('No comparison') }}</flux:select.option>
                        @endif
                        @foreach ($this->phaseOptions as $option)
                            <flux:select.option wire:key="phase-{{ $slot }}-{{ $option->id }}" :value="$option->id"
                                :disabled="in_array($phaseFilters[$otherSlot] ?? null, [$option->id, (string) $option->id], true)">
                                {{ $option->title }} · {{ DateDisplay::general($option->start_date) }}
                            </flux:select.option>
                        @endforeach
                    </flux:select>
                    @if (filled($phaseFilters[$slot] ?? null))
                        <details class="min-w-0 rounded-lg border border-zinc-200 dark:border-white/10"
                            @if (filled($phaseFilters[$slot.'Start'] ?? null) || filled($phaseFilters[$slot.'End'] ?? null)) open @endif>
                            <summary class="cursor-pointer rounded-lg px-3 py-2.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2">{{ __('Choose analysis dates') }}</summary>
                            <div class="flex min-w-0 flex-col gap-3 p-3 pt-0">
                                <flux:input type="date" :wire:model.live.change="'phaseFilters.'.$slot.'Start'" :label="__('Start date')" />
                                <flux:input type="date" :wire:model.live.change="'phaseFilters.'.$slot.'End'" :label="__('End date')" />
                            </div>
                        </details>
                    @endif
                </div>
            @endforeach
        </div>
    </flux:card>
    @include('fitness.filter-feedback', ['targets' => 'phaseFilters', 'pending' => $filterFeedback['phaseFilters'] ?? null])

    <div class="grid min-w-0 gap-4 {{ count($this->phaseData) > 1 ? 'lg:grid-cols-2' : '' }}">
        @foreach ($this->phaseData as $slot => $result)
            @php(['phase' => $phase, 'period' => $period, 'field' => $field, 'stats' => $stats, 'readings' => $readings, 'needsRange' => $needsRange] = $result)
            <flux:card wire:key="phase-analysis-{{ $slot }}" class="flex min-w-0 flex-col gap-5">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <flux:heading level="3" size="lg" class="wrap-anywhere">{{ $phase->title }}</flux:heading>
                        <flux:text>{{ __(FitnessPhase::TYPES[$phase->type]['label']) }}</flux:text>
                    </div>
                    <flux:badge size="sm">{{ $phase->isActive() ? __('Active') : __('Ended') }}</flux:badge>
                </div>
                @if ($period !== null)
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <flux:heading level="4">{{ __(BodyMeasurement::labels()[$field]) }}</flux:heading>
                        <flux:text size="sm" class="tabular-nums">{{ DateDisplay::general($period['start']) }} – {{ DateDisplay::general($period['end']) }}</flux:text>
                    </div>
                @endif
                @if ($needsRange)
                    <flux:text>{{ __('This phase spans more than 366 days. Choose analysis dates within the phase.') }}</flux:text>
                @elseif ($period === null)
                    <flux:text>{{ __('There are no calendar days to analyze in this phase.') }}</flux:text>
                @elseif ($stats === null)
                    <flux:text>{{ __('No readings are available for this analysis period.') }}</flux:text>
                @else
                    @include('fitness.analytics-statistics', ['context' => 'phase-stats-'.$slot, 'units' => $this->units, 'compact' => count($this->phaseData) > 1])
                    <x-measurement-chart :$period :$readings :$field :units="$this->units" :chart-id="'phase-'.$slot" />
                @endif
            </flux:card>
        @endforeach
    </div>
@endif
