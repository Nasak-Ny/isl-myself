@props(['food', 'size' => 'thumbnail', 'category' => null])

@php
    $url = $food?->imageUrl();
    [$pixels, $dimensions, $iconSize] = match ($size) {
        'detail' => [192, 'size-40 sm:size-48', 'size-10'],
        'compact' => [40, 'size-10', 'size-5'],
        default => [72, 'size-14 sm:size-[4.5rem]', 'size-6'],
    };
    $icon = match ($category ?? $food?->category) {
        'grains_starches' => 'square-3-stack-3d',
        'meat_poultry' => 'fire',
        'fish_seafood' => 'globe-alt',
        'eggs' => 'circle-stack',
        'dairy', 'beverages' => 'beaker',
        'vegetables', 'fruits' => 'sun',
        'legumes_nuts_seeds' => 'cube',
        'oils_fats' => 'eye-dropper',
        'snacks_sweets' => 'cake',
        'mixed_meals' => 'squares-2x2',
        'supplements' => 'scale',
        default => 'shopping-bag',
    };
@endphp

<div {{ $attributes->class([
    'shrink-0 overflow-hidden rounded-xl border border-zinc-200 bg-zinc-100 text-zinc-500 dark:border-white/10 dark:bg-white/5 dark:text-zinc-400',
    $dimensions,
]) }} data-food-image="{{ $size }}" @if ($url !== null) x-data="{ imageFailed: false }" @endif>
    @if ($url !== null)
        <img src="{{ $url }}" alt="{{ $size === 'detail' ? __('Illustration of :food', ['food' => $food->displayName(app()->getLocale())]) : '' }}"
            width="{{ $pixels }}" height="{{ $pixels }}" loading="{{ $size === 'detail' ? 'eager' : 'lazy' }}"
            decoding="async" class="size-full object-cover" x-show="!imageFailed" x-on:error="imageFailed = true" />
    @endif
    <span class="flex size-full items-center justify-center" aria-hidden="true"
        @if ($url !== null) x-show="imageFailed" x-cloak @endif>
        <flux:icon :name="$icon" :class="$iconSize" />
    </span>
</div>
