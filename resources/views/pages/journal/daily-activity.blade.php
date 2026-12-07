@use('App\Support\DateDisplay')

<section id="daily-activity" aria-labelledby="daily-activity-heading" class="min-w-0 scroll-mt-20 space-y-3">
    <header class="flex flex-wrap items-baseline justify-between gap-2">
        <flux:heading id="daily-activity-heading" level="2" size="lg">{{ __('Daily Activity') }}</flux:heading>
        <time datetime="{{ $date->toDateString() }}" class="text-sm text-zinc-600 tabular-nums dark:text-zinc-400">{{ DateDisplay::general($date) }}</time>
    </header>

    @if (array_filter($activity) === [])
        <flux:card class="min-w-0 p-4!">
            <flux:text>{{ __('No activity modules are visible.') }}</flux:text>
        </flux:card>
    @else
        <div class="grid min-w-0 items-stretch gap-3 md:grid-cols-2">
            @foreach ($activity as $module => $summary)
                @if ($summary !== null)
                    @include('pages.journal.daily-'.$module, ['summary' => $summary])
                @endif
            @endforeach
        </div>
    @endif
</section>
