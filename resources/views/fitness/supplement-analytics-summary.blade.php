@use('App\Support\DateDisplay')
@use('App\Support\SupplementAnalytics')

<flux:card class="min-w-0 space-y-4">
    <div class="space-y-1">
        <flux:heading level="2" size="lg">{{ $title }}</flux:heading>
        <flux:text size="sm">{{ DateDisplay::general($period['start']) }} – {{ DateDisplay::general($period['end']) }}</flux:text>
    </div>
    @include('fitness.supplement-analytics-metrics', ['counts' => $report['totals']])
    @if ($report['products'] !== [])
        <div class="space-y-2 border-t border-zinc-200 pt-3 dark:border-white/10">
            <flux:heading level="3">{{ __('By supplement') }}</flux:heading>
            <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                @foreach ($report['products'] as $product)
                    @php
                        $counts = $product['counts'];
                        $percentage = SupplementAnalytics::percentage($counts);
                        $coverage = __(':done of :total eligible slots recorded', ['done' => $counts['closedRecorded'], 'total' => $counts['eligible']]);
                    @endphp
                    <li wire:key="supplement-summary-{{ $period['start']->toDateString() }}-{{ $loop->index }}" class="space-y-2 py-3 last:pb-0">
                        <div class="flex min-w-0 flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                            <div class="min-w-0">
                                <flux:text class="font-medium wrap-anywhere">{{ $product['name'] }}</flux:text>
                                <flux:text size="sm">{{ __(':planned planned recorded · :unplanned unplanned', ['planned' => $counts['recorded'], 'unplanned' => $counts['unplanned']]) }}</flux:text>
                            </div>
                            @include('fitness.supplement-analytics-amounts', ['amounts' => $product['amounts']])
                        </div>
                        @if ($percentage !== null)
                            <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                                <flux:text size="sm">{{ $coverage }}</flux:text>
                                <flux:text size="sm" class="font-medium tabular-nums">{{ __(':value%', ['value' => $percentage]) }}</flux:text>
                            </div>
                            <flux:progress :value="$counts['closedRecorded']" :max="$counts['eligible']" color="emerald"
                                :aria-label="__('Recording consistency for :name', ['name' => $product['name']])"
                                :aria-valuetext="$coverage" class="motion-reduce:[&>div]:transition-none" />
                        @else
                            <flux:text size="sm">{{ __('No eligible slots on closed dates.') }}</flux:text>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</flux:card>
