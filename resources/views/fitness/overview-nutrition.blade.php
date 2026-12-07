@use('App\Support\DateDisplay')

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

    @include('fitness.daily-nutrition-totals', ['day' => $nutrition['totals'], 'comparisons' => $nutrition['comparisons'], 'showIntakeNote' => true])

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
