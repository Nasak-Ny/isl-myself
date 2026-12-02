@use('App\Models\FitnessPhase')

<flux:card wire:key="phase-{{ $phase->id }}" class="flex min-w-0 flex-col gap-4 border-zinc-200/80! dark:border-white/10!">
    <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
        <div class="flex min-w-0 flex-1 basis-36 flex-col gap-1">
            <flux:heading level="2" size="lg" class="leading-snug font-semibold wrap-anywhere">{{ $phase->title }}</flux:heading>
            <flux:text class="text-zinc-600 dark:text-zinc-400">{{ __(FitnessPhase::TYPES[$phase->type]['label']) }}</flux:text>
        </div>
        <flux:badge size="sm" rounded :color="$phase->isActive() ? 'emerald' : 'zinc'"
            :class="$phase->isActive() ? 'dark:bg-emerald-400/15!' : 'dark:bg-white/10!'">
            {{ $phase->isActive() ? __('Active') : __('Ended') }}
        </flux:badge>
    </div>

    @include('fitness.phase-dates')

    @if ($phase->isActive() && $phase->notes !== null)
        <flux:text class="leading-relaxed wrap-anywhere whitespace-pre-wrap">{{ $phase->notes }}</flux:text>
    @endif

    <div class="mt-auto flex items-start justify-between gap-2 border-t border-zinc-100 pt-3 dark:border-white/10">
        @if ($phase->isActive())
            <div class="flex min-w-0 flex-wrap items-center gap-1">
                <flux:button wire:click="editPhase({{ $phase->id }})" variant="ghost" size="sm" icon="pencil-square">{{ __('Edit phase') }}</flux:button>
                <flux:button wire:click="manageGoals({{ $phase->id }})" variant="ghost" size="sm" icon="link">{{ __('Manage goals') }}</flux:button>
            </div>
            <flux:dropdown align="end" class="shrink-0">
                <flux:button type="button" variant="ghost" size="sm" icon="ellipsis-horizontal" square :aria-label="__('More phase actions')" />
                <flux:menu>
                    <flux:menu.item wire:click="confirmEnd({{ $phase->id }})">{{ __('End phase') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        @else
            <flux:button wire:click="showPhase({{ $phase->id }})" variant="ghost" size="sm" icon="chevron-right">{{ __('View details') }}</flux:button>
        @endif
    </div>
</flux:card>
