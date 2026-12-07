@use('App\Models\FoodDiaryEntry')
@use('App\Support\FoodCatalog')

@php
    $editing = isset($editorBaseline['id']);
    $entry = $editing ? $this->editingEntry : null;
    $food = $editing ? null : $this->selectedFood;
    $serving = $editing ? null : $this->selectedServing;
    $canPreview = $editing ? $entry !== null : ! $this->sourceChanged;
    $preview = $canPreview ? $this->preview : null;
    $units = $editing ? [$entry?->quantity_unit] : $this->quantityUnits;
    $portion = $editing ? $entry?->serving_snapshot : null;
@endphp

<div wire:key="diary-editor" class="min-w-0 space-y-4">
    <flux:error name="entry" />
    @if (!$editing)
        <flux:button variant="ghost" size="sm" icon="arrow-left" wire:click="chooseAnotherFood">{{ __('Back to food selection') }}</flux:button>
    @endif
    @if ($entry !== null || $food !== null)
        <div class="flex min-w-0 items-center gap-3">
            <x-food-image :food="$food" :category="$entry?->food_snapshot['category']" size="compact" />
            <div class="min-w-0">
                <flux:heading level="3" class="wrap-anywhere">{{ $entry?->displayName(app()->getLocale()) ?? $food->displayName(app()->getLocale()) }}</flux:heading>
                <flux:text size="sm" class="wrap-anywhere">
                    @if ($entry !== null)
                        {{ __('Uses the saved nutrition reference.') }}
                        @if ($portion !== null) · {{ app()->isLocale('km') && filled($portion['name_km']) ? $portion['name_km'] : $portion['name'] }} @endif
                    @else
                        {{ $food->referenceQuantity() }} @if (filled($food->reference_label)) · {{ $food->reference_label }} @endif
                    @endif
                </flux:text>
            </div>
        </div>
    @endif
    @if (!$canPreview)
        <flux:callout icon="exclamation-triangle" color="amber">
            <flux:callout.text>
                {{ $editing ? __('This entry is no longer available.') : __('The food or serving changed. Review the current selection before saving.') }}
            </flux:callout.text>
            @if (!$editing && $food !== null)
                <x-slot name="actions"><flux:button size="sm" wire:click="reviewSources">{{ __('Review current selection') }}</flux:button></x-slot>
            @endif
        </flux:callout>
    @elseif (!$editing && $food !== null)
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
    @endif

    @if (!$editing || $entry !== null)
        <form wire:submit="saveEntry" class="min-w-0 space-y-4">
            <flux:error name="draft" />
            <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
                @php($unit = $units[0] ?? null)
                <flux:input wire:model.live.debounce.350ms="draft.quantity" type="number" inputmode="decimal" step="0.001" min="0.001" max="10000"
                    :label="count($units) === 1 && $unit !== null ? __('Quantity (:unit)', ['unit' => $unit === 'portion' ? __('Portions') : __(FoodCatalog::UNITS[$unit])]) : __('Quantity')" required />
                @if (count($units) > 1)
                    <flux:select wire:model.live.change="quantityUnit" :label="__('Quantity unit')">
                        @foreach ($units as $optionUnit)
                            <flux:select.option :value="$optionUnit">{{ $optionUnit === 'portion' ? __('Portions') : __(FoodCatalog::UNITS[$optionUnit]) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
            </div>
            <div aria-live="polite" class="min-w-0 space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
                @if ($preview !== null)
                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                        <flux:text data-diary-equivalent>{{ __('Equivalent to :quantity', ['quantity' => FoodCatalog::quantityLabel($preview['equivalent_amount'], $preview['reference_basis']['reference_unit'])]) }}</flux:text>
                        @if ($preview['is_estimated'])
                            <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
                        @endif
                    </div>
                    @include('fitness.food-diary-totals', [
                        'totals' => array_map(fn ($amount) => ['amount' => $amount, 'incomplete' => false], $preview['nutrients']),
                        'compact' => true,
                    ])
                @else
                    <flux:text>{{ $canPreview ? __('Enter a positive quantity up to 10,000 within the supported equivalent range.') : __('Nutrition preview is unavailable.') }}</flux:text>
                @endif
            </div>
            <div class="grid min-w-0 items-start gap-3 {{ $allowsDateCorrection ? 'sm:grid-cols-2' : '' }}">
                @if ($allowsDateCorrection)
                    <flux:input wire:model="draft.diary_date" type="date" :label="__('Diary date')"
                        :min="FoodDiaryEntry::EARLIEST_DATE" :max="$this->today" required />
                @endif
                <flux:select wire:model="draft.meal_type" :label="__('Meal')"
                    :placeholder="($draft['meal_type'] ?? '') === '' ? __('Choose a meal') : null" required>
                    @foreach (FoodDiaryEntry::MEALS as $key => $label)
                        <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:textarea wire:model="draft.notes" :label="__('Notes')" :badge="__('Optional')" rows="2" maxlength="2000" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button variant="ghost" type="button" x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveEntry" :disabled="!$canPreview">
                    {{ $editing ? __('Save entry') : __('Log food') }}
                </flux:button>
            </div>
        </form>
    @endif
</div>
