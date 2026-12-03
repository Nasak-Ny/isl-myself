<span wire:sort:handle aria-hidden="true" {{ $attributes->class('flex size-11 shrink-0 cursor-grab touch-none select-none items-center justify-center rounded-lg text-zinc-500 hover:bg-zinc-100 active:cursor-grabbing dark:text-zinc-400 dark:hover:bg-white/10') }}>
    <svg viewBox="0 0 16 16" class="size-4" fill="currentColor">
        @foreach ([3, 8, 13] as $center)
            <circle cx="5.5" cy="{{ $center }}" r="1.25" />
            <circle cx="10.5" cy="{{ $center }}" r="1.25" />
        @endforeach
    </svg>
</span>
