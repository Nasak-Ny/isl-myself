@use('App\Models\CardioActivity')
@use('App\Models\WorkoutSession')
@use('App\Support\CardioMetrics')
@use('App\Support\DateDisplay')

@php
    $system = $this->measurementSystem;
    $unit = CardioMetrics::distanceUnit($system);
@endphp

@if ($this->activities->isEmpty())
    <flux:card>
        <flux:text>{{ $emptyMessage ?? __('No cardio activities yet.') }}</flux:text>
    </flux:card>
@else
    <ul aria-label="{{ __('Cardio activities') }}"
        class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10">
        @foreach ($this->activities as $activity)
            @php
                $type = $activity->activity_type;
                $name = __(CardioActivity::TYPES[$type]);
                $distance = $activity->distance_metres;
                $pace = $distance !== null && $distance > 0 && in_array($type, ['running', 'walking'], true)
                    ? CardioMetrics::paceSeconds($activity->duration_seconds, $distance, $system) : null;
                $speed = $distance !== null && $distance > 0 && $activity->duration_seconds > 0 && $type === 'cycling'
                    ? CardioMetrics::speed($activity->duration_seconds, $distance, $system) : null;
            @endphp
            <li wire:key="cardio-{{ $activity->id }}" class="flex min-w-0 items-start justify-between gap-2 px-3 py-3 sm:px-4">
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                        <flux:heading level="2">{{ $name }}</flux:heading>
                        <flux:text size="sm">
                            <time datetime="{{ $activity->activity_date->toDateString() }}">{{ DateDisplay::general($activity->activity_date) }}</time>
                        </flux:text>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-zinc-600 dark:text-zinc-300">
                        <span>{{ __('Duration') }} · {{ WorkoutSession::durationLabel($activity->duration_seconds) }}</span>
                        @if ($distance !== null)
                            <span>{{ CardioMetrics::displayDistance($distance, $system) }} {{ __($unit) }}</span>
                        @endif
                        @if ($pace !== null)
                            <span>{{ __('Pace') }} · {{ sprintf('%d:%02d', intdiv($pace, 60), $pace % 60) }} / {{ __($unit) }}</span>
                        @endif
                        @if ($speed !== null)
                            <span>{{ __('Speed') }} · {{ $speed }} {{ __($system === 'imperial' ? 'mph' : 'km/h') }}</span>
                        @endif
                        @if ($activity->activity_count !== null && CardioActivity::countLabel($type) !== null)
                            <span>{{ __(CardioActivity::countLabel($type)) }} · {{ $activity->activity_count }}</span>
                        @endif
                        @if ($activity->intensity !== null)
                            <span>{{ __('Perceived intensity') }} · {{ $activity->intensity }}/10</span>
                        @endif
                    </div>
                    @if ($activity->notes !== null)
                        <flux:text size="sm" class="whitespace-pre-line wrap-anywhere">{{ $activity->notes }}</flux:text>
                    @endif
                </div>
                <flux:dropdown align="end" class="shrink-0">
                    <flux:button variant="ghost" icon="ellipsis-horizontal" class="min-h-10 min-w-10"
                        :aria-label="__('Actions for :item', ['item' => $name])" />
                    <flux:menu>
                        <flux:menu.item icon="pencil-square" wire:click="editActivity({{ $activity->id }})">
                            {{ __('Edit activity') }}
                        </flux:menu.item>
                        <flux:menu.item icon="trash" variant="danger" wire:click="confirmRemoval({{ $activity->id }})">
                            {{ __('Remove activity') }}
                        </flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            </li>
        @endforeach
    </ul>
    {{ $this->activities->links() }}
@endif
