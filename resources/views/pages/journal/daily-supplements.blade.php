<flux:card data-daily-activity="supplements" class="flex min-w-0 flex-col gap-3 p-4!">
    <flux:heading level="3">{{ __($summary['link']['name']) }}</flux:heading>
    @include('fitness.supplement-daily-summary', ['compact' => false])
    <flux:button :href="route('fitness.supplements.history')" size="sm" variant="ghost" icon-trailing="chevron-right"
        class="mt-auto min-h-10 self-start" wire:navigate>{{ __('Supplement history') }}</flux:button>
</flux:card>
