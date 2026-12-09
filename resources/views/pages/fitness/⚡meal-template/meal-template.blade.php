
@use('App\Support\FoodCatalog')
@use('App\Support\FoodDiaryTotals')

@php
    $template = $this->template;
    $archived = $template->archived_at !== null;
    $stale = $template->revision !== $revision;
    $canEdit = !$archived && !$stale;
    $canSort = $canEdit && $template->items->count() > 1;
@endphp

<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6" x-data="workoutDraftGuard('closeForm', ['draft.quantity'])"
    x-on:close.capture="handleEditorClose($event)" x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.nutrition')" wire:navigate>{{ __('Food Diary') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.nutrition.templates')" wire:navigate>{{ __('Meal Templates') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page" class="wrap-anywhere">{{ $template->name }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 flex-wrap items-center gap-2">
            <flux:heading level="1" size="xl" class="wrap-anywhere">{{ $template->name }}</flux:heading>
            @if ($archived)
                <flux:badge size="sm">{{ __('Archived') }}</flux:badge>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($canEdit)
                <flux:button variant="ghost" wire:click="editName">{{ __('Edit name') }}</flux:button>
                <flux:button variant="primary" icon="plus" wire:click="addItem">{{ __('Add food') }}</flux:button>
            @elseif ($archived && !$stale)
                <flux:button variant="primary" wire:click="restore">{{ __('Restore template') }}</flux:button>
            @endif
            @unless ($stale)
                <flux:dropdown align="end">
                    <flux:button variant="ghost" square icon="ellipsis-horizontal" :aria-label="__('Template actions')" />
                    <flux:menu>
                        <flux:menu.item wire:click="duplicate">{{ __('Duplicate template') }}</flux:menu.item>
                        @unless ($archived)
                            <flux:menu.item wire:click="archive" wire:confirm="{{ __('Archive this meal template?') }}">{{ __('Archive template') }}</flux:menu.item>
                        @endunless
                    </flux:menu>
                </flux:dropdown>
            @endunless
        </div>
    </header>

    @if ($stale)
        <div role="status" class="flex flex-wrap items-center gap-2">
            <flux:text>{{ __('This template changed elsewhere. Reload it before saving.') }}</flux:text>
            <flux:button size="sm" x-on:click="requestDiscard('reloadTemplate')">{{ __('Reload template') }}</flux:button>
        </div>
    @endif
    <flux:error name="template" />

    @if ($this->totals['count'] > 0)
        <flux:card class="space-y-3">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading level="2">{{ __('Template nutrition') }}</flux:heading>
                @if ($this->totals['estimated'])
                    <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
                @endif
            </div>
            @include('fitness.food-diary-totals', ['totals' => $this->totals['nutrients'], 'compact' => false])
        </flux:card>
    @endif

    <section aria-label="{{ __('Template foods') }}" x-data="workoutOrdering('reloadTemplate')"
        x-on:online.window="reconcileOrder()" x-bind:data-ordering-blocked="orderingBlocked() ? '' : null">
        <p role="status" class="sr-only" x-text="reorderBusy ? @js(__('Saving food order…')) : ''"></p>
        <div role="alert" x-cloak x-show="reorderInterrupted" class="mb-3 flex flex-wrap items-center gap-2">
            <flux:text x-show="recoveryNeeded">{{ __('The order could not be confirmed. Reload the template to check the saved order.') }}</flux:text>
            <flux:text x-show="!recoveryNeeded">{{ __('The order update was interrupted. The saved order is shown.') }}</flux:text>
            <flux:button type="button" size="sm" x-show="recoveryNeeded" x-bind:disabled="reconcilingOrder"
                x-on:click="requestDiscard('reloadTemplate')">{{ __('Reload template') }}</flux:button>
        </div>

        <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10"
            data-workout-sort x-bind:aria-busy="reorderBusy"
            @if ($canSort) wire:sort.ghost="sortItem" wire:sort:config="sortOptions('[data-meal-item-grip]')" @endif>
            @forelse ($template->items as $item)
                @php($sourceState = $item->sourceState())
                <li wire:key="meal-template-item-{{ $item->id }}" wire:sort:item="{{ $item->id }}" data-sort-position="{{ $item->position }}"
                    class="flex min-w-0 items-start gap-2 rounded-xl p-3 sm:gap-3 sm:p-4">
                    @if ($canSort)
                        <x-workout-sort-handle data-meal-item-grip />
                    @endif
                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading level="3" class="wrap-anywhere">{{ $item->displayName(app()->getLocale()) }}</flux:heading>
                            @if ($sourceState !== 'current')
                                <flux:badge size="sm" color="amber">{{ $sourceState === 'changed' ? __('Source changed') : __('Source unavailable') }}</flux:badge>
                            @endif
                            @if ($item->is_estimated)
                                <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
                            @endif
                        </div>
                        <flux:text size="sm" class="wrap-anywhere">
                            {{ FoodCatalog::quantityLabel($item->quantity, $item->quantity_unit) }}
                            @if ($item->serving_snapshot !== null)
                                · {{ app()->isLocale('km') && filled($item->serving_snapshot['name_km']) ? $item->serving_snapshot['name_km'] : $item->serving_snapshot['name'] }}
                            @endif
                        </flux:text>
                        @include('fitness.food-diary-totals', ['totals' => FoodDiaryTotals::forItems([$item])['nutrients'], 'compact' => true])
                    </div>
                    @if ($canEdit)
                        <div wire:sort:ignore class="shrink-0">
                            <flux:dropdown align="end">
                                <flux:button variant="ghost" square icon="ellipsis-horizontal" :aria-label="__('Actions for :food', ['food' => $item->displayName(app()->getLocale())])" x-bind:disabled="orderingBlocked()" />
                                <flux:menu>
                                    <flux:menu.item wire:click="editItem({{ $item->id }})">{{ __('Edit item') }}</flux:menu.item>
                                    @unless ($loop->first)
                                        <flux:menu.item wire:click="moveItem({{ $item->id }}, 'up')">{{ __('Move up') }}</flux:menu.item>
                                    @endunless
                                    @unless ($loop->last)
                                        <flux:menu.item wire:click="moveItem({{ $item->id }}, 'down')">{{ __('Move down') }}</flux:menu.item>
                                    @endunless
                                    <flux:menu.item wire:click="removeItem({{ $item->id }})" wire:confirm="{{ __('Remove this food from the template?') }}">{{ __('Remove item') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </div>
                    @endif
                </li>
            @empty
                <li class="p-4"><flux:text>{{ __('This template has no foods yet.') }}</flux:text></li>
            @endforelse
        </ul>
    </section>

    <flux:modal name="meal-template-editor" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'meal-template-editor-heading')"
        x-on:meal-template-editor-step.window="$nextTick(() => $el.querySelector('[data-template-editor-heading]')?.focus())"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-2xl p-4 sm:p-6">
        @if ($editorBaseline !== null)
            <div wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <flux:heading level="2" size="lg" id="meal-template-editor-heading" data-template-editor-heading tabindex="-1" autofocus>
                        {{ $editorBaseline['mode'] === 'name' ? __('Edit name') : ($choosingFood ? __('Select food') : __('Edit item')) }}
                    </flux:heading>
                    <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
                </div>
                <flux:error name="template" />
                @if ($stale)
                    <flux:button size="sm" x-on:click="requestDiscard('reloadTemplate')">{{ __('Reload template') }}</flux:button>
                @endif
                @if ($editorBaseline['mode'] === 'name')
                    <form wire:submit="save" class="space-y-4">
                        <flux:input wire:model="draft.name" :label="__('Template name')" maxlength="120" required />
                        <div class="flex flex-wrap justify-end gap-2">
                            <flux:button type="button" variant="ghost" x-on:click="requestDiscard()">{{ __('Cancel') }}</flux:button>
                            <flux:button variant="primary" type="submit" :disabled="$stale">{{ __('Save') }}</flux:button>
                        </div>
                    </form>
                @elseif ($choosingFood)
                    @include('fitness.food-diary-picker')
                @else
                    @include('fitness.meal-template-item-editor')
                @endif
            </div>
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-meal-template'])
        @endif
    </flux:modal>
</div>
