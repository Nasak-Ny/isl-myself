@use('App\Models\BodyMeasurement')
@use('App\Support\MeasurementAnalytics')

<flux:card data-daily-activity="measurements" class="flex min-w-0 flex-col gap-3 p-4!">
    <flux:heading level="3">{{ __($summary['link']['name']) }}</flux:heading>
    @if ($summary['primary'] === [] && $summary['additional'] === 0)
        <flux:text>{{ __('No measurements for this date.') }}</flux:text>
    @else
        @if ($summary['primary'] !== [])
            <dl class="grid min-w-0 grid-cols-2 gap-3">
                @foreach ($summary['primary'] as $field => $value)
                    <div class="min-w-0">
                        <dt class="text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">{{ __(BodyMeasurement::GROUPS['primary'][$field]) }}</dt>
                        <dd class="font-semibold wrap-anywhere tabular-nums">{{ MeasurementAnalytics::labelValue($value, $field, $summary['units']) }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
        @if ($summary['additional'] > 0)
            <flux:text size="sm">{{ trans_choice(':count additional measurement|:count additional measurements', $summary['additional']) }}</flux:text>
        @endif
    @endif
    <flux:button :href="route('fitness.body-progress.history')" size="sm" variant="ghost" icon-trailing="chevron-right"
        class="mt-auto min-h-10 self-start" wire:navigate>{{ __('Measurement History') }}</flux:button>
</flux:card>
