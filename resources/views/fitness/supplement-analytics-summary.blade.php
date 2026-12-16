@use('App\Support\DateDisplay')

<flux:card class="min-w-0 space-y-4">
    <div class="space-y-1">
        <flux:heading level="2" size="lg">{{ $title }}</flux:heading>
        <flux:text size="sm">{{ DateDisplay::general($period['start']) }} – {{ DateDisplay::general($period['end']) }}</flux:text>
    </div>
    @include('fitness.supplement-analytics-metrics', ['counts' => $report['totals']])
    @if ($report['products'] !== [])
        <div class="space-y-2 border-t border-zinc-200 pt-3 dark:border-white/10">
            <flux:heading level="3">{{ __('Actual quantities by supplement') }}</flux:heading>
            <ul class="space-y-2">
                @foreach ($report['products'] as $product)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                        <div class="min-w-0">
                            <flux:text class="wrap-anywhere">{{ $product['name'] }}</flux:text>
                            <flux:text size="sm">{{ __(':planned planned recorded · :unplanned unplanned', ['planned' => $product['counts']['recorded'], 'unplanned' => $product['counts']['unplanned']]) }}</flux:text>
                        </div>
                        @include('fitness.supplement-analytics-amounts', ['amounts' => $product['amounts']])
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</flux:card>
