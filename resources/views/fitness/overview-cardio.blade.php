@use('App\Models\WorkoutSession')
@use('App\Support\DateDisplay')

@php
    $headingLevel = $workspace ? '2' : '3';
    $subheadingLevel = $workspace ? '3' : '4';
    $preview = $cardio['preview'];
@endphp

<flux:card data-fitness-module="cardio" class="flex min-w-0 flex-col gap-4 border-zinc-200/80! dark:border-white/10!">
    <header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 items-center gap-2">
            <flux:icon :name="$cardio['link']['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
            <flux:heading :level="$headingLevel" size="lg">{{ __($cardio['link']['name']) }}</flux:heading>
        </div>
        @if ($cardio['canLog'])
            <flux:button :href="route('fitness.workouts.cardio', ['action' => 'log'])" variant="primary" icon="plus"
                class="min-h-10" wire:navigate>{{ __('Log activity') }}</flux:button>
        @endif
    </header>

    <div class="grid min-w-0 items-start gap-4 lg:grid-cols-2">
        <div class="min-w-0 space-y-2">
            <div class="flex min-w-0 flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <flux:heading :level="$subheadingLevel">{{ $workspace ? __('Last 30 days') : __('Last 7 days') }}</flux:heading>
                @if ($workspace)
                    <flux:text size="sm">{{ DateDisplay::general($cardio['period']['start']) }} – {{ DateDisplay::general($cardio['period']['end']) }}</flux:text>
                @endif
            </div>
            <dl class="flex flex-wrap gap-x-5 gap-y-2 rounded-xl border border-zinc-200 p-3 dark:border-white/10">
                @foreach ([
                    'Activity count' => $preview['activities'],
                    'Active days' => $preview['activeDays'],
                    'Total duration' => WorkoutSession::durationLabel($preview['duration']),
                ] as $label => $value)
                    <div class="min-w-0">
                        <dt class="text-sm text-zinc-600 wrap-anywhere dark:text-zinc-400">{{ __($label) }}</dt>
                        <dd class="text-lg font-semibold tabular-nums">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>

        <div class="min-w-0 space-y-2">
            <flux:heading :level="$subheadingLevel">{{ __('Recent cardio activities') }}</flux:heading>
            @if ($preview['recent'] === [])
                <flux:text>{{ __('No cardio activities in the selected period.') }}</flux:text>
            @else
                @include('fitness.cardio-preview', ['activities' => $preview['recent'], 'system' => $cardio['units'], 'showDate' => true])
            @endif
        </div>
    </div>

    <div class="flex min-w-0 flex-wrap gap-2 border-t border-zinc-200 pt-3 dark:border-white/10">
        <flux:button :href="route('fitness.workouts.cardio.history')" size="sm" variant="ghost"
            icon-trailing="chevron-right" class="min-h-10" wire:navigate>{{ __('Cardio history') }}</flux:button>
        <flux:button :href="route('fitness.workouts.cardio.analytics')" size="sm" variant="ghost"
            icon-trailing="chevron-right" class="min-h-10" wire:navigate>{{ __('Cardio analytics') }}</flux:button>
    </div>
</flux:card>
