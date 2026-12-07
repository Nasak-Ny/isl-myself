<flux:card data-daily-journal-card class="flex min-w-0 flex-col gap-3 border-zinc-200/80! dark:border-white/10!">
    <div class="flex min-w-0 items-center gap-2">
        <flux:icon :name="$journal['link']['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
        <flux:heading level="2" size="lg">{{ __($journal['link']['name']) }}</flux:heading>
    </div>
    <flux:text>{{ $journal['saved'] ? __("Today's journal entry is saved.") : __('No journal entry for today.') }}</flux:text>
    <div class="flex min-w-0 flex-wrap gap-2">
        <flux:button :href="$journal['link']['url'].($journal['saved'] ? '#journal-entry' : '#journal-content')" size="sm"
            class="min-h-10" wire:navigate>{{ $journal['saved'] ? __('Open journal') : __('Write journal') }}</flux:button>
        <flux:button :href="$journal['link']['url'].'#daily-activity'" size="sm" variant="ghost"
            class="min-h-10" wire:navigate>{{ __("Today's activity") }}</flux:button>
    </div>
</flux:card>
