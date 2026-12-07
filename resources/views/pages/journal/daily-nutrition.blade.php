<flux:card data-daily-activity="nutrition" class="min-w-0 space-y-3 p-4!">
    <flux:heading level="3">{{ __('Nutrition') }}</flux:heading>
    @include('fitness.daily-nutrition-totals', ['day' => $summary['totals'], 'comparisons' => $summary['comparisons']])
    <flux:button :href="route($summary['link']['route'], ['date' => $date->toDateString()])" size="sm" variant="ghost"
        icon-trailing="chevron-right" class="min-h-10" wire:navigate>{{ __('Food Diary') }}</flux:button>
</flux:card>
