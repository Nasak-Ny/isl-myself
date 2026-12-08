@use('App\Support\SharedCatalog')
@use('App\Support\ExerciseClassification', 'Classification')
@use('App\Support\FoodCatalog')
@use('App\Support\SharedFoodIllustration')
@use('App\Models\Exercise')
@use('App\Models\Food')
@use('App\Models\FoodServing')

@php
    $parent = $this->parentFood;
    $newLabel = match ($catalog) {
        SharedCatalog::Exercise => __('New exercise'),
        SharedCatalog::Food => __('New food'),
        SharedCatalog::Serving => __('New serving'),
    };
@endphp

<section class="min-w-0 space-y-5"
    x-data="workoutDraftGuard('closeEditor', ['reference_amount', 'calories_kcal', 'protein_g', 'carbohydrates_g', 'fat_g', 'equivalent_amount', 'measure_amount'])"
    x-on:close.capture="handleEditorClose($event)" x-on:livewire:navigate.window="guardNavigation($event)"
    x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('admin.index')">{{ __('Administration') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ $catalog->label() }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex min-w-0 flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 space-y-1">
            <flux:heading level="1" size="xl" class="wrap-anywhere">{{ $catalog->label() }}</flux:heading>
            @if ($parent !== null)
                <flux:text class="wrap-anywhere">{{ $parent->displayName(app()->getLocale()) }}</flux:text>
                <flux:link :href="route('admin.servings.index')">{{ __('All shared foods') }}</flux:link>
            @endif
        </div>
        @if ($parent?->archived_at !== null)
            <flux:badge color="zinc">{{ __('Parent food archived') }}</flux:badge>
        @else
            <flux:button variant="primary" icon="plus" :wire:click="$catalog === SharedCatalog::Serving && $parent === null ? 'chooseFood' : 'openEditor'">{{ $newLabel }}</flux:button>
        @endif
    </header>

    <flux:card class="min-w-0 space-y-3 p-4!">
        <div class="grid min-w-0 gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <flux:input type="search" icon="magnifying-glass" wire:model.live.debounce.400ms="filterInput.search" :label="__('Search catalog')" maxlength="120" />
            @foreach ($catalog->filters() as $key => $choices)
                <flux:select :wire:model.live="'filterInput.'.$key" :label="__(match ($key) {
                    'equipment_type' => 'Equipment',
                    'muscle' => 'Muscle group',
                    'tracking_mode' => 'Tracking mode',
                    'category' => 'Category',
                    'source_type' => 'Source type',
                    'estimated' => 'Estimated values',
                    'status' => 'Status',
                })">
                    <flux:select.option value="">{{ __('All') }}</flux:select.option>
                    @foreach ($choices as $value => $label)
                        <flux:select.option :value="$value">{{ __($label) }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:text size="sm" role="status">{{ trans_choice(':count result|:count results', $this->results->total()) }}</flux:text>
            <flux:button size="sm" variant="ghost" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['targets' => 'filterInput,resetFilters,gotoPage,nextPage,previousPage', 'pending' => $errors->has('filterInput.*')])
    </flux:card>

    <div class="grid min-w-0 gap-3 lg:grid-cols-2">
        @forelse ($this->results as $record)
            @php
                $isArchived = $record->archived_at !== null;
                $parentArchived = $record instanceof FoodServing && $record->food->archived_at !== null;
                $display = $record->displayName(app()->getLocale());
            @endphp
            <flux:card wire:key="catalog-{{ $catalog->value }}-{{ $record->id }}" class="min-w-0 space-y-3 p-4!"
                data-catalog-id="{{ $record->id }}">
                <header class="flex min-w-0 items-start justify-between gap-2">
                    @if ($record instanceof Food)
                        <x-food-image :food="$record" size="compact" :wire:key="'catalog-image-'.$record->id.'-'.hash('sha256', $record->illustrationPath() ?? '')" />
                    @endif
                    <div class="min-w-0 flex-1 space-y-1">
                        <flux:heading level="2" class="wrap-anywhere">{{ $display }}</flux:heading>
                        @if ($display !== $record->name)
                            <flux:text size="sm" lang="en" class="wrap-anywhere">{{ $record->name }}</flux:text>
                        @elseif (filled($record->name_km) && $display !== $record->name_km)
                            <flux:text size="sm" lang="km" class="wrap-anywhere">{{ $record->name_km }}</flux:text>
                        @endif
                    </div>
                    <flux:dropdown align="end">
                        <flux:button variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :item', ['item' => $display])" />
                        <flux:menu>
                            @unless ($parentArchived)
                                <flux:menu.item icon="pencil-square" wire:click="openEditor({{ $record->id }})">{{ __('Edit') }}</flux:menu.item>
                            @endunless
                            @if ($record instanceof Food)
                                <flux:menu.item icon="information-circle" wire:click="showDetails({{ $record->id }})">{{ __('View details') }}</flux:menu.item>
                                <flux:menu.item icon="photo" wire:click="openImage({{ $record->id }})">{{ __('Food illustration') }}</flux:menu.item>
                            @endif
                            @if (! $isArchived || ! $parentArchived)
                                <flux:menu.item :icon="$isArchived ? 'arrow-uturn-left' : 'archive-box'"
                                    wire:click="reviewStatus({{ $record->id }}, {{ $isArchived ? 'false' : 'true' }})">{{ $isArchived ? __('Restore') : __('Archive') }}</flux:menu.item>
                            @endif
                        </flux:menu>
                    </flux:dropdown>
                </header>

                <div class="flex flex-wrap gap-1.5">
                    <flux:badge size="sm" :color="$isArchived ? 'zinc' : 'emerald'">{{ $isArchived ? __('Archived') : __('Active') }}</flux:badge>
                    @if ($parentArchived)
                        <flux:badge size="sm" color="zinc">{{ __('Parent food archived') }}</flux:badge>
                    @endif
                    @if (! $record instanceof Exercise && $record->is_estimated)
                        <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
                    @endif
                </div>

                @if ($record instanceof Exercise)
                    <flux:text size="sm" class="wrap-anywhere">
                        {{ __(Classification::EQUIPMENT[$record->equipment_type]) }} · {{ __(Classification::TRACKING[$record->tracking_mode]) }}
                        · {{ $record->load_convention === null ? __('No load convention') : __(Classification::LOADS[$record->load_convention]['label']) }}
                    </flux:text>
                    <dl class="grid min-w-0 gap-2 sm:grid-cols-2">
                        @foreach (['primary' => 'Primary muscles', 'secondary' => 'Secondary muscles'] as $role => $label)
                            <div class="min-w-0">
                                <dt class="text-xs font-medium text-zinc-600 dark:text-zinc-400">{{ __($label) }}</dt>
                                <dd class="text-sm wrap-anywhere">{{ $record->muscles->where('role', $role)->map(fn ($muscle) => __(Classification::MUSCLES[$muscle->muscle_key]))->implode(', ') ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @elseif ($record instanceof Food)
                    <flux:text size="sm" class="wrap-anywhere">{{ __(FoodCatalog::CATEGORIES[$record->category]) }} @if (filled($record->brand)) · {{ $record->brand }} @endif</flux:text>
                    @include('fitness.food-nutrients', ['food' => $record])
                    @include('admin.catalog-food-source', ['food' => $record])
                @else
                    <flux:text size="sm" class="wrap-anywhere">{{ $record->food->displayName(app()->getLocale()) }}</flux:text>
                    <dl class="space-y-1 text-sm wrap-anywhere">
                        <div><dt class="inline font-medium">{{ __('Equivalent amount') }}</dt> <dd class="inline">{{ FoodCatalog::quantityLabel($record->equivalent_amount, $record->reference_unit) }}</dd></div>
                        <div><dt class="inline font-medium">{{ __('Reference amount') }}</dt> <dd class="inline">{{ FoodCatalog::quantityLabel($record->reference_amount, $record->reference_unit) }}
                            @if (filled($record->reference_label)) · {{ $record->reference_label }} @endif</dd></div>
                        @if ($record->measure_amount !== null)
                            <div><dt class="inline font-medium">{{ __('Food-specific measurement') }}</dt> <dd class="inline">{{ FoodCatalog::quantityLabel($record->measure_amount, $record->measure_unit) }}</dd></div>
                        @endif
                    </dl>
                    @if (filled($record->source_reference))
                        <flux:text size="sm" class="wrap-anywhere">{{ $record->source_reference }}</flux:text>
                    @endif
                    @unless ($record->isCompatibleWith($record->food))
                        <flux:badge size="sm" color="amber">{{ __('Reference review') }}</flux:badge>
                    @endunless
                @endif
            </flux:card>
        @empty
            <flux:card class="space-y-1 lg:col-span-2">
                <flux:heading level="2">{{ __('No matching catalog records') }}</flux:heading>
                <flux:text>{{ __('Try another search or clear the filters.') }}</flux:text>
            </flux:card>
        @endforelse
    </div>
    {{ $this->results->links() }}

    @php
        $heading = match ($catalog) {
            SharedCatalog::Exercise => 'exercise-form-heading',
            SharedCatalog::Food => 'food-form-heading',
            SharedCatalog::Serving => 'serving-form-heading',
        };
    @endphp
    <flux:modal name="catalog-form" :dismissible="false" :escapable="false" :closable="false" data-food-form
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', @js($heading))"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-2xl p-4 sm:p-6">
        @if ($editorBaseline !== null)
            @include(match ($catalog) {
                SharedCatalog::Exercise => 'fitness.exercise-form',
                SharedCatalog::Food => 'fitness.food-form',
                SharedCatalog::Serving => 'fitness.food-serving-form',
            }, ['baseline' => $editorBaseline, 'editingId' => $editorBaseline['id'], 'sharedEditor' => true])
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-catalog-form'])
        @endif
    </flux:modal>

    <flux:modal name="catalog-status" wire:close="closeStatus" class="w-[calc(100%-2rem)] min-w-0 max-w-lg"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'catalog-status-heading')">
        @if ($statusReview !== null)
            <div class="space-y-4">
                <flux:heading id="catalog-status-heading" level="2" size="lg">{{ $statusReview['archive'] ? __('Archive catalog record?') : __('Restore catalog record?') }}</flux:heading>
                <flux:text class="wrap-anywhere">{{ $statusReview['name'] }}</flux:text>
                @if ($statusReview['archive'])
                    <flux:text size="sm">{{ __('Archiving hides this record from new selections and preserves existing history.') }}</flux:text>
                @endif
                <flux:error name="catalog" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button :variant="$statusReview['archive'] ? 'danger' : 'primary'" wire:click="confirmStatus" wire:loading.attr="disabled" wire:target="confirmStatus">
                        {{ $statusReview['archive'] ? __('Archive') : __('Restore') }}
                    </flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    @if ($catalog === SharedCatalog::Serving)
        <flux:modal name="catalog-parent" wire:close="closeParentPicker" class="w-[calc(100%-2rem)] min-w-0 max-w-lg"
            x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'catalog-parent-heading')">
            @if ($selectingParent)
                <div class="space-y-4">
                    <flux:heading id="catalog-parent-heading" level="2" size="lg">{{ __('Choose a shared food') }}</flux:heading>
                    <flux:input type="search" wire:model.live.debounce.400ms="parentSearch" :label="__('Search shared foods')" maxlength="120" autofocus />
                    <div class="max-h-64 space-y-1 overflow-auto" aria-live="polite">
                        @forelse ($this->parentChoices as $food)
                            <flux:button wire:key="serving-parent-{{ $food->id }}" wire:click="openEditor(null, {{ $food->id }})"
                                variant="ghost" class="h-auto! w-full justify-start! py-2! text-start wrap-anywhere whitespace-normal!">{{ $food->displayName(app()->getLocale()) }}</flux:button>
                        @empty
                            <flux:text size="sm">{{ __('No foods found') }}</flux:text>
                        @endforelse
                    </div>
                </div>
            @endif
        </flux:modal>
    @endif

    @if ($catalog === SharedCatalog::Food)
        @include('admin.catalog-food-dialogs')
    @endif
</section>
