<div x-data="{ missing: false }" class="grid w-full place-items-center overflow-hidden rounded-lg bg-zinc-100 dark:bg-zinc-800">
    <img x-show="!missing" x-on:error="missing = true"
        x-init="$nextTick(() => { if ($el.complete && !$el.naturalWidth) missing = true })"
        src="{{ route('fitness.body-progress.photos.show', [$photo->id, $variant], false) }}"
        alt="{{ $alt }}" width="{{ $photo->{$variant.'_width'} }}" height="{{ $photo->{$variant.'_height'} }}"
        @if ($variant === 'thumbnail') loading="lazy" @endif decoding="async"
        @class(['h-auto w-auto max-w-full object-contain', 'max-h-56' => $variant === 'thumbnail', 'max-h-[65dvh]' => $variant === 'image']) />
    <span x-cloak x-show="missing" role="status" class="px-3 py-5 text-center text-sm text-zinc-600 dark:text-zinc-300">{{ __('Photo file unavailable.') }}</span>
</div>
