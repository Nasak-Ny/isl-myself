<flux:card data-daily-activity="nutrition" class="flex min-w-0 flex-col gap-3 p-4!">
    <flux:heading level="3">{{ __('Nutrition') }}</flux:heading>
    @include('fitness.daily-nutrition-totals', ['day' => $summary['totals'], 'comparisons' => $summary['comparisons']])
    <flux:button :href="route($summary['link']['route'], ['date' => $date->toDateString()])" size="sm" variant="ghost"
        icon-trailing="chevron-right" class="mt-auto min-h-10 self-start" wire:navigate>{{ __('Food Diary') }}</flux:button>
</flux:card>
