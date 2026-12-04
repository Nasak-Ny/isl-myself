@use('App\Support\FoodCatalog')

<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-6"
    x-data="workoutDraftGuard('closeForm', ['reference_amount', 'calories_kcal', 'protein_g', 'carbohydrates_g', 'fat_g'])"
    x-on:close.capture="handleEditorClose($event)" x-on:livewire:navigate.window="guardNavigation($event)"
    x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Dashboard') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Food Library') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-start justify-between gap-4">
        <flux:heading level="1" size="xl">{{ __('Food Library') }}</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="newFood">{{ __('New food') }}</flux:button>
    </header>

    <flux:card class="space-y-3">
        <div role="group" aria-label="{{ __('Filters') }}" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr]">
            <flux:input wire:model.live.debounce.400ms="filterInput.search" type="search" icon="magnifying-glass"
                :label="__('Search foods and brands')" maxlength="120" class="sm:col-span-2 lg:col-span-1" />
            <flux:select wire:model.live.change="filterInput.category" :label="__('Category')">
                <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
                @foreach (FoodCatalog::CATEGORIES as $key => $label)
                    <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live.change="filterInput.source" :label="__('Catalog')">
                @foreach ($this::SOURCES as $key => $label)
                    <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
            <flux:text role="status">{{ trans_choice(':count food|:count foods', $this->results->total()) }}</flux:text>
            <flux:button size="sm" variant="ghost" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['targets' => 'filterInput,resetFilters,gotoPage,nextPage,previousPage', 'pending' => $filtersPending])
    </flux:card>

    <div class="grid min-w-0 gap-3 md:grid-cols-2">
        @forelse ($this->results as $food)
            @php($name = $food->displayName(app()->getLocale()))
            <flux:card wire:key="food-{{ $food->id }}" data-food-id="{{ $food->id }}" class="flex min-w-0 flex-col gap-3 p-4!">
                <header class="flex min-w-0 items-start justify-between gap-2">
                    <div class="flex min-w-0 flex-1 items-center gap-3">
                        <x-food-image :$food />
                        <div class="min-w-0 space-y-1">
                            <flux:heading level="2" class="wrap-anywhere">{{ $name }}</flux:heading>
                            <flux:text size="sm" class="wrap-anywhere">
                                {{ __(FoodCatalog::CATEGORIES[$food->category]) }} @if (filled($food->brand)) · {{ $food->brand }} @endif
                            </flux:text>
                        </div>
                    </div>
                    <flux:dropdown align="end">
                        <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" :aria-label="__('Actions for :item', ['item' => $name])" />
                        <flux:menu>
                            @if (! $food->isShared() && $food->archived_at === null)
                                <flux:menu.item icon="pencil-square" wire:click="editFood({{ $food->id }})">{{ __('Edit food') }}</flux:menu.item>
                            @endif
                            <flux:menu.item icon="document-duplicate" wire:click="duplicateFood({{ $food->id }})"
                                wire:loading.attr="disabled" wire:target="duplicateFood">{{ __('Duplicate food') }}</flux:menu.item>
                            @if (! $food->isShared())
                                @if ($food->archived_at === null)
                                    <flux:menu.item icon="archive-box" wire:click="confirmArchive({{ $food->id }})">{{ __('Archive food') }}</flux:menu.item>
                                @else
                                    <flux:menu.item icon="arrow-uturn-left" wire:click="restoreFood({{ $food->id }})"
                                        wire:loading.attr="disabled" wire:target="restoreFood">{{ __('Restore food') }}</flux:menu.item>
                                @endif
                            @endif
                        </flux:menu>
                    </flux:dropdown>
                </header>
                <div class="flex flex-wrap gap-1.5">
                    <flux:badge size="sm" :color="$food->isShared() ? 'emerald' : 'zinc'">{{ $food->isShared() ? __('Shared food') : __('Personal food') }}</flux:badge>
                    @if ($food->is_estimated)
                        <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
                    @endif
                    @if ($food->archived_at !== null)
                        <flux:badge size="sm">{{ __('Archived') }}</flux:badge>
                    @endif
                </div>
                <div class="space-y-2 border-t border-zinc-200 pt-3 dark:border-white/10">
                    @include('fitness.food-nutrients', ['food' => $food])
                </div>
                <flux:button variant="ghost" class="mt-auto self-start" size="sm" icon-trailing="chevron-right"
                    :aria-label="__('View details for :food', ['food' => $name])" wire:click="showDetails({{ $food->id }})">{{ __('View details') }}</flux:button>
            </flux:card>
        @empty
            <flux:card class="space-y-2 md:col-span-2">
                <flux:heading level="2">{{ __('No foods found') }}</flux:heading>
                <flux:text>{{ __('Try another search, clear the filters, or add a personal food.') }}</flux:text>
            </flux:card>
        @endforelse
    </div>
    {{ $this->results->links() }}

    <flux:modal name="food-form" :dismissible="false" :escapable="false" :closable="false" data-food-form
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'food-form-heading')"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-2xl p-4 sm:p-6">
        @if ($editorBaseline !== null)
            @include('fitness.food-form')
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-food-form'])
        @endif
    </flux:modal>

    <flux:modal name="food-details" wire:close="closeDetails" class="w-[calc(100%-2rem)] min-w-0 max-w-lg"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'food-details-heading')">
        @if ($this->selectedFood !== null)
            @php($food = $this->selectedFood)
            <div class="min-w-0 space-y-4">
                <div class="flex min-w-0 flex-col gap-4 sm:flex-row-reverse sm:items-start">
                    <div class="min-w-0 flex-1 space-y-2">
                        <flux:heading id="food-details-heading" level="2" size="lg" class="wrap-anywhere">{{ $food->displayName(app()->getLocale()) }}</flux:heading>
                        <flux:text class="wrap-anywhere">{{ __(FoodCatalog::CATEGORIES[$food->category]) }} @if (filled($food->brand)) · {{ $food->brand }} @endif</flux:text>
                        @if (filled($food->description))
                            <flux:text class="wrap-anywhere whitespace-pre-line">{{ $food->description }}</flux:text>
                        @endif
                    </div>
                    <x-food-image :$food size="detail" class="self-center sm:self-start" />
                </div>
                @include('fitness.food-nutrients', ['food' => $food])
                <div class="space-y-2 border-t border-zinc-200 pt-3 dark:border-white/10">
                    <flux:heading level="3">{{ __('Nutrition source') }}</flux:heading>
                    <flux:text size="sm" class="wrap-anywhere">{{ __(FoodCatalog::SOURCES[$food->source_type]) }}</flux:text>
                    @if (filled($food->source_reference))
                        <flux:text class="wrap-anywhere">{{ $food->source_reference }}</flux:text>
                    @endif
                    @if ($food->hasModifiedNutrition())
                        <flux:text>{{ __('These personal values differ from the original nutrition reference.') }}</flux:text>
                    @endif
                    @if ($food->source_snapshot !== null && ($food->source_snapshot['type'] !== $food->source_type || $food->source_snapshot['reference'] !== $food->source_reference))
                        <flux:text class="wrap-anywhere">{{ __('Original source') }} · {{ __(FoodCatalog::SOURCES[$food->source_snapshot['type']]) }} @if (filled($food->source_snapshot['reference'])) · {{ $food->source_snapshot['reference'] }} @endif</flux:text>
                    @endif
                    @if ($food->is_estimated)
                        <flux:text size="sm">{{ __('Estimated values may vary by product or preparation.') }}</flux:text>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    <flux:button :href="route('fitness.foods.servings', $food)" icon-trailing="chevron-right" wire:navigate>
                        {{ __('Servings and nutrition') }}
                    </flux:button>
                    <flux:modal.close>
                        <flux:button>{{ __('Close') }}</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        @endif
    </flux:modal>

    <flux:modal name="archive-food" wire:close="closeArchive" class="w-[calc(100%-2rem)] min-w-0 max-w-lg"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'food-archive-heading')">
        @if ($pendingArchive !== null)
            <div class="space-y-4">
                <flux:heading id="food-archive-heading" level="2" size="lg">{{ __('Archive food?') }}</flux:heading>
                <flux:text class="wrap-anywhere">{{ __('Archive :food? You can restore it later.', ['food' => $pendingArchive['name']]) }}</flux:text>
                <flux:error name="food" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="danger" wire:click="archiveFood" wire:loading.attr="disabled" wire:target="archiveFood">{{ __('Archive food') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
