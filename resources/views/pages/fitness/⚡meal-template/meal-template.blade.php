

@php
    $template = $this->template;
    $archived = $template->archived_at !== null;
    $stale = $template->revision !== $revision;
    $canEdit = !$archived && !$stale;
    $canSort = $canEdit && $template->items->count() > 1;
@endphp

<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6" x-data="workoutDraftGuard('closeForm', ['draft.quantity'])"
    x-on:close.capture="handleEditorClose($event)" x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.nutrition')" wire:navigate>{{ __('Food Diary') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.nutrition.templates')" wire:navigate>{{ __('Meal Templates') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page" class="wrap-anywhere">{{ $template->name }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 flex-wrap items-center gap-2">
            <flux:heading level="1" size="xl" class="wrap-anywhere">{{ $template->name }}</flux:heading>
            @if ($archived)
                <flux:badge size="sm">{{ __('Archived') }}</flux:badge>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($canEdit)
                <flux:button variant="ghost" wire:click="editName">{{ __('Edit name') }}</flux:button>
                <flux:button variant="primary" icon="plus" wire:click="addItem">{{ __('Add food') }}</flux:button>
            @elseif ($archived && !$stale)
                <flux:button variant="primary" wire:click="restore">{{ __('Restore template') }}</flux:button>
            @endif
            @unless ($stale)
                <flux:dropdown align="end">
                    <flux:button variant="ghost" square icon="ellipsis-horizontal" :aria-label="__('Template actions')" />
                    <flux:menu>
                        <flux:menu.item wire:click="duplicate">{{ __('Duplicate template') }}</flux:menu.item>
                        @unless ($archived)
                            <flux:menu.item wire:click="archive" wire:confirm="{{ __('Archive this meal template?') }}">{{ __('Archive template') }}</flux:menu.item>
                        @endunless
                    </flux:menu>
                </flux:dropdown>
            @endunless
        </div>
    </header>

    @if ($stale)
        <div role="status" class="flex flex-wrap items-center gap-2">
            <flux:text>{{ __('This template changed elsewhere. Reload it before saving.') }}</flux:text>
            <flux:button size="sm" x-on:click="requestDiscard('reloadTemplate')">{{ __('Reload template') }}</flux:button>
        </div>
    @endif
    <flux:error name="template" />

    @if ($this->totals['count'] > 0)
        <flux:card class="space-y-3">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading level="2">{{ __('Template nutrition') }}</flux:heading>
                @if ($this->totals['estimated'])
                    <flux:badge size="sm" color="amber">{{ __('Estimated') }}</flux:badge>
                @endif
            </div>
            @include('fitness.food-diary-totals', ['totals' => $this->totals['nutrients'], 'compact' => false])
        </flux:card>
    @endif

    @include('fitness.food-portion-list', [
        'items' => $template->items,
        'listLabel' => __('Template foods'),
        'reloadAction' => 'reloadTemplate',
        'reloadLabel' => __('Reload template'),
        'orderError' => __('The order could not be confirmed. Reload the template to check the saved order.'),
        'editLabel' => __('Edit item'),
        'removeLabel' => __('Remove item'),
        'removePrompt' => __('Remove this food from the template?'),
        'emptyLabel' => __('This template has no foods yet.'),
    ])

    <flux:modal name="meal-template-editor" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'meal-template-editor-heading')"
        x-on:meal-template-editor-step.window="$nextTick(() => $el.querySelector('[data-template-editor-heading]')?.focus())"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-2xl p-4 sm:p-6">
        @if ($editorBaseline !== null)
            <div wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <flux:heading level="2" size="lg" id="meal-template-editor-heading" data-template-editor-heading tabindex="-1" autofocus>
                        {{ $editorBaseline['mode'] === 'name' ? __('Edit name') : ($choosingFood ? __('Select food') : __('Edit item')) }}
                    </flux:heading>
                    <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
                </div>
                <flux:error name="template" />
                @if ($stale)
                    <flux:button size="sm" x-on:click="requestDiscard('reloadTemplate')">{{ __('Reload template') }}</flux:button>
                @endif
                @if ($editorBaseline['mode'] === 'name')
                    <form wire:submit="save" class="space-y-4">
                        <flux:input wire:model="draft.name" :label="__('Template name')" maxlength="120" required />
                        <div class="flex flex-wrap justify-end gap-2">
                            <flux:button type="button" variant="ghost" x-on:click="requestDiscard()">{{ __('Cancel') }}</flux:button>
                            <flux:button variant="primary" type="submit" :disabled="$stale">{{ __('Save') }}</flux:button>
                        </div>
                    </form>
                @elseif ($choosingFood)
                    @include('fitness.food-diary-picker')
                @else
                    @include('fitness.meal-template-item-editor')
                @endif
            </div>
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-meal-template'])
        @endif
    </flux:modal>
</div>
