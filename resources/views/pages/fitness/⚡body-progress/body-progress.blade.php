
@use('App\Models\BodyMeasurement', 'Measurement')
@use('App\Support\DateDisplay')
@use('App\Support\FitnessHeight')
@use('App\Support\FitnessMeasurementUnits', 'Units')

<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6 sm:gap-8" @if ($openShortcut) wire:init="newMeasurement" @endif>
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Body Progress') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <section aria-labelledby="body-progress-heading" class="grid min-w-0 gap-4 rounded-3xl border border-emerald-100 bg-emerald-50 p-6 sm:grid-cols-[auto_minmax(0,1fr)] sm:items-center sm:gap-6 sm:p-9 xl:grid-cols-[auto_minmax(0,1fr)_auto] dark:border-emerald-400/15 dark:bg-[#123427]">
        <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white text-emerald-700 sm:size-14 dark:bg-white/10 dark:text-emerald-200">
            <flux:icon.chart-bar class="size-6" aria-hidden="true" />
        </div>
        <div class="min-w-0">
            <h1 id="body-progress-heading" class="text-3xl leading-tight font-semibold wrap-anywhere text-emerald-950 sm:text-4xl dark:text-white">{{ __('Body Progress') }}</h1>
            <p class="mt-2 text-sm leading-relaxed text-emerald-900 sm:text-base dark:text-emerald-50/90">{{ __('Log the measurements you want to track and see your latest recorded values.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 sm:col-span-2 xl:col-span-1">
            <flux:button :href="route('fitness.body-progress.history')" wire:navigate variant="ghost" icon="clock">{{ __('View history') }}</flux:button>
            <flux:button :href="route('fitness.body-progress.analytics')" wire:navigate variant="ghost" icon="chart-bar">{{ __('Analytics') }}</flux:button>
            <flux:button :href="route('fitness.body-progress.photos.index')" wire:navigate variant="ghost" icon="photo">{{ __('Progress Photos') }}</flux:button>
            <flux:button wire:click="newMeasurement" variant="primary" icon="plus">{{ __('Log measurements') }}</flux:button>
        </div>
    </section>

    @php($units = $this->measurementSystem)
    @php($labels = Measurement::labels())
    <div class="grid min-w-0 gap-4 sm:grid-cols-3">
        @foreach ($this->latestReadings as $field => $reading)
            <flux:card wire:key="latest-{{ $field }}" class="flex min-w-0 flex-col gap-2 border-zinc-200/80! dark:border-white/10!">
                <flux:heading level="2">{{ __($labels[$field]) }}</flux:heading>
                @if ($reading !== null)
                    <p class="text-2xl leading-snug font-semibold wrap-anywhere tabular-nums">
                        {{ Units::forDisplay($reading['value'], Measurement::quantity($field), $units, Measurement::bounds($field)) }}
                        <span class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ __(Units::unit(Measurement::quantity($field), $units)) }}</span>
                    </p>
                    <flux:text><time datetime="{{ $reading['date']->toDateString() }}">{{ DateDisplay::general($reading['date']) }}</time></flux:text>
                @else
                    <flux:text>{{ __('No reading yet') }}</flux:text>
                @endif
            </flux:card>
        @endforeach
    </div>

    @if ($this->referenceHeight !== null)
        @php($height = $units === 'imperial' ? FitnessHeight::toImperial($this->referenceHeight) : null)
        <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm">
            <flux:text>{{ __('Reference height') }}</flux:text>
            <span class="font-medium tabular-nums">
                {{ $height === null
                    ? __(':value cm', ['value' => $this->referenceHeight])
                    : __(':feet ft :inches in', $height) }}
            </span>
        </div>
    @endif

    <flux:card class="flex min-w-0 flex-col gap-4 border-zinc-200/80! dark:border-white/10!">
        <flux:heading level="2" size="lg">{{ __('Recent measurements') }}</flux:heading>
        @if ($this->recentMeasurements->isEmpty())
            <flux:text>{{ __('Log your first daily record with any measurement you want to track.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-white/10">
                @foreach ($this->recentMeasurements as $record)
                    @php($sample = array_slice(array_filter($record->only(array_keys($labels)), fn ($value) => $value !== null), 0, 3, true))
                    <li wire:key="measurement-{{ $record->id }}" class="flex min-w-0 flex-wrap items-start justify-between gap-x-6 gap-y-2 py-4 first:pt-0 last:pb-0">
                        <div class="flex min-w-0 flex-col gap-2">
                            <time class="text-sm font-semibold tabular-nums" datetime="{{ $record->measurement_date->toDateString() }}">{{ DateDisplay::general($record->measurement_date) }}</time>
                            <dl class="flex flex-wrap gap-x-5 gap-y-2">
                                @foreach ($sample as $field => $value)
                                    <div>
                                        <dt class="text-xs leading-relaxed text-zinc-600 dark:text-zinc-400">{{ __($labels[$field]) }}</dt>
                                        <dd class="text-sm font-medium tabular-nums">
                                            {{ Units::forDisplay($value, Measurement::quantity($field), $units, Measurement::bounds($field)) }}
                                            {{ __(Units::unit(Measurement::quantity($field), $units)) }}
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                        <flux:button wire:click="editMeasurement({{ $record->id }})" variant="ghost" size="sm" icon="pencil-square">{{ __('Edit measurements') }}</flux:button>
                    </li>
                @endforeach
            </ul>
        @endif
    </flux:card>

    @include('fitness.body-measurement-modal')
</div>
