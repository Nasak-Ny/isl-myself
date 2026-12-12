@use('App\Models\FoodDiaryEntry')
@use('App\Support\DateDisplay')
@use('App\Support\FoodCatalog')
@use('App\Support\FoodDiaryTotals')

@php
    $snapshot = $entry->recipe_snapshot;
@endphp

<div class="min-w-0 space-y-4">
    <div class="min-w-0 space-y-1">
        <flux:heading level="2" size="lg" id="history-entry-heading" class="wrap-anywhere">{{ $snapshot['name'] }}</flux:heading>
        <flux:text size="sm">
            <time datetime="{{ $entry->diary_date->toDateString() }}">{{ DateDisplay::general($entry->diary_date) }}</time>
            · {{ __(FoodDiaryEntry::MEALS[$entry->meal_type]) }}
        </flux:text>
    </div>
    <div class="space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
        <div class="flex flex-wrap items-center gap-2">
            <flux:heading level="3">{{ __('Logged nutrition') }} · {{ FoodCatalog::quantityLabel($entry->quantity, 'serving') }}</flux:heading>
            @if ($entry->is_estimated)
                <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
            @endif
        </div>
        @include('fitness.food-diary-totals', ['totals' => FoodDiaryTotals::forEntry($entry)['nutrients'], 'compact' => true])
    </div>
    <div class="min-w-0 space-y-2">
        <flux:heading level="3">{{ __('Saved recipe') }}</flux:heading>
        <div class="flex flex-wrap items-center gap-2">
            <flux:text>{{ __('Makes :servings', ['servings' => FoodCatalog::quantityLabel($snapshot['serving_yield'], 'serving')]) }}</flux:text>
            @if ($snapshot['is_yield_estimated'])
                <flux:badge size="sm" color="amber">{{ __('Estimated yield') }}</flux:badge>
            @endif
        </div>
        <ul class="divide-y divide-zinc-200 dark:divide-white/10" aria-label="{{ __('Ingredients') }}">
            @foreach ($snapshot['ingredients'] as $ingredient)
                <li class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-2 text-sm">
                    <span class="min-w-0 wrap-anywhere">{{ app()->isLocale('km') && filled($ingredient['name_km']) ? $ingredient['name_km'] : $ingredient['name'] }}</span>
                    <flux:text size="sm" class="wrap-anywhere">
                        {{ FoodCatalog::quantityLabel($ingredient['quantity'], $ingredient['quantity_unit']) }}
                        @if ($ingredient['serving'] !== null)
                            · {{ app()->isLocale('km') && filled($ingredient['serving']['name_km']) ? $ingredient['serving']['name_km'] : $ingredient['serving']['name'] }}
                        @endif
                    </flux:text>
                </li>
            @endforeach
        </ul>
    </div>
    @if (filled($entry->notes))
        <div class="space-y-1">
            <flux:heading level="3">{{ __('Notes') }}</flux:heading>
            <flux:text class="whitespace-pre-line wrap-anywhere">{{ $entry->notes }}</flux:text>
        </div>
    @endif
    <div class="flex justify-end">
        <flux:modal.close><flux:button variant="ghost">{{ __('Close') }}</flux:button></flux:modal.close>
    </div>
</div>
