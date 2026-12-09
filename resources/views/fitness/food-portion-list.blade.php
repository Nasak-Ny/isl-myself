@use('App\Support\FoodCatalog')
@use('App\Support\FoodDiaryTotals')

<section aria-label="{{ $listLabel }}" x-data="workoutOrdering(@js($reloadAction))"
    x-on:online.window="reconcileOrder()" x-bind:data-ordering-blocked="orderingBlocked() ? '' : null">
    <p role="status" class="sr-only" x-text="reorderBusy ? @js(__('Saving food order…')) : ''"></p>
    <div role="alert" x-cloak x-show="reorderInterrupted" class="mb-3 flex flex-wrap items-center gap-2">
        <flux:text x-show="recoveryNeeded">{{ $orderError }}</flux:text>
        <flux:text x-show="!recoveryNeeded">{{ __('The order update was interrupted. The saved order is shown.') }}</flux:text>
        <flux:button type="button" size="sm" x-show="recoveryNeeded" x-bind:disabled="reconcilingOrder"
            x-on:click="requestDiscard(@js($reloadAction))">{{ $reloadLabel }}</flux:button>
    </div>

    <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10"
        data-workout-sort x-bind:aria-busy="reorderBusy"
        @if ($canSort) wire:sort.ghost="sortItem" wire:sort:config="sortOptions('[data-food-portion-grip]')" @endif>
        @forelse ($items as $item)
            @php($sourceState = $item->sourceState())
            <li wire:key="food-portion-{{ $item->id }}" wire:sort:item="{{ $item->id }}" data-sort-position="{{ $item->position }}"
                class="flex min-w-0 items-start gap-2 rounded-xl p-3 sm:gap-3 sm:p-4">
                @if ($canSort)
                    <x-workout-sort-handle data-food-portion-grip />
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
                                <flux:menu.item wire:click="editItem({{ $item->id }})">{{ $editLabel }}</flux:menu.item>
                                @unless ($loop->first)
                                    <flux:menu.item wire:click="moveItem({{ $item->id }}, 'up')">{{ __('Move up') }}</flux:menu.item>
                                @endunless
                                @unless ($loop->last)
                                    <flux:menu.item wire:click="moveItem({{ $item->id }}, 'down')">{{ __('Move down') }}</flux:menu.item>
                                @endunless
                                <flux:menu.item wire:click="removeItem({{ $item->id }})" wire:confirm="{{ $removePrompt }}">{{ $removeLabel }}</flux:menu.item>
                            </flux:menu>
                        </flux:dropdown>
                    </div>
                @endif
            </li>
        @empty
            <li class="p-4"><flux:text>{{ $emptyLabel }}</flux:text></li>
        @endforelse
    </ul>
</section>
