@use('App\Support\FoodCatalog')

<div wire:key="diary-recipe-picker" class="min-w-0 space-y-3">
    <flux:input wire:model.live.debounce.400ms="recipeSearch" type="search" :label="__('Search recipes')" maxlength="120" clearable />
    @include('fitness.filter-feedback', ['targets' => 'recipeSearch,gotoPage,nextPage,previousPage', 'pending' => $errors->has('recipeSearch')])
    <ul class="divide-y divide-zinc-200 border-y border-zinc-200 dark:divide-white/10 dark:border-white/10">
        @forelse ($this->pickerRecipes as $recipe)
            <li wire:key="diary-recipe-{{ $recipe->id }}" class="flex min-w-0 items-center justify-between gap-3 py-2.5">
                <div class="min-w-0">
                    <flux:heading level="3" class="wrap-anywhere">{{ $recipe->name }}</flux:heading>
                    <flux:text size="sm" class="wrap-anywhere">{{ __('Makes :servings', ['servings' => FoodCatalog::quantityLabel($recipe->serving_yield, 'serving')]) }}</flux:text>
                </div>
                <flux:button size="sm" class="min-h-10 shrink-0" variant="subtle" wire:click="selectRecipe({{ $recipe->id }})"
                    wire:loading.attr="disabled" wire:target="selectRecipe"
                    :aria-label="__('Select :food', ['food' => $recipe->name])">{{ __('Select') }}</flux:button>
            </li>
        @empty
            <li class="py-4"><flux:text>{{ __('No recipes found.') }}</flux:text></li>
        @endforelse
    </ul>
    {{ $this->pickerRecipes->links() }}
    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:link :href="route('fitness.foods.recipes')" wire:navigate>{{ __('Recipes') }}</flux:link>
        <flux:button size="sm" variant="ghost" type="button" x-on:click="requestDiscard()">{{ __('Cancel') }}</flux:button>
    </div>
</div>
