@use('App\Support\FoodCatalog')

<dd class="mt-1 min-w-0 space-y-1 text-sm text-zinc-600 wrap-anywhere dark:text-zinc-400" data-nutrition-target="{{ $key }}">
    <p>{{ __('Target :amount', ['amount' => FoodCatalog::quantityLabel($comparison['target'], $unit)]) }}</p>
    @if ($comparison['progress'] !== null)
        @php($progress = $comparison['progress'])
        @php($percentage = __(':value% of target', ['value' => $progress['percentage']]))
        <progress max="100" value="{{ $progress['bar'] }}"
            aria-label="{{ __($label) }}" aria-valuetext="{{ $percentage }}"
            @class([
                'block h-1.5 w-full appearance-none overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700',
                '[&::-webkit-progress-bar]:bg-transparent [&::-webkit-progress-value]:rounded-full [&::-moz-progress-bar]:rounded-full',
                '[&::-webkit-progress-value]:bg-emerald-700 [&::-moz-progress-bar]:bg-emerald-700 dark:[&::-webkit-progress-value]:bg-emerald-500 dark:[&::-moz-progress-bar]:bg-emerald-500' => $key === 'calories_kcal',
                '[&::-webkit-progress-value]:bg-zinc-500 [&::-moz-progress-bar]:bg-zinc-500 dark:[&::-webkit-progress-value]:bg-zinc-400 dark:[&::-moz-progress-bar]:bg-zinc-400' => $key !== 'calories_kcal',
            ])></progress>
        <p class="text-xs tabular-nums">
            <span class="block">{{ $percentage }}</span>
            {{ __($progress['above'] ? ':amount above target' : ':amount remaining', ['amount' => FoodCatalog::quantityLabel($progress['difference'], $unit)]) }}
        </p>
    @endif
</dd>
