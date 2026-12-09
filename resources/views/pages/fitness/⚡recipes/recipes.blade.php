<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6">
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.foods')" wire:navigate>{{ __('Food Library') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Recipes') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ __('Recipes') }}</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="newRecipe">{{ __('Create recipe') }}</flux:button>
    </header>

    <div class="grid min-w-0 items-end gap-3 sm:grid-cols-[minmax(0,1fr)_12rem_auto]">
        <flux:input wire:model.live.debounce.400ms="search" :label="__('Search recipes')" maxlength="120" clearable />
        <flux:select wire:model.live.change="status" :label="__('Status')">
            <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
            <flux:select.option value="archived">{{ __('Archived') }}</flux:select.option>
        </flux:select>
        <flux:button variant="ghost" wire:click="clearFilters" class="justify-self-start">{{ __('Clear filters') }}</flux:button>
    </div>

    @include('fitness.filter-feedback', ['targets' => 'search,status,clearFilters,gotoPage,nextPage,previousPage', 'pending' => $errors->hasAny(['search', 'status'])])

    <ul class="divide-y divide-zinc-200 border-y border-zinc-200 dark:divide-white/10 dark:border-white/10">
        @forelse ($this->recipes as $recipe)
            <li wire:key="recipe-{{ $recipe->id }}" class="flex min-w-0 flex-wrap items-center justify-between gap-3 py-4">
                <div class="min-w-0">
                    <flux:heading level="2" class="wrap-anywhere">{{ $recipe->name }}</flux:heading>
                    <flux:text size="sm">{{ trans_choice(':count ingredient|:count ingredients', $recipe->ingredients_count) }}</flux:text>
                </div>
                <flux:button size="sm" variant="subtle" class="min-h-10"
                    :href="route('fitness.foods.recipes.show', ['recipeId' => $recipe->id])"
                    :aria-label="__('Open recipe :name', ['name' => $recipe->name])" wire:navigate>{{ __('Open recipe') }}</flux:button>
            </li>
        @empty
            <li class="py-4"><flux:text>{{ __('No recipes found.') }}</flux:text></li>
        @endforelse
    </ul>
    {{ $this->recipes->links() }}

    <div x-data="workoutDraftGuard('closeForm', ['serving_yield'])" x-on:close.capture="handleEditorClose($event)"
        x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
        <flux:modal name="new-recipe" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
            x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'new-recipe-heading')"
            x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
            class="w-[calc(100%-2rem)] min-w-0 max-w-lg p-4 sm:p-6">
            @if ($editorBaseline !== null)
                <form wire:submit="createRecipe" wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <flux:heading id="new-recipe-heading" level="2" size="lg" tabindex="-1" autofocus>{{ __('Create recipe') }}</flux:heading>
                        <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
                    </div>
                    @include('fitness.recipe-details-fields')
                    <div class="flex flex-wrap justify-end gap-2">
                        <flux:button type="button" variant="ghost" x-on:click="requestDiscard()">{{ __('Cancel') }}</flux:button>
                        <flux:button variant="primary" type="submit" wire:loading.attr="disabled" wire:target="createRecipe">{{ __('Create recipe') }}</flux:button>
                    </div>
                </form>
                @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-new-recipe'])
            @endif
        </flux:modal>
    </div>
</div>
