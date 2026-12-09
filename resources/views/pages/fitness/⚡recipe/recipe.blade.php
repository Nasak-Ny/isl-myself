@use('App\Support\FoodCatalog')

@php
    $recipe = $this->recipe;
    $archived = $recipe->archived_at !== null;
    $stale = $recipe->revision !== $revision;
    $canEdit = !$archived && !$stale;
    $canSort = $canEdit && $recipe->ingredients->count() > 1;
@endphp

<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6"
    x-data="workoutDraftGuard('closeForm', ['serving_yield', 'draft.quantity'])"
    x-on:close.capture="handleEditorClose($event)" x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.foods')" wire:navigate>{{ __('Food Library') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.foods.recipes')" wire:navigate>{{ __('Recipes') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page" class="wrap-anywhere">{{ $recipe->name }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 space-y-1">
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <flux:heading level="1" size="xl" class="wrap-anywhere">{{ $recipe->name }}</flux:heading>
                @if ($archived)
                    <flux:badge size="sm">{{ __('Archived') }}</flux:badge>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <flux:text>{{ __('Makes :servings', ['servings' => FoodCatalog::quantityLabel($recipe->serving_yield, 'serving')]) }}</flux:text>
                @if ($recipe->is_yield_estimated)
                    <flux:badge size="sm" color="amber">{{ __('Estimated yield') }}</flux:badge>
                @endif
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($canEdit)
                <flux:button variant="ghost" wire:click="editDetails">{{ __('Edit recipe') }}</flux:button>
                <flux:button variant="primary" icon="plus" wire:click="addItem">{{ __('Add ingredient') }}</flux:button>
            @elseif ($archived && !$stale)
                <flux:button variant="primary" wire:click="restore" wire:loading.attr="disabled" wire:target="restore">{{ __('Restore recipe') }}</flux:button>
            @endif
            @unless ($stale)
                <flux:dropdown align="end">
                    <flux:button variant="ghost" square icon="ellipsis-horizontal" :aria-label="__('Recipe actions')" />
                    <flux:menu>
                        <flux:menu.item wire:click="duplicate">{{ __('Duplicate recipe') }}</flux:menu.item>
                        @unless ($archived)
                            <flux:menu.item wire:click="archive" wire:confirm="{{ __('Archive this recipe?') }}">{{ __('Archive recipe') }}</flux:menu.item>
                        @endunless
                    </flux:menu>
                </flux:dropdown>
            @endunless
        </div>
    </header>

    @if ($stale)
        <div role="status" class="flex flex-wrap items-center gap-2">
            <flux:text>{{ __('This recipe changed elsewhere. Reload it before saving.') }}</flux:text>
            <flux:button size="sm" x-on:click="requestDiscard('reloadRecipe')">{{ __('Reload recipe') }}</flux:button>
        </div>
    @endif
    <flux:error name="recipe" />

    @if ($recipe->ingredients->isNotEmpty())
        <div class="grid min-w-0 gap-3 md:grid-cols-2">
            @foreach (['batch' => __('Full batch'), 'serving' => __('Per serving')] as $key => $heading)
                <flux:card class="min-w-0 space-y-3" data-recipe-nutrition="{{ $key }}">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading level="2">{{ $heading }}</flux:heading>
                        @if ($this->totals[$key.'Estimated'])
                            <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
                        @endif
                    </div>
                    @include('fitness.food-diary-totals', ['totals' => $this->totals[$key], 'compact' => false, 'columnClasses' => ''])
                </flux:card>
            @endforeach
        </div>
    @endif

    @include('fitness.food-portion-list', [
        'items' => $recipe->ingredients,
        'listLabel' => __('Ingredients'),
        'reloadAction' => 'reloadRecipe',
        'reloadLabel' => __('Reload recipe'),
        'orderError' => __('The order could not be confirmed. Reload the recipe to check the saved order.'),
        'editLabel' => __('Edit ingredient'),
        'removeLabel' => __('Remove ingredient'),
        'removePrompt' => __('Remove this ingredient from the recipe?'),
        'emptyLabel' => __('This recipe has no ingredients yet.'),
    ])

    <flux:modal name="recipe-editor" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'recipe-editor-heading')"
        x-on:recipe-editor-step.window="$nextTick(() => $el.querySelector('[data-recipe-editor-heading]')?.focus())"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-2xl p-4 sm:p-6">
        @if ($editorBaseline !== null)
            <div wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <flux:heading level="2" size="lg" id="recipe-editor-heading" data-recipe-editor-heading tabindex="-1" autofocus>
                        @if ($editorBaseline['mode'] === 'details')
                            {{ __('Edit recipe') }}
                        @elseif ($choosingFood)
                            {{ __('Select food') }}
                        @else
                            {{ isset($editorBaseline['id']) ? __('Edit ingredient') : __('Add ingredient') }}
                        @endif
                    </flux:heading>
                    <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
                </div>
                <flux:error name="recipe" />
                @if ($stale)
                    <flux:button size="sm" x-on:click="requestDiscard('reloadRecipe')">{{ __('Reload recipe') }}</flux:button>
                @endif
                @if ($editorBaseline['mode'] === 'details')
                    <form wire:submit="save" class="space-y-4">
                        @include('fitness.recipe-details-fields')
                        <div class="flex flex-wrap justify-end gap-2">
                            <flux:button type="button" variant="ghost" x-on:click="requestDiscard()">{{ __('Cancel') }}</flux:button>
                            <flux:button variant="primary" type="submit" :disabled="$stale">{{ __('Save') }}</flux:button>
                        </div>
                    </form>
                @elseif ($choosingFood)
                    @include('fitness.food-diary-picker')
                @else
                    @include('fitness.meal-template-item-editor', ['saveLabel' => __('Save ingredient')])
                @endif
            </div>
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-recipe'])
        @endif
    </flux:modal>
</div>
