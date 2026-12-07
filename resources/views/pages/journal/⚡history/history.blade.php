
@use('App\Models\JournalEntry')
@use('App\Support\DateDisplay')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5">
    <flux:breadcrumbs class="flex-wrap" :aria-label="__('Breadcrumbs')">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('journal.index')" wire:navigate>{{ __('Daily Journal') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Journal History') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl" level="1">{{ __('Journal History') }}</flux:heading>
        <flux:button :href="route('journal.index')" size="sm" icon="pencil-square" class="min-h-10" wire:navigate>{{ __('Daily Journal') }}</flux:button>
    </header>

    <flux:card class="min-w-0 space-y-3 p-4! sm:p-6!">
        <flux:input type="search" icon="magnifying-glass" wire:model.live.debounce.400ms="filterInput.search"
            :label="__('Search journal entries')" maxlength="120" />
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            <flux:input type="date" wire:model.live.change="filterInput.from" :label="__('From date')" :min="JournalEntry::EARLIEST_DATE" />
            <flux:input type="date" wire:model.live.change="filterInput.to" :label="__('To date')" :min="JournalEntry::EARLIEST_DATE" />
        </div>
        <flux:error name="filterInput" />
        <div class="flex flex-wrap items-center justify-between gap-2">
            @include('fitness.filter-feedback', ['targets' => 'filterInput,resetFilters,nextPage,previousPage,gotoPage', 'pending' => $filtersPending])
            <flux:button size="sm" variant="ghost" class="min-h-10" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
        </div>
    </flux:card>

    <div id="journal-history-results" class="min-w-0 space-y-3">
        @forelse ($this->entries as $entry)
            <flux:card data-journal-result wire:key="journal-entry-{{ $entry->id }}" class="min-w-0 space-y-2 p-4! sm:p-5!">
                <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
                    <flux:heading level="2"><time datetime="{{ $entry->journal_date->toDateString() }}">{{ DateDisplay::general($entry->journal_date) }}</time></flux:heading>
                    <div class="flex flex-wrap items-center gap-1">
                        <flux:button :href="route('journal.index', ['date' => $entry->journal_date->toDateString()])"
                            size="sm" variant="ghost" class="min-h-10" wire:navigate>{{ __('Open entry') }}</flux:button>
                        <flux:button :href="route('journal.index', ['date' => $entry->journal_date->toDateString(), 'edit' => 1])"
                            size="sm" variant="ghost" class="min-h-10" wire:navigate>{{ __('Edit entry') }}</flux:button>
                        <flux:dropdown align="end">
                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" class="min-h-10"
                                :aria-label="__('Actions for :item', ['item' => DateDisplay::general($entry->journal_date)])" />
                            <flux:menu>
                                <flux:menu.item icon="trash" variant="danger" wire:click="confirmRemoval({{ $entry->id }})">{{ __('Delete entry') }}</flux:menu.item>
                            </flux:menu>
                        </flux:dropdown>
                    </div>
                </div>
                <flux:text class="wrap-anywhere">{{ $entry->preview() }}</flux:text>
            </flux:card>
        @empty
            <flux:card class="min-w-0 space-y-2">
                @if ($filters['search'] === '' && $filters['from'] === '' && $filters['to'] === '')
                    <flux:heading level="2">{{ __('No journal entries yet') }}</flux:heading>
                    <flux:link :href="route('journal.index')" wire:navigate>{{ __('Write an entry') }}</flux:link>
                @else
                    <flux:heading level="2">{{ __('No matching journal entries') }}</flux:heading>
                    <flux:text>{{ __('Adjust your search or dates to see more entries.') }}</flux:text>
                @endif
            </flux:card>
        @endforelse
        {{ $this->entries->links(data: ['scrollTo' => '#journal-history-results']) }}
    </div>

    @include('pages.journal.remove-entry')
</section>
