<flux:card class="min-w-0 space-y-3 {{ $overview ? 'border-0! bg-transparent! p-0!' : '' }}">
    <header class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
        <flux:heading :level="$overview ? 3 : 2" :size="$overview ? 'base' : 'lg'">{{ $heading }}</flux:heading>
        @if ($done !== null && $total > 0)
            <flux:text size="sm" aria-live="polite">{{ __(':done of :total completed', ['done' => $done, 'total' => $total]) }}</flux:text>
        @endif
    </header>
    @if ($rows === [])
        <flux:text size="sm">{{ $empty }}</flux:text>
    @else
        <ul class="min-w-0 divide-y divide-zinc-200 dark:divide-white/10">
            @foreach ($rows as $row)
                @include('pages.habit-checklist-row')
            @endforeach
        </ul>
        @if (count($rows) < $total)
            <flux:text size="sm">{{ __('Showing :shown of :total in this group', ['shown' => count($rows), 'total' => $total]) }}</flux:text>
        @endif
    @endif
</flux:card>
