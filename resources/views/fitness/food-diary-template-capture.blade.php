@use('App\Models\FoodDiaryEntry')
@use('App\Support\DateDisplay')
@use('App\Support\FoodCatalog')
@use('Carbon\CarbonImmutable')

@php
    $entries = $this->capturableEntries;
    $selectedIds = array_column($captureSelection, 'id');
@endphp

<form wire:submit="saveMealTemplate" wire:key="diary-template-capture" class="min-w-0 space-y-4">
    <flux:text>{{ __(FoodDiaryEntry::MEALS[$editorBaseline['meal']]) }} · {{ DateDisplay::general(CarbonImmutable::parse($editorBaseline['date'])) }}</flux:text>
    <flux:input wire:model="draft.name" :label="__('Template name')" maxlength="120" required />
    <fieldset class="min-w-0 space-y-2">
        <legend class="text-sm font-medium">{{ __('Select diary entries') }}</legend>
        <flux:text size="sm" role="status">{{ trans_choice(':count entry selected|:count entries selected', count($selectedIds)) }}</flux:text>
        <flux:error name="templateEntries" />
        @if ($entries->isEmpty())
            <flux:text>{{ __('No entries for this meal.') }}</flux:text>
        @else
            <div class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-white/10 dark:border-white/10">
                @foreach ($entries as $entry)
                    <label wire:key="capture-entry-{{ $entry->id }}" class="flex min-w-0 cursor-pointer items-center gap-3 px-3 py-2.5">
                        <input type="checkbox" @checked(in_array($entry->id, $selectedIds, true))
                            wire:change="setTemplateEntry({{ $entry->id }}, '{{ $entry->snapshot() }}', $event.target.checked)"
                            wire:loading.attr="disabled" wire:target="setTemplateEntry"
                            class="size-4 shrink-0 accent-emerald-600" />
                        <span class="min-w-0">
                            <span class="block text-sm font-medium wrap-anywhere">{{ $entry->displayName(app()->getLocale()) }}</span>
                            <span class="block text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">
                                {{ FoodCatalog::quantityLabel($entry->quantity, $entry->quantity_unit) }}
                                @if ($entry->serving_snapshot !== null)
                                    · {{ app()->isLocale('km') ? ($entry->serving_snapshot['name_km'] ?: $entry->serving_snapshot['name']) : $entry->serving_snapshot['name'] }}
                                @endif
                            </span>
                        </span>
                    </label>
                @endforeach
            </div>
            {{ $entries->links() }}
        @endif
    </fieldset>
    <div class="flex flex-wrap justify-end gap-2">
        <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
        <flux:button type="submit" variant="primary" :disabled="$selectedIds === []"
            wire:loading.attr="disabled" wire:target="setTemplateEntry,saveMealTemplate">{{ __('Create template') }}</flux:button>
    </div>
</form>
