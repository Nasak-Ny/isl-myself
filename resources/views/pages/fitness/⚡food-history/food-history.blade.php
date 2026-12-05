@use('App\Models\FoodDiaryEntry')
@use('App\Support\DateDisplay')
@use('App\Support\FoodCatalog')
@use('App\Support\FoodHistory')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5"
    x-data="workoutDraftGuard('closeForm', ['quantity'])" x-on:close.capture="handleEditorClose($event)"
    x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.nutrition')" wire:navigate>{{ __('Food Diary') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Food History') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>
    <flux:heading level="1" size="xl">{{ __('Food History') }}</flux:heading>

    <flux:card class="min-w-0 space-y-3 p-4! sm:p-5!">
        <flux:input wire:model.live.debounce.400ms="filterInput.search" type="search" icon="magnifying-glass"
            :label="__('Search foods and brands')" maxlength="120" />
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            @include('fitness.workout-history-date-filters')
        </div>
        <details wire:ignore.self @if ($filters['meal'] !== '' || $filters['category'] !== '' || $filters['estimate'] !== '') open @endif>
            <summary class="w-fit min-h-10 cursor-pointer rounded-md py-2 text-sm font-medium focus-visible:outline-2 focus-visible:outline-accent">{{ __('More filters') }}</summary>
            <div class="grid min-w-0 items-start gap-3 sm:grid-cols-3">
                <flux:select wire:model.live.change="filterInput.meal" :label="__('Meal')">
                    <flux:select.option value="">{{ __('All meals') }}</flux:select.option>
                    @foreach (FoodDiaryEntry::MEALS as $meal => $label)
                        <flux:select.option :value="$meal">{{ __($label) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live.change="filterInput.category" :label="__('Category')">
                    <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
                    @foreach (FoodCatalog::CATEGORIES as $category => $label)
                        <flux:select.option :value="$category">{{ __($label) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live.change="filterInput.estimate" :label="__('Estimate status')">
                    <flux:select.option value="">{{ __('Any estimate status') }}</flux:select.option>
                    @foreach (FoodHistory::ESTIMATES as $estimate => $label)
                        <flux:select.option :value="$estimate">{{ __($label) }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </details>
        <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
            <flux:text role="status">{{ trans_choice(':count entry|:count entries', $this->entries->total()) }}</flux:text>
            <flux:button size="sm" variant="ghost" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['targets' => 'filterInput,resetFilters,gotoPage,nextPage,previousPage', 'pending' => $filtersPending])
    </flux:card>

    <div class="min-w-0 space-y-3">
        @forelse ($this->entries->getCollection()->groupBy(fn ($entry) => $entry->diary_date->toDateString()) as $date => $group)
            @php($formattedDate = DateDisplay::general($group->first()->diary_date))
            <flux:card wire:key="diary-history-day-{{ $date }}" data-history-date="{{ $date }}" class="min-w-0 p-4! sm:p-5!">
                <header class="flex min-w-0 flex-wrap items-center justify-between gap-2 border-b border-zinc-200 pb-2 dark:border-white/10">
                    <flux:heading level="2"><time datetime="{{ $date }}">{{ $formattedDate }}</time></flux:heading>
                    <flux:button size="sm" variant="ghost" icon-trailing="chevron-right" wire:navigate
                        :href="route('fitness.nutrition', ['date' => $date])" :aria-label="__('Open diary for :date', ['date' => $formattedDate])">
                        {{ __('Open diary') }}
                    </flux:button>
                </header>
                <ul class="min-w-0 divide-y divide-zinc-200 dark:divide-white/10">
                    @foreach ($group as $entry)
                        @include('fitness.food-diary-row', ['entry' => $entry, 'history' => true])
                    @endforeach
                </ul>
            </flux:card>
        @empty
            <flux:card class="space-y-2">
                <flux:heading level="2">{{ __('No matching diary entries') }}</flux:heading>
                <flux:text>
                    {{ $filters === FoodHistory::FILTERS ? __('Foods you log in the diary will appear here.') : __('Try changing or clearing the filters.') }}
                </flux:text>
            </flux:card>
        @endforelse
        {{ $this->entries->links() }}
    </div>

    <flux:modal name="food-history-details" wire:close="closeDetails" class="w-[calc(100%-2rem)] min-w-0 max-w-2xl p-4 sm:p-6"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'history-entry-heading')">
        @if ($detailsId !== null)
            @if ($this->details !== null)
                @include('fitness.food-history-details', ['entry' => $this->details])
            @else
                <flux:heading level="2" id="history-entry-heading">{{ __('This entry is no longer available.') }}</flux:heading>
            @endif
        @endif
    </flux:modal>

    @include('fitness.food-diary-modals', ['allowsDateCorrection' => true, 'choosingFood' => false])
</section>
