@use('App\Models\BodyMeasurement')
@use('App\Support\DateDisplay')

<div class="flex min-w-0 flex-col gap-5">
    <div class="flex flex-col gap-1">
        <flux:heading level="2" size="lg">{{ __('Measurement details') }}</flux:heading>
        <flux:text>
            <time datetime="{{ $record->measurement_date->toDateString() }}">{{ DateDisplay::general($record->measurement_date) }}</time>
        </flux:text>
    </div>

    @if ($phase !== null)
        <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm">
            <flux:text>{{ __('Fitness phase for this date') }}</flux:text>
            <span class="font-medium wrap-anywhere">{{ $phase->title }}</span>
        </div>
    @endif

    @foreach (['primary' => 'Primary measurements', 'composition' => 'Body composition', 'upper' => 'Upper body', 'lower' => 'Lower body'] as $group => $heading)
        @php($readings = array_filter($record->only(array_keys(BodyMeasurement::GROUPS[$group])), fn ($value) => $value !== null))
        @if ($readings !== [])
            <section wire:key="history-details-{{ $group }}" class="flex min-w-0 flex-col gap-3 border-t border-zinc-100 pt-4 dark:border-white/10">
                <flux:heading level="3">{{ __($heading) }}</flux:heading>
                <dl class="grid min-w-0 grid-cols-2 gap-3">
                    @foreach ($readings as $field => $reading)
                        <div wire:key="history-details-{{ $field }}" class="min-w-0">
                            <dt class="text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">{{ __($labels[$field]) }}</dt>
                            <dd class="text-sm font-semibold">@include('fitness.measurement-history-reading')</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif
    @endforeach

    @if ($record->notes !== null)
        <section class="flex min-w-0 flex-col gap-2 border-t border-zinc-100 pt-4 dark:border-white/10">
            <flux:heading level="3">{{ __('Notes') }}</flux:heading>
            <flux:text class="leading-relaxed wrap-anywhere whitespace-pre-wrap">{{ $record->notes }}</flux:text>
        </section>
    @endif
</div>
