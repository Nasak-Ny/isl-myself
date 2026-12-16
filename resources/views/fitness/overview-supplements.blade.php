<flux:card data-fitness-module="supplements" class="flex min-w-0 flex-col gap-3 border-zinc-200/80! dark:border-white/10!">
    <header class="flex min-w-0 items-center gap-2">
        <flux:icon :name="$supplements['link']['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
        <flux:heading :level="$workspace ? '2' : '3'" size="lg">
            {{ $workspace ? __($supplements['link']['name']) : __("Today's supplements") }}
        </flux:heading>
    </header>

    @if ($workspace)
        @include('fitness.overview-supplement-week', ['week' => $supplements])
        <flux:button :href="route('fitness.supplements.analytics')" size="sm" variant="ghost"
            icon-trailing="chevron-right" class="min-h-10 self-start" wire:navigate>{{ __('Supplement analytics') }}</flux:button>
    @else
        @include('fitness.supplement-daily-summary', ['summary' => $supplements, 'compact' => true])
        <flux:button :href="$supplements['link']['url']" size="sm" variant="ghost" icon-trailing="chevron-right" class="min-h-10 self-start" wire:navigate>
            {{ __('Open :domain', ['domain' => __($supplements['link']['name'])]) }}
        </flux:button>
    @endif
</flux:card>
