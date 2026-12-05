@use('App\Support\DateDisplay')

<svg viewBox="0 0 528 270" class="mx-auto block w-full max-w-3xl text-zinc-600 dark:text-zinc-300" role="img"
    aria-labelledby="{{ $chartId }}-title {{ $chartId }}-description">
    <title id="{{ $chartId }}-title">{{ $chartLabel }}</title>
    <desc id="{{ $chartId }}-description">{{ $chartDescription }}</desc>
    <text x="78" y="21" fill="currentColor" font-size="18">{{ $unit }}</text>
    @foreach ($chart['values'] as $tick)
        <g wire:key="{{ $chartId }}-y-{{ $loop->index }}">
            <line x1="78" x2="502" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}" class="stroke-zinc-200 dark:stroke-zinc-700" />
            <text x="71" y="{{ $tick['y'] + 6 }}" text-anchor="end" fill="currentColor" font-size="17">{{ $tick['label'] }}</text>
        </g>
    @endforeach
    @foreach ($chart['dates'] as $tick)
        <g wire:key="{{ $chartId }}-x-{{ $loop->index }}">
            <line x1="{{ $tick['x'] }}" x2="{{ $tick['x'] }}" y1="32" y2="222" class="stroke-zinc-200 dark:stroke-zinc-700" />
            <text x="{{ $tick['x'] }}" y="251" text-anchor="{{ $tick['anchor'] }}" fill="currentColor" font-size="18">{{ DateDisplay::general($tick['date']) }}</text>
        </g>
    @endforeach
    @foreach (($chart['thresholds'] ?? []) as $threshold)
        <g wire:key="{{ $chartId }}-target-{{ $loop->index }}" class="stroke-amber-700 dark:stroke-amber-300">
            <title>{{ $threshold['label'] }}</title>
            @if ($threshold['revision'])
                <line x1="{{ $threshold['x'] }}" x2="{{ $threshold['x'] }}" y1="32" y2="222" stroke-dasharray="2 5" opacity=".55" />
            @endif
            @if ($threshold['upper'] !== null)
                <rect x="{{ $threshold['x'] }}" y="{{ $threshold['upper'] }}"
                    width="{{ $threshold['until'] - $threshold['x'] }}" height="{{ $threshold['lower'] - $threshold['upper'] }}"
                    class="fill-amber-200/35 stroke-none dark:fill-amber-300/15" />
                <line x1="{{ $threshold['x'] }}" x2="{{ $threshold['until'] }}" y1="{{ $threshold['upper'] }}" y2="{{ $threshold['upper'] }}" stroke-width="1.5" stroke-dasharray="5 4" />
            @endif
            <line x1="{{ $threshold['x'] }}" x2="{{ $threshold['until'] }}" y1="{{ $threshold['lower'] }}" y2="{{ $threshold['lower'] }}" stroke-width="1.5" stroke-dasharray="5 4" />
        </g>
    @endforeach
    @foreach ($pointSequences ?? [$chart['points']] as $sequence)
        @if (count($sequence) > 1)
            <polyline wire:key="{{ $chartId }}-line-{{ $loop->index }}" points="{{ implode(' ', array_map(fn ($point) => $point['x'].','.$point['y'], $sequence)) }}"
                class="fill-none stroke-emerald-700 dark:stroke-emerald-300" stroke-width="2.25" />
        @endif
    @endforeach
    @foreach ($chart['points'] as $point)
        <circle wire:key="{{ $chartId }}-reading-{{ $pointKeys[$loop->index] ?? $point['date']->toDateString() }}" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="4"
            class="fill-emerald-700 stroke-white dark:fill-emerald-300 dark:stroke-zinc-900" stroke-width="1.5">
            <title>{{ filled($pointNames[$loop->index] ?? null) ? $pointNames[$loop->index].' · ' : '' }}{{ DateDisplay::general($point['date']) }} · {{ $point['value'] }} {{ $unit }}</title>
        </circle>
    @endforeach
</svg>
