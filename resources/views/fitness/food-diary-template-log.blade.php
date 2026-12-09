@use('App\Models\FoodDiaryEntry')
@use('App\Support\DateDisplay')
@use('App\Support\FoodCatalog')
@use('App\Support\FoodDiaryTotals')
@use('Carbon\CarbonImmutable')

<div wire:key="diary-template-log" class="min-w-0 space-y-4">
    <flux:text>{{ __('Log to :meal on :date', [
        'meal' => __(FoodDiaryEntry::MEALS[$editorBaseline['meal']]),
        'date' => DateDisplay::general(CarbonImmutable::parse($editorBaseline['date'])),
    ]) }}</flux:text>

    @if (!isset($editorBaseline['templateId']))
        <flux:input wire:model.live.debounce.400ms="templateSearch" type="search" :label="__('Search templates')" maxlength="120" clearable />
        @error('templateSearch')
            <flux:text size="sm">{{ __('Showing results for the last valid filters.') }}</flux:text>
        @enderror
        @php
            $templates = $this->activeTemplates;
        @endphp
        <ul class="divide-y divide-zinc-200 dark:divide-white/10" aria-label="{{ __('Meal Templates') }}">
            @forelse ($templates as $option)
                <li wire:key="diary-template-option-{{ $option->id }}">
                    <flux:button type="button" variant="ghost" icon-trailing="chevron-right"
                        class="h-auto! min-h-11 w-full justify-between! gap-2! py-2! text-start whitespace-normal!"
                        wire:click="chooseTemplate({{ $option->id }})" wire:loading.attr="disabled" wire:target="chooseTemplate">
                        <span class="min-w-0 wrap-anywhere">{{ $option->name }}</span>
                    </flux:button>
                </li>
            @empty
                <li class="py-3"><flux:text>{{ __('No meal templates found.') }}</flux:text></li>
            @endforelse
        </ul>
        {{ $templates->links() }}
        <div class="flex flex-wrap justify-end gap-2">
            <flux:button :href="route('fitness.nutrition.templates')" variant="ghost" wire:navigate>{{ __('Meal Templates') }}</flux:button>
            <flux:button type="button" variant="ghost" x-on:click="requestDiscard()">{{ __('Cancel') }}</flux:button>
        </div>
    @else
        @php
            $template = $this->selectedTemplate;
            $stale = $template === null || $template->archived_at !== null || $template->revision !== $editorBaseline['revision'];
            $hasSourceIssues = !$stale && $template->items->contains(fn ($item) => $item->sourceState() !== 'current');
            $previews = $stale ? [] : $this->templatePreviews;
            $totals = FoodDiaryTotals::forCalculations($previews);
            $canLog = !$stale && !$hasSourceIssues && $totals['count'] > 0 && $totals['count'] === count($previews);
        @endphp
        <flux:button type="button" variant="ghost" size="sm" icon="arrow-left"
            x-on:click="requestDiscard(() => $wire.backToTemplatePicker())">{{ __('Back to templates') }}</flux:button>
        <flux:error name="template" />
        <flux:error name="diaryDate" />
        @if ($stale)
            <flux:text>{{ __('This template changed. Reopen the preview before logging.') }}</flux:text>
        @else
            <flux:heading level="3" class="wrap-anywhere">{{ $template->name }}</flux:heading>
            @if ($hasSourceIssues)
                <flux:callout icon="exclamation-triangle" color="amber">
                    <flux:callout.text>{{ __('Review or repair the template’s food and serving sources before logging.') }}</flux:callout.text>
                    <x-slot name="actions">
                        <flux:button :href="route('fitness.nutrition.templates.show', ['templateId' => $template->id])"
                            size="sm" wire:navigate>{{ __('Review template') }}</flux:button>
                    </x-slot>
                </flux:callout>
            @endif
            <form wire:submit="logMealTemplate" class="min-w-0 space-y-4">
                @forelse ($template->items as $item)
                    @php
                        $preview = $previews[$item->id];
                        $sourceState = $item->sourceState();
                        $portion = $item->serving_snapshot;
                        $unit = $item->quantity_unit === 'portion' ? __('Portions') : __(FoodCatalog::UNITS[$item->quantity_unit]);
                    @endphp
                    <fieldset wire:key="diary-template-quantity-{{ $item->id }}" class="min-w-0 space-y-3 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
                        <legend class="max-w-full px-1 text-sm font-medium wrap-anywhere">{{ $item->displayName(app()->getLocale()) }}</legend>
                        <div class="flex min-w-0 flex-wrap items-center gap-2">
                            @if ($portion !== null)
                                <flux:text size="sm" class="wrap-anywhere">{{ app()->isLocale('km') ? ($portion['name_km'] ?: $portion['name']) : $portion['name'] }}</flux:text>
                            @endif
                            @if ($sourceState !== 'current')
                                <flux:badge size="sm" color="amber">{{ $sourceState === 'changed' ? __('Source changed') : __('Source unavailable') }}</flux:badge>
                            @endif
                            @if ($preview !== null && $preview['is_estimated'])
                                <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
                            @endif
                        </div>
                        <flux:input wire:model.live.debounce.350ms="templateQuantities.{{ $item->id }}" type="number" inputmode="decimal"
                            step="0.001" min="0.001" max="10000" :label="__('Quantity (:unit)', ['unit' => $unit])" required />
                        @if ($preview !== null)
                            @include('fitness.food-diary-totals', [
                                'totals' => array_map(fn ($amount) => ['amount' => $amount, 'incomplete' => false], $preview['nutrients']),
                                'compact' => true,
                            ])
                        @else
                            <flux:text size="sm">{{ __('Enter a positive quantity up to 10,000 within the supported equivalent range.') }}</flux:text>
                        @endif
                    </fieldset>
                @empty
                    <flux:text>{{ __('This template has no foods yet.') }}</flux:text>
                @endforelse
                @if ($canLog)
                    <div aria-live="polite" class="min-w-0 space-y-2">
                        <flux:heading level="3">{{ __('Meal totals') }}</flux:heading>
                        @include('fitness.food-diary-totals', ['totals' => $totals['nutrients'], 'compact' => true])
                    </div>
                @endif
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
                    <flux:button type="submit" variant="primary" :disabled="!$canLog"
                        wire:loading.attr="disabled" wire:target="logMealTemplate">{{ __('Log meal') }}</flux:button>
                </div>
            </form>
        @endif
    @endif
</div>
