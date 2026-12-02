@use('App\Support\DateDisplay')
@use('App\Support\FitnessGoalProgress')
@use('App\Support\MeasurementAnalytics')

@if ($progress === null)
    <flux:text size="sm">{{ __('No readings are available for the current target version.') }}</flux:text>
@else
    @php($evaluation = $progress['evaluation'])
    <div class="flex min-w-0 flex-col gap-2" data-goal-progress>
        @if ($showBaseline ?? false)
            <div class="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1 text-sm">
                <span class="text-zinc-600 dark:text-zinc-400">{{ __('Baseline reading') }}</span>
                <span class="font-medium tabular-nums">{{ MeasurementAnalytics::labelValue($progress['first']['value'], $field, $units) }} · {{ DateDisplay::general($progress['first']['date']) }}</span>
            </div>
        @endif
        <div class="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1 text-sm">
            <span class="text-zinc-600 dark:text-zinc-400">{{ __('Latest reading') }}</span>
            <span class="font-medium tabular-nums">{{ MeasurementAnalytics::labelValue($progress['latest']['value'], $field, $units) }} · {{ DateDisplay::general($progress['latest']['date']) }}</span>
        </div>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <flux:badge size="sm" :color="$evaluation['satisfied'] ? 'emerald' : 'zinc'">{{ FitnessGoalProgress::label($evaluation['state']) }}</flux:badge>
            <flux:text size="sm">{{ __(':distance remaining', ['distance' => MeasurementAnalytics::labelCalculated($evaluation['remaining'], $field, $units)]) }}</flux:text>
        </div>
        @if ($evaluation['progress'] !== null)
            <div class="flex items-center gap-2">
                <progress class="h-1.5 w-full max-w-44 appearance-none overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700 [&::-moz-progress-bar]:bg-emerald-700 dark:[&::-moz-progress-bar]:bg-emerald-300 [&::-webkit-progress-bar]:bg-transparent [&::-webkit-progress-value]:bg-emerald-700 dark:[&::-webkit-progress-value]:bg-emerald-300" aria-label="{{ __('Goal progress') }}"
                    value="{{ $evaluation['progress'] }}" max="100"></progress>
                <span class="text-xs font-medium tabular-nums">{{ $evaluation['progress']->strippedOfTrailingZeros() }}%</span>
            </div>
        @elseif (($showBaseline ?? false) && $progress['first']['date']->eq($progress['latest']['date']))
            <flux:text size="sm">{{ __('At least two readings are needed to calculate change.') }}</flux:text>
        @endif
    </div>
@endif
