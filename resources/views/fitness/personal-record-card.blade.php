@use('App\Support\DateDisplay')
@use('App\Support\ExerciseClassification', 'Classification')
@use('App\Support\ExerciseProgression', 'Progression')

@php
    $entry = $record->workoutSessionExercise;
    $workout = $entry?->workoutSession;
    $exercise = $entry?->exercise;
@endphp

@if ($entry !== null && $workout !== null && $exercise !== null)
    @php
        $assisted = $entry->load_convention === 'assisted_weight';
        $measure = $exact ? 'reps' : match ($entry->tracking_mode) {
            'weight_reps' => 'load',
            'duration' => 'duration',
            default => 'reps',
        };
        $label = $exact
            ? ($assisted ? __('Most reps at selected assistance') : __('Most reps at selected load'))
            : match ($measure) {
                'load' => $assisted ? __('Lowest assistance') : __('Heaviest working-set load'),
                'duration' => __('Longest working set'),
                default => __('Most reps in one set'),
            };
        $value = match ($measure) {
            'load' => Progression::display($record->load_kg, 'load', $units),
            'duration' => $record->duration_seconds,
            default => $record->reps,
        };
        $sourceUrl = route('fitness.workouts.show', $workout).'#workout-set-'.$record->id;
    @endphp
    <flux:card wire:key="personal-record-{{ $exact ? 'exact-' : 'best-' }}{{ $record->id }}" class="flex min-w-0 flex-col justify-between gap-4">
        <div class="min-w-0 space-y-1">
            <flux:heading level="3" size="lg" class="wrap-anywhere">{{ $exercise->displayName(app()->getLocale()) }}</flux:heading>
            <flux:text size="sm" class="wrap-anywhere">
                {{ __(Classification::EQUIPMENT[$entry->equipment_type]) }} · {{ __(Classification::TRACKING[$entry->tracking_mode]) }}
                @if ($entry->load_convention !== null)
                    · {{ __(Classification::LOADS[$entry->load_convention]['label']) }}
                @endif
            </flux:text>
        </div>
        <div class="space-y-1">
            <flux:text size="sm">{{ $label }}</flux:text>
            <p class="text-2xl font-semibold tabular-nums">{{ $value }} <span class="text-base font-medium">{{ __(Progression::unit($measure, $units)) }}</span></p>
            @if ($exact)
                <flux:text size="sm">{{ Progression::display($record->load_kg, 'load', $units) }} {{ __(Progression::unit('load', $units)) }}</flux:text>
            @elseif ($measure === 'load')
                <flux:text size="sm">{{ __(':count reps', ['count' => $record->reps]) }}</flux:text>
            @endif
        </div>
        <div class="min-w-0 space-y-1 border-t border-zinc-200 pt-3 text-sm dark:border-white/10">
            <p class="text-zinc-600 dark:text-zinc-400">
                <time datetime="{{ $workout->workout_date->toDateString() }}">{{ DateDisplay::general($workout->workout_date) }}</time>
                · {{ __('Set :number', ['number' => $record->position]) }}
            </p>
            <flux:link class="wrap-anywhere" :href="$sourceUrl" :aria-label="__('View set :number in :workout', ['number' => $record->position, 'workout' => $workout->name])" wire:navigate>
                {{ $workout->name }}
            </flux:link>
        </div>
    </flux:card>
@endif
