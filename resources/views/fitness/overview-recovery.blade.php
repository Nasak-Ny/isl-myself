<flux:card data-fitness-module="recovery" class="@container flex min-w-0 flex-col gap-3 border-zinc-200/80! dark:border-white/10!">
    <header class="flex min-w-0 items-center gap-2">
        <flux:icon :name="$recovery['link']['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
        <flux:heading :level="$workspace ? '2' : '3'" size="lg">
            {{ $workspace ? __($recovery['link']['name']) : __("Today's recovery") }}
        </flux:heading>
    </header>

    @if ($recovery['week'] === null)
        @include('fitness.recovery-daily-summary')
    @else
        @include('fitness.overview-recovery-week', ['week' => $recovery['week']])
    @endif
</flux:card>
