@use('App\Models\FoodDiaryEntry')
@use('App\Support\DateDisplay')
@use('Carbon\CarbonImmutable')

@php
    $editing = isset($editorBaseline['id']);
    $entry = $editing ? $this->editingEntry : null;
    $recipe = $editing ? null : $this->pickedRecipe;
    $state = $editing ? 'ready' : $this->recipeState;
    $preview = $this->recipePreview;
    $meal = FoodDiaryEntry::MEALS[$draft['meal_type'] ?? ''] ?? null;
    $date = DateDisplay::general(CarbonImmutable::parse($editorBaseline['date']));
@endphp

<div wire:key="diary-recipe-editor" class="min-w-0 space-y-4">
    @if (!$editing)
        <flux:button type="button" variant="ghost" size="sm" icon="arrow-left"
            x-on:click="requestDiscard(() => $wire.backToRecipePicker())">{{ __('Back to recipe selection') }}</flux:button>
    @endif
    <flux:error name="entry" />
    <flux:error name="diaryDate" />
    <div class="min-w-0 space-y-1">
        <flux:heading level="3" class="wrap-anywhere">{{ $entry?->displayName(app()->getLocale()) ?? $recipe?->name ?? __('Recipe') }}</flux:heading>
        @if ($editing)
            <flux:text size="sm">{{ __('Uses the saved recipe and yield.') }}</flux:text>
        @else
            <flux:text size="sm">{{ $meal === null ? __('Diary date: :date', ['date' => $date]) : __('Log to :meal on :date', ['meal' => __($meal), 'date' => $date]) }}</flux:text>
        @endif
    </div>
    @if ($state !== 'ready')
        <flux:callout icon="exclamation-triangle" color="amber">
            <flux:callout.text>
                {{ match ($state) {
                    'empty' => __('This recipe has no ingredients yet.'),
                    'review' => __('Review or repair the recipe’s ingredient sources before logging.'),
                    default => __('This recipe changed. Reopen the preview before logging.'),
                } }}
            </flux:callout.text>
            @if ($recipe !== null && in_array($state, ['review', 'empty'], true))
                <x-slot name="actions">
                    <flux:button size="sm" :href="route('fitness.foods.recipes.show', ['recipeId' => $recipe->id])" wire:navigate>
                        {{ $state === 'empty' ? __('Open recipe') : __('Review recipe') }}
                    </flux:button>
                </x-slot>
            @endif
        </flux:callout>
    @else
        <form wire:submit="saveEntry" class="min-w-0 space-y-4">
            <flux:error name="draft" />
            <flux:input wire:model.live.debounce.350ms="draft.quantity" type="number" inputmode="decimal" step="0.001" min="0.001" max="10000"
                :label="__('Quantity (:unit)', ['unit' => __('servings')])" required class="sm:max-w-60" />
            <div aria-live="polite" class="min-w-0 space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
                @if ($preview === null)
                    <flux:text>{{ __('Enter a serving quantity within the supported nutrition range.') }}</flux:text>
                @else
                    @if ($preview['is_estimated'])
                        <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
                    @endif
                    @include('fitness.food-diary-totals', ['totals' => $preview['nutrients'], 'compact' => true])
                @endif
            </div>
            @include('fitness.food-diary-entry-fields')
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button variant="ghost" type="button" x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary" :disabled="$preview === null" wire:loading.attr="disabled" wire:target="saveEntry">
                    {{ $editing ? __('Save entry') : __('Log recipe') }}
                </flux:button>
            </div>
        </form>
    @endif
</div>
