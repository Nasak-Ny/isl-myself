<flux:card data-daily-activity="goals" class="flex min-w-0 flex-col gap-3 p-4!">
    <flux:heading level="3">{{ __($summary['link']['name']) }}</flux:heading>
    @if ($summary['starts'] === [] && $summary['completions'] === [])
        <flux:text>{{ __('No recorded goal starts or completions for this date.') }}</flux:text>
    @else
        @foreach (['starts' => 'Recorded starts', 'completions' => 'Recorded completions'] as $group => $label)
            @if ($summary[$group] !== [])
                <div class="min-w-0 space-y-1">
                    <flux:heading level="4" size="sm">{{ __($label) }}</flux:heading>
                    <ul class="min-w-0 space-y-1 text-sm text-zinc-600 dark:text-zinc-400">
                        @foreach ($summary[$group] as $title)
                            <li class="wrap-anywhere">{{ $title }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endforeach
    @endif
    <flux:button :href="$summary['link']['url']" size="sm" variant="ghost" icon-trailing="chevron-right"
        class="mt-auto min-h-10 self-start" wire:navigate>{{ __('Open :domain', ['domain' => __($summary['link']['name'])]) }}</flux:button>
</flux:card>
