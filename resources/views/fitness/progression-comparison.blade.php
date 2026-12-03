@use('App\Support\DateDisplay')
@use('App\Support\ExerciseProgression', 'Progression')

@php
    $latest = $comparison->first();
    $previous = $comparison->get(1);
    $matches = $previous !== null && $latest !== null ? Progression::matchSets($latest, $previous) : null;
@endphp

<flux:card class="space-y-4">
    <div class="space-y-1">
        <flux:heading level="2" size="lg">{{ __('Latest vs previous workout') }}</flux:heading>
        @if ($latest !== null)
            <flux:text size="sm">{{ __('Completed working sets for this configuration and period.') }}</flux:text>
        @endif
    </div>

    @if ($latest === null)
        <flux:text>{{ __('No comparable working sets in this period.') }}</flux:text>
    @else
        <div class="grid min-w-0 gap-3 sm:grid-cols-2">
            @foreach ($comparison as $workout)
                <div wire:key="progression-workout-{{ $workout->id }}" class="min-w-0 space-y-1 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
                    <flux:text size="sm">{{ $loop->first ? __('Latest workout') : __('Previous workout') }} · {{ DateDisplay::general($workout->workout_date) }}</flux:text>
                    <flux:link class="wrap-anywhere" :href="route('fitness.workouts.show', $workout)" wire:navigate>{{ $workout->name }}</flux:link>
                    @if ($matches === null)
                        @foreach ($workout->exercises as $entry)
                            <div wire:key="progression-entry-{{ $entry->id }}" class="space-y-1 border-t border-zinc-200 pt-2 dark:border-white/10">
                                <flux:text size="sm" class="wrap-anywhere">{{ $entry->displayName(app()->getLocale()) }}</flux:text>
                                @include('fitness.progression-set-list', ['sets' => $entry->sets])
                            </div>
                        @endforeach
                    @endif
                </div>
            @endforeach
        </div>

        @if ($previous === null)
            <flux:text size="sm">{{ __('A second workout is needed for a set comparison.') }}</flux:text>
        @elseif ($matches === null)
            <flux:text size="sm">{{ __('Multiple occurrences of this configuration make set matching ambiguous. Each occurrence is shown separately.') }}</flux:text>
        @else
            @foreach ($matches['matched'] as $pair)
                <div wire:key="progression-matched-{{ $pair['latest']->id }}" class="space-y-2 border-t border-zinc-200 pt-3 dark:border-white/10">
                    <flux:heading level="3">{{ __('Set :number', ['number' => $pair['latest']->position]) }}</flux:heading>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        @foreach (['latest' => __('Latest workout'), 'previous' => __('Previous workout')] as $side => $label)
                            <div wire:key="progression-matched-{{ $pair[$side]->id }}-{{ $side }}" class="min-w-0">
                                <dt class="text-zinc-600 dark:text-zinc-400">{{ $label }}</dt>
                                <dd class="font-medium tabular-nums">{{ Progression::setValue($pair[$side], $units) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @php($changes = Progression::setChanges($pair['latest'], $pair['previous']))
                    @if ($changes !== [])
                        <dl class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                            @foreach ($changes as $measure => $difference)
                                <div wire:key="progression-change-{{ $pair['latest']->id }}-{{ $measure }}" class="flex flex-wrap items-baseline gap-x-1.5">
                                    <dt class="text-zinc-600 dark:text-zinc-400">{{ match ($measure) {
                                        'load' => $assisted ? __('Assistance change') : __('Load change'),
                                        'duration' => __('Duration change'),
                                        default => __('Repetition change'),
                                    } }}</dt>
                                    <dd class="tabular-nums">{{ Progression::displayChange($difference, $measure, $units) }} {{ __(Progression::unit($measure, $units)) }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                </div>
            @endforeach
            @foreach (['latestOnly' => __('Only in latest workout'), 'previousOnly' => __('Only in previous workout')] as $side => $label)
                @if ($matches[$side] !== [])
                    <div wire:key="progression-unmatched-{{ $side }}" class="space-y-1.5 border-t border-zinc-200 pt-3 dark:border-white/10">
                        <flux:heading level="3">{{ $label }}</flux:heading>
                        @include('fitness.progression-set-list', ['sets' => $matches[$side]])
                    </div>
                @endif
            @endforeach
        @endif
    @endif
</flux:card>
