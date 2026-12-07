
@use('App\Models\JournalEntry')
@use('App\Support\DateDisplay')

@php
    $day = $this->day;
    $today = $this->today;
    $entry = $this->entry;
    $previous = $journalDate === JournalEntry::EARLIEST_DATE ? null : min($day->subDay()->toDateString(), $today);
    $next = $journalDate < $today ? $day->addDay()->toDateString() : null;
@endphp

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5"
    x-data="workoutDraftGuard('closeForm', undefined, { inline: true, preserveWhitespace: ['content'] })"
    x-on:livewire:navigate.window="guardNavigation($event)"
    x-on:beforeunload.window="guardUnload($event)"
    x-on:journal-focus.window="$nextTick(() => document.getElementById($event.detail.id)?.focus())">
    <flux:breadcrumbs class="flex-wrap" :aria-label="__('Breadcrumbs')">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Daily Journal') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex min-w-0 flex-wrap items-end justify-between gap-3">
        <div class="min-w-0 space-y-1">
            <flux:heading size="xl" level="1">{{ __('Daily Journal') }}</flux:heading>
            <flux:text>{{ __('Write and review your private journal entries.') }}</flux:text>
        </div>
        <flux:button :href="route('journal.history')" size="sm" icon="clock" class="min-h-10" wire:navigate>{{ __('Journal History') }}</flux:button>
    </header>

    <flux:card class="min-w-0 space-y-4 p-4! sm:p-6!">
        <div class="flex min-w-0 flex-wrap items-center justify-between gap-3">
            <flux:heading level="2" size="lg"><time datetime="{{ $journalDate }}">{{ DateDisplay::general($day) }}</time></flux:heading>
            <div class="flex w-full min-w-0 items-center gap-1.5 sm:w-auto" role="group" aria-label="{{ __('Journal date') }}">
                @if ($previous === null)
                    <flux:button disabled :aria-label="__('Previous day')" variant="ghost" icon="chevron-left" class="min-h-10 shrink-0" />
                @else
                    <flux:button :href="route('journal.index', ['date' => $previous])" :aria-label="__('Previous day')"
                        variant="ghost" icon="chevron-left" class="min-h-10 shrink-0" wire:navigate />
                @endif
                <div class="min-w-0 flex-1 sm:w-40 sm:flex-none">
                    <flux:input type="date" :aria-label="__('Journal date')" :value="$journalDate" :min="JournalEntry::EARLIEST_DATE" :max="$today"
                        x-on:change="if ($el.value && $el.validity.valid) Livewire.navigate(@js(route('journal.index')) + '?date=' + encodeURIComponent($el.value))" />
                </div>
                @if ($next === null)
                    <flux:button disabled :aria-label="__('Next day')" variant="ghost" icon="chevron-right" class="min-h-10 shrink-0" />
                @else
                    <flux:button :href="route('journal.index', ['date' => $next])" :aria-label="__('Next day')"
                        variant="ghost" icon="chevron-right" class="min-h-10 shrink-0" wire:navigate />
                @endif
                @if ($journalDate === $today)
                    <flux:button disabled size="sm" variant="subtle" class="min-h-10 shrink-0">{{ __('Today') }}</flux:button>
                @else
                    <flux:button :href="route('journal.index')" size="sm" variant="subtle" class="min-h-10 shrink-0" wire:navigate>{{ __('Today') }}</flux:button>
                @endif
            </div>
        </div>
        <flux:error name="journalDate" />
        @if ($journalDate > $today && $entry !== null)
            <flux:text size="sm">{{ __('This saved entry is after your current local date.') }}</flux:text>
        @endif
    </flux:card>

    @island('daily-activity')
        @include('pages.journal.daily-activity', ['activity' => $this->dailyActivity, 'date' => $this->day])
    @endisland

    <flux:card id="journal-entry" class="min-w-0 scroll-mt-20 space-y-4 p-4! sm:p-6!">
        @if ($editorBaseline !== null)
            <form wire:submit="saveEntry" data-journal-editor wire:ignore.self x-bind:hidden="confirmation !== null" class="min-w-0 space-y-3">
                @if ($entry === null)
                    <flux:text size="sm">{{ __('No journal entry for this date.') }}</flux:text>
                @endif
                <flux:error name="journal" />
                <flux:textarea id="journal-content" wire:model="journalDraft.content" :label="__('Journal entry')"
                    rows="9" aria-describedby="journal-character-count" class="min-w-0 scroll-mt-20" />
                <div class="flex min-w-0 flex-wrap items-center justify-between gap-3">
                    <flux:text id="journal-character-count" size="sm" class="tabular-nums">
                        <span x-text="Array.from($wire.journalDraft.content ?? '').length">{{ mb_strlen(is_string($journalDraft['content'] ?? null) ? $journalDraft['content'] : '') }}</span>
                        / {{ number_format(JournalEntry::CONTENT_LIMIT) }} {{ __('characters') }}
                    </flux:text>
                    <div class="flex flex-wrap gap-2">
                        <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="closing"
                            wire:loading.attr="disabled" wire:target="saveEntry">{{ __('Cancel') }}</flux:button>
                        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveEntry">{{ __('Save entry') }}</flux:button>
                    </div>
                </div>
            </form>
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-journal-entry'])
        @else
            <flux:heading level="2" size="lg">{{ __('Journal entry') }}</flux:heading>
            @if ($entry === null)
                <flux:text>{{ __('No journal entry for this date.') }}</flux:text>
            @else
                <p data-journal-content class="min-w-0 text-base leading-relaxed wrap-anywhere whitespace-pre-wrap">{{ $entry->content }}</p>
            @endif

            <div class="flex flex-wrap items-center gap-2">
                <flux:button id="journal-edit" size="sm" variant="primary" icon="pencil-square" class="min-h-10"
                    wire:click="editEntry" wire:loading.attr="disabled" wire:target="editEntry">
                    {{ $entry === null ? __('Write an entry') : __('Edit entry') }}
                </flux:button>
                @if ($entry !== null)
                    <flux:button size="sm" variant="ghost" class="min-h-10" wire:click="confirmRemoval({{ $entry->id }})"
                        wire:loading.attr="disabled" wire:target="confirmRemoval">{{ __('Delete entry') }}</flux:button>
                @endif
            </div>
        @endif
    </flux:card>

    @if ($this->recentEntries->isNotEmpty())
        <section class="min-w-0 space-y-2" aria-labelledby="recent-journal-heading">
            <flux:heading id="recent-journal-heading" level="2" size="lg">{{ __('Recent journal entries') }}</flux:heading>
            <flux:card class="min-w-0 p-0!">
                <ul class="min-w-0 divide-y divide-zinc-200 dark:divide-white/10">
                    @foreach ($this->recentEntries as $recent)
                        <li class="min-w-0">
                            <a href="{{ route('journal.index', ['date' => $recent->journal_date->toDateString()]) }}" wire:navigate
                                class="flex min-h-11 min-w-0 items-center gap-3 rounded-lg px-4 py-3 hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-inset dark:hover:bg-white/5">
                                <div class="min-w-0 flex-1 space-y-1">
                                    <time class="block text-sm font-medium tabular-nums" datetime="{{ $recent->journal_date->toDateString() }}">{{ DateDisplay::general($recent->journal_date) }}</time>
                                    <flux:text size="sm" class="wrap-anywhere">{{ $recent->preview() }}</flux:text>
                                </div>
                                <flux:icon.chevron-right class="size-4 shrink-0 text-zinc-500 dark:text-zinc-400" aria-hidden="true" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            </flux:card>
        </section>
    @endif

    @include('pages.journal.remove-entry')
</section>
