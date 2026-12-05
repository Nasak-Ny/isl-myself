@use('App\Models\FoodDiaryEntry')
@use('App\Support\FoodCatalog')
@use('App\Support\DateDisplay')

@php
    $food = $entry->food_snapshot;
    $basis = $food['reference_basis'];
    $portion = $entry->serving_snapshot;
    $source = $food['source'];
    $original = $food['original_source'];
    $portionName = app()->isLocale('km') && filled($portion['name_km'] ?? null) ? $portion['name_km'] : ($portion['name'] ?? null);
@endphp

<div class="min-w-0 space-y-5">
    <div class="flex min-w-0 items-start gap-3">
        <x-food-image :food="$entry->food" :category="$food['category']" size="compact" />
        <div class="min-w-0 space-y-1">
            <flux:heading level="2" size="lg" id="history-entry-heading" class="wrap-anywhere">{{ $entry->displayName(app()->getLocale()) }}</flux:heading>
            <flux:text size="sm" class="wrap-anywhere">
                <time datetime="{{ $entry->diary_date->toDateString() }}">{{ DateDisplay::general($entry->diary_date) }}</time>
                · {{ __(FoodDiaryEntry::MEALS[$entry->meal_type]) }} @if (filled($food['brand'])) · {{ $food['brand'] }} @endif
            </flux:text>
        </div>
    </div>

    <div class="space-y-3 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
        <div class="flex flex-wrap items-center gap-2">
            <flux:heading level="3">{{ __('Logged nutrition') }}</flux:heading>
            <flux:badge size="sm" :color="$entry->is_estimated ? 'amber' : 'zinc'">
                {{ $entry->is_estimated ? __('Estimated') : __('Not marked estimated') }}
            </flux:badge>
        </div>
        <flux:text class="wrap-anywhere">
            {{ FoodCatalog::quantityLabel($entry->quantity, $entry->quantity_unit) }}
            @if ($portionName !== null)
                · {{ $portionName }} · {{ __('Equivalent to :quantity', ['quantity' => FoodCatalog::quantityLabel($entry->equivalent_amount, $basis['reference_unit'])]) }}
            @endif
        </flux:text>
        @include('fitness.food-diary-totals', [
            'totals' => array_map(fn ($amount) => ['amount' => $amount, 'incomplete' => false], $entry->only(array_keys(FoodCatalog::NUTRIENTS))),
            'compact' => true,
        ])
    </div>

    <div class="space-y-2">
        <flux:heading level="3">{{ __('Saved food reference') }}</flux:heading>
        <flux:text class="wrap-anywhere">
            {{ __('Food reference #:id', ['id' => $food['id']]) }}
            · {{ __('Per :quantity', ['quantity' => FoodCatalog::quantityLabel($basis['reference_amount'], $basis['reference_unit'])]) }}
            @if (filled($basis['reference_label'])) · {{ $basis['reference_label'] }} @endif
        </flux:text>
        @include('fitness.food-diary-totals', [
            'totals' => array_map(fn ($amount) => ['amount' => $amount, 'incomplete' => false], $food['nutrients']),
            'compact' => true,
        ])
        <flux:text size="sm" class="wrap-anywhere">
            {{ __(FoodCatalog::SOURCES[$source['type']]) }}
            @if (filled($source['reference'])) · {{ $source['reference'] }} @endif
        </flux:text>
        @if (filled($original['reference'] ?? null))
            <flux:text size="sm" class="wrap-anywhere">{{ __('Original source') }} · {{ $original['reference'] }}</flux:text>
        @endif
    </div>

    @if ($portion !== null)
        <div class="space-y-2">
            <flux:heading level="3">{{ __('Saved serving') }}</flux:heading>
            <flux:text class="wrap-anywhere">
                {{ $portionName }} · {{ __('One portion equals :quantity', ['quantity' => FoodCatalog::quantityLabel($portion['equivalent_amount'], $portion['reference_basis']['reference_unit'])]) }}
                @if ($portion['measure_amount'] !== null && $portion['measure_unit'] !== null)
                    · {{ FoodCatalog::quantityLabel($portion['measure_amount'], $portion['measure_unit']) }}
                @endif
            </flux:text>
            @if (filled($portion['source_reference']))
                <flux:text size="sm" class="wrap-anywhere">{{ $portion['source_reference'] }}</flux:text>
            @endif
        </div>
    @endif

    @if (filled($entry->notes))
        <div class="space-y-1">
            <flux:heading level="3">{{ __('Notes') }}</flux:heading>
            <flux:text class="whitespace-pre-line wrap-anywhere">{{ $entry->notes }}</flux:text>
        </div>
    @endif
    <flux:text size="sm">{{ __('Later catalog changes do not change this entry.') }}</flux:text>
    <div class="flex flex-wrap justify-end gap-2">
        <flux:modal.close><flux:button variant="ghost">{{ __('Close') }}</flux:button></flux:modal.close>
        <flux:button :href="route('fitness.nutrition', ['date' => $entry->diary_date->toDateString()])" icon-trailing="chevron-right" wire:navigate>
            {{ __('Open diary') }}
        </flux:button>
    </div>
</div>
