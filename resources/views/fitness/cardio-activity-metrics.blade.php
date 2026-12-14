@use('App\Models\CardioActivity')
@use('App\Models\WorkoutSession')
@use('App\Support\CardioMetrics')

@php
    $type = $activity->activity_type;
    $distance = $activity->distance_metres;
    $unit = CardioMetrics::distanceUnit($system);
    $pace = $distance !== null && $distance > 0 && in_array($type, ['running', 'walking'], true)
        ? CardioMetrics::paceSeconds($activity->duration_seconds, $distance, $system) : null;
    $speed = $distance !== null && $distance > 0 && $activity->duration_seconds > 0 && $type === 'cycling'
        ? CardioMetrics::speed($activity->duration_seconds, $distance, $system) : null;
@endphp

<ul class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-zinc-600 dark:text-zinc-300">
    <li>{{ __('Duration') }} · {{ WorkoutSession::durationLabel($activity->duration_seconds) }}</li>
    @if ($distance !== null)
        <li>{{ CardioMetrics::displayDistance($distance, $system) }} {{ __($unit) }}</li>
    @endif
    @if ($pace !== null)
        <li>{{ __('Pace') }} · {{ sprintf('%d:%02d', intdiv($pace, 60), $pace % 60) }} / {{ __($unit) }}</li>
    @endif
    @if ($speed !== null)
        <li>{{ __('Speed') }} · {{ $speed }} {{ __($system === 'imperial' ? 'mph' : 'km/h') }}</li>
    @endif
    @if ($activity->activity_count !== null && CardioActivity::countLabel($type) !== null)
        <li>{{ __(CardioActivity::countLabel($type)) }} · {{ $activity->activity_count }}</li>
    @endif
    @if ($activity->intensity !== null)
        <li>{{ __('Perceived intensity') }} · {{ $activity->intensity }}/10</li>
    @endif
</ul>
