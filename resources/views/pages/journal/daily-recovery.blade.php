<flux:card data-daily-activity="recovery" class="flex min-w-0 flex-col gap-3 p-4!">
    <flux:heading level="3">{{ __($summary['link']['name']) }}</flux:heading>
    @include('fitness.recovery-daily-summary', ['recovery' => $summary])
</flux:card>
