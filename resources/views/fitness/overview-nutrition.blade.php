@use('App\Support\DateDisplay')

@php
    $day = $nutrition['totals'];
    $comparisons = $nutrition['comparisons'];
@endphp

<flux:card data-fitness-module="nutrition" class="flex min-w-0 flex-col gap-4 border-zinc-200/80! dark:border-white/10!">
    <header class="flex min-w-0 flex-wrap items-center justify-between gap-2">
        <div class="flex min-w-0 items-center gap-2">
            <flux:icon :name="$nutrition['link']['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
            <flux:heading :level="$workspace ? '2' : '3'" size="lg">{{ __("Today's nutrition") }}</flux:heading>
        </div>
        <time datetime="{{ $nutrition['date']->toDateString() }}" class="text-sm text-zinc-600 tabular-nums dark:text-zinc-400">
            {{ DateDisplay::general($nutrition['date']) }}
        </time>
    </header>

    <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
        <flux:text size="sm">{{ trans_choice(':count food entry|:count food entries', $day['count']) }}</flux:text>
        @if ($day['estimated'])
            <flux:badge size="sm" color="amber">{{ __('Includes estimates') }}</flux:badge>
        @endif
    </div>
    @if ($day['count'] === 0)
        <flux:text>{{ __('No food logged for this date.') }}</flux:text>
    @endif
    @if ($day['count'] > 0 || $comparisons !== [])
        @include('fitness.food-diary-totals', [
            'totals' => $day['nutrients'], 'compact' => false, 'comparisons' => $comparisons,
            'showLogged' => $day['count'] > 0, 'columnClasses' => 'gap-y-4',
        ])
    @endif
    @if ($day['count'] > 0 || $comparisons === [])
        <flux:text size="sm">
            @if ($day['count'] > 0){{ __('Logged so far today.') }}@endif
            @if ($comparisons === []){{ __('No targets apply to this date.') }}@endif
        </flux:text>
    @endif

    <div class="flex min-w-0 flex-wrap gap-2">
        @if ($nutrition['canLog'])
            <flux:button :href="route('fitness.nutrition', ['action' => 'log'])" size="sm" variant="filled" icon="plus" class="min-h-10" wire:navigate>
                {{ __('Log food') }}
            </flux:button>
        @endif
        <flux:button :href="$nutrition['link']['url']" size="sm" variant="ghost" icon-trailing="chevron-right" class="min-h-10" wire:navigate>
            {{ __('Food Diary') }}
        </flux:button>
    </div>

    @if ($nutrition['week'] !== null)
        @include('fitness.overview-nutrition-week', ['week' => $nutrition['week']])
    @endif
</flux:card>
