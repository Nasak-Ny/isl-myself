@use('App\Support\FoodCatalog')

<div wire:key="diary-picker" class="min-w-0 space-y-3">
    @include('fitness.food-catalog-filters', ['sources' => FoodCatalog::ACTIVE_SOURCES])
    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:text role="status">{{ trans_choice(':count food|:count foods', $this->pickerFoods->total()) }}</flux:text>
        <flux:button size="sm" variant="ghost" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
    </div>
    @include('fitness.filter-feedback', ['targets' => 'filterInput,resetFilters,gotoPage,nextPage,previousPage', 'pending' => $filtersPending])
    <ul class="divide-y divide-zinc-200 border-y border-zinc-200 dark:divide-white/10 dark:border-white/10">
        @forelse ($this->pickerFoods as $food)
            @php($name = $food->displayName(app()->getLocale()))
            <li wire:key="diary-food-{{ $food->id }}" class="flex min-w-0 items-center gap-3 py-2.5">
                <x-food-image :$food size="compact" />
                <div class="min-w-0 flex-1">
                    <flux:text class="font-medium text-zinc-900 wrap-anywhere dark:text-white">{{ $name }}</flux:text>
                    <flux:text size="sm" class="wrap-anywhere">
                        {{ $food->referenceQuantity() }} @if (filled($food->brand)) · {{ $food->brand }} @endif
                    </flux:text>
                </div>
                <flux:button size="sm" class="min-h-10 shrink-0" variant="subtle" wire:click="selectFood({{ $food->id }})"
                    wire:loading.attr="disabled" wire:target="selectFood" :aria-label="__('Select :food', ['food' => $name])">{{ __('Select') }}</flux:button>
            </li>
        @empty
            <li class="py-4"><flux:text>{{ __('No foods found') }}</flux:text></li>
        @endforelse
    </ul>
    {{ $this->pickerFoods->links() }}
    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:link :href="route('fitness.foods')" wire:navigate>{{ __('Manage foods in the Food Library') }}</flux:link>
        <flux:button size="sm" variant="ghost" type="button" x-on:click="requestDiscard()">{{ __('Cancel') }}</flux:button>
    </div>
</div>
