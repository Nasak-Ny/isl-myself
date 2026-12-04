@use('App\Support\FoodCatalog')

@php
    $food = $this->food;
    $serving = $this->selectedServing;
    $preview = $this->preview;
    $locale = app()->getLocale();
    $selectionUnavailable = $selectedServingId !== null && ($serving === null || ! $serving->isCompatibleWith($food));
@endphp

<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-6"
    x-data="workoutDraftGuard('closeForm', ['equivalent_amount', 'measure_amount'])"
    x-on:close.capture="handleEditorClose($event)" x-on:livewire:navigate.window="guardNavigation($event)"
    x-on:beforeunload.window="guardUnload($event)"
    x-on:food-serving-selected.window="$refs.preview.scrollIntoView({ block: 'start' }); $refs.preview.focus({ preventScroll: true })">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.foods')" wire:navigate>{{ __('Food Library') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Servings and nutrition') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex min-w-0 items-center gap-4">
        <x-food-image :$food />
        <div class="min-w-0 space-y-1">
            <flux:heading level="1" size="xl" class="wrap-anywhere">{{ $food->displayName($locale) }}</flux:heading>
            <flux:text class="wrap-anywhere">{{ $food->referenceQuantity() }} @if (filled($food->reference_label)) · {{ $food->reference_label }} @endif</flux:text>
        </div>
    </header>

    @if ($food->archived_at !== null)
        <flux:callout icon="archive-box">
            <flux:callout.text>{{ __('Restore this food to manage its servings.') }}</flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid min-w-0 items-start gap-5 lg:grid-cols-2">
        <flux:card x-ref="preview" id="nutrition-preview" tabindex="-1" class="min-w-0 scroll-mt-16 space-y-4">
            <flux:heading level="2" size="lg">{{ __('Nutrition preview') }}</flux:heading>
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <flux:badge class="max-w-full wrap-anywhere" size="sm">
                    {{ $serving?->displayName($locale) ?? __('Food reference unit') }}
                </flux:badge>
                @if ($selectedServingId !== null || $quantityUnit !== $food->reference_unit)
                    <flux:button size="sm" variant="ghost" wire:click="useReference">{{ __('Use food reference') }}</flux:button>
                @endif
            </div>
            <flux:error name="selection" />
            <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
                <flux:input type="number" inputmode="decimal" step="0.001" min="0.001" max="10000"
                    wire:model.live.debounce.350ms="quantity"
                    :label="$serving?->measure_unit !== null ? __('Quantity') : __('Quantity (:unit)', ['unit' => $selectedServingId === null ? __(FoodCatalog::UNITS[$food->reference_unit]) : __('Portions')])" />
                @if ($serving?->measure_unit !== null && $serving->measure_amount !== null)
                    <flux:select wire:model.live.change="quantityUnit" :label="__('Quantity unit')">
                        <flux:select.option value="portion">{{ __('Portions') }}</flux:select.option>
                        <flux:select.option :value="$serving->measure_unit">{{ __(FoodCatalog::UNITS[$serving->measure_unit]) }}</flux:select.option>
                    </flux:select>
                @endif
            </div>
            <div aria-live="polite" class="min-w-0 space-y-3 rounded-xl border border-zinc-200 p-3 dark:border-white/10">
                @if ($preview === null)
                    <flux:text>
                        {{ $selectionUnavailable ? __('Choose an active serving that matches the food reference.')
                            : __('Enter a positive quantity up to 10,000 within the supported equivalent range.') }}
                    </flux:text>
                @else
                    <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
                        <flux:text data-food-equivalent class="wrap-anywhere">
                            {{ __('Equivalent to :quantity', ['quantity' => FoodCatalog::quantityLabel($preview['equivalent_amount'], $preview['reference_basis']['reference_unit'])]) }}
                        </flux:text>
                        @if ($preview['is_estimated'])
                            <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
                        @endif
                    </div>
                    <dl class="grid min-w-0 grid-cols-2 gap-3">
                        @foreach (FoodCatalog::NUTRIENTS as $key => $label)
                            @php($value = $preview['nutrients'][$key])
                            <div class="min-w-0">
                                <dt class="text-sm text-zinc-600 wrap-anywhere dark:text-zinc-400">{{ __($label) }}</dt>
                                <dd data-calculated-nutrient="{{ $key }}" class="font-semibold tabular-nums">
                                    {{ $value === null ? __('Unknown') : FoodCatalog::format($value).' '.($key === 'calories_kcal' ? __('kcal') : __('g')) }}
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                    @if (filled($serving?->source_reference))
                        <flux:text size="sm" class="wrap-anywhere">{{ $serving->source_reference }}</flux:text>
                    @endif
                @endif
            </div>
        </flux:card>

        <flux:card class="min-w-0 space-y-4">
            <div class="flex min-w-0 flex-wrap items-center justify-between gap-3">
                <flux:heading level="2" size="lg">{{ $showArchived ? __('Archived servings') : __('Available servings') }}</flux:heading>
                @if ($food->archived_at === null && ! $showArchived)
                    <flux:button variant="primary" size="sm" icon="plus" wire:click="newServing">{{ __('New serving') }}</flux:button>
                @endif
            </div>
            <flux:error name="serving" />
            <ul class="min-w-0 divide-y divide-zinc-200 dark:divide-white/10">
                @forelse ($this->servings as $option)
                    @include('fitness.food-serving-row', ['option' => $option])
                @empty
                    <li><flux:text>{{ $showArchived ? __('You have no archived servings for this food.') : __('No named servings yet. You can calculate using the food reference.') }}</flux:text></li>
                @endforelse
            </ul>
            {{ $this->servings->links() }}
            <flux:button size="sm" variant="ghost" wire:click="toggleArchived">
                {{ $showArchived ? __('Show active servings') : __('Show my archived servings') }}
            </flux:button>
        </flux:card>
    </div>

    <flux:modal name="food-serving" :dismissible="false" :escapable="false" :closable="false" data-food-form
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'serving-form-heading')"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-lg p-4 sm:p-6">
        @if ($editorBaseline !== null)
            @include('fitness.food-serving-form', ['baseline' => $editorBaseline])
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-serving-form'])
        @endif
    </flux:modal>

    <flux:modal name="archive-serving" wire:close="closeArchive" class="w-[calc(100%-2rem)] min-w-0 max-w-lg"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'serving-archive-heading')">
        @if ($pendingArchive !== null)
            <div class="space-y-4">
                <flux:heading level="2" size="lg" id="serving-archive-heading">{{ __('Archive serving?') }}</flux:heading>
                <flux:text class="wrap-anywhere">{{ __('Archive :serving? You can restore it later.', ['serving' => $pendingArchive['name']]) }}</flux:text>
                <flux:error name="serving" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="danger" wire:click="archiveServing" wire:loading.attr="disabled" wire:target="archiveServing">{{ __('Archive serving') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
