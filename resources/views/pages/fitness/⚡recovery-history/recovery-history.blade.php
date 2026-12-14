@use('App\Support\DateDisplay')

@php
    $entries = $this->entries;
@endphp

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5">
    @include('fitness.recovery-navigation', ['current' => 'fitness.recovery.history'])

    <flux:card class="min-w-0 space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            @include('fitness.workout-history-date-filters')
        </div>
        <flux:error name="filterInput" />
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
            <flux:text aria-live="polite">{{ __('Check-ins found: :count', ['count' => $entries->total()]) }}</flux:text>
            <flux:button type="button" variant="ghost" size="sm" wire:click="resetFilters" wire:loading.attr="disabled"
                wire:target="filterInput, resetFilters">{{ __('Clear filters') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['pending' => $filtersPending, 'targets' => 'filterInput, resetFilters'])
    </flux:card>

    @if ($entries->isEmpty())
        <flux:card class="space-y-2">
            @if ($filters['from'] !== '' || $filters['to'] !== '' || $entries->total() > 0)
                <flux:text>{{ __('No recovery check-ins match this view.') }}</flux:text>
            @else
                <flux:text>{{ __('No recovery check-ins yet.') }}</flux:text>
                <flux:link :href="route('fitness.recovery')" wire:navigate>{{ __('Log a check-in') }}</flux:link>
            @endif
        </flux:card>
    @else
        <ul aria-label="{{ __('Recovery history') }}"
            class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10">
            @foreach ($entries as $entry)
                @php
                    $date = $entry->recovery_date->toDateString();
                    $dateLabel = DateDisplay::general($entry->recovery_date);
                @endphp
                <li wire:key="recovery-history-{{ $entry->id }}" class="min-w-0 space-y-3 p-4 sm:p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:heading level="2"><time datetime="{{ $date }}">{{ $dateLabel }}</time></flux:heading>
                        <flux:button :href="route('fitness.recovery', ['date' => $date])" size="sm" variant="ghost"
                            :aria-label="__('Open check-in for :date', ['date' => $dateLabel])" class="min-h-10" wire:navigate>
                            {{ __('Open check-in') }}
                        </flux:button>
                    </div>
                    @include('fitness.recovery-entry-values', ['entry' => $entry])
                </li>
            @endforeach
        </ul>
    @endif
    {{ $entries->links() }}
</section>
