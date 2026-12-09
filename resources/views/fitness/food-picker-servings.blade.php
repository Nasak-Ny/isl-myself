@use('App\Support\FoodCatalog')

<details class="rounded-lg border border-zinc-200 p-3 dark:border-white/10">
    <summary class="min-h-8 cursor-pointer py-1.5 text-sm font-medium wrap-anywhere">
        {{ __('Serving') }} · {{ $serving?->displayName(app()->getLocale()) ?? __('Food reference unit') }}
    </summary>
    <div class="mt-2 space-y-2">
        @if ($serving !== null)
            <flux:button size="sm" class="min-h-10" wire:click="selectServing(null)">{{ __('Use food reference') }}</flux:button>
        @endif
        <ul class="divide-y divide-zinc-200 dark:divide-white/10">
            @forelse ($this->portionOptions as $option)
                <li wire:key="diary-portion-{{ $option->id }}" class="flex min-w-0 flex-wrap items-center justify-between gap-2 py-2">
                    <div class="min-w-0 flex-1 wrap-anywhere">
                        <flux:text>{{ $option->displayName(app()->getLocale()) }}</flux:text>
                        <flux:text size="sm">{{ __('One portion equals :quantity', ['quantity' => FoodCatalog::quantityLabel($option->equivalent_amount, $option->reference_unit)]) }}</flux:text>
                    </div>
                    <flux:button size="sm" class="min-h-10" wire:click="selectServing({{ $option->id }})"
                        :disabled="$serving?->id === $option->id">{{ $serving?->id === $option->id ? __('Selected') : __('Use serving') }}</flux:button>
                </li>
            @empty
                <li><flux:text size="sm">{{ __('No compatible named servings.') }}</flux:text></li>
            @endforelse
        </ul>
        {{ $this->portionOptions->links() }}
        <flux:link :href="route('fitness.foods.servings', $food)" wire:navigate>{{ __('Manage servings') }}</flux:link>
    </div>
</details>
