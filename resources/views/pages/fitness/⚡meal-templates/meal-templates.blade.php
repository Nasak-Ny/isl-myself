
<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6">
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.nutrition')" wire:navigate>{{ __('Food Diary') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Meal Templates') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ __('Meal Templates') }}</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="newTemplate">{{ __('Create template') }}</flux:button>
    </header>

    <div class="grid min-w-0 items-end gap-3 sm:grid-cols-[minmax(0,1fr)_12rem_auto]">
        <flux:input wire:model.live.debounce.400ms="search" :label="__('Search templates')" maxlength="120" />
        <flux:select wire:model.live="status" :label="__('Status')">
            <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
            <flux:select.option value="archived">{{ __('Archived') }}</flux:select.option>
        </flux:select>
        <flux:button variant="ghost" wire:click="clearFilters" class="justify-self-start">{{ __('Clear filters') }}</flux:button>
    </div>

    @include('fitness.filter-feedback', ['targets' => 'search,status,clearFilters,gotoPage,nextPage,previousPage', 'pending' => $errors->hasAny(['search', 'status'])])

    <ul class="divide-y divide-zinc-200 border-y border-zinc-200 dark:divide-white/10 dark:border-white/10">
        @forelse ($this->templates as $template)
            <li wire:key="meal-template-{{ $template->id }}" class="flex min-w-0 flex-wrap items-center justify-between gap-2 py-4">
                <div class="min-w-0">
                    <flux:heading level="2" class="wrap-anywhere">{{ $template->name }}</flux:heading>
                    <flux:text size="sm">{{ trans_choice(':count food|:count foods', $template->items_count) }}</flux:text>
                </div>
                <flux:button size="sm" variant="subtle" :href="route('fitness.nutrition.templates.show', ['templateId' => $template->id])"
                    :aria-label="__('Open template :name', ['name' => $template->name])" wire:navigate>{{ __('Open template') }}</flux:button>
            </li>
        @empty
            <li class="py-4"><flux:text>{{ __('No meal templates found.') }}</flux:text></li>
        @endforelse
    </ul>
    {{ $this->templates->links() }}

    <div x-data="workoutDraftGuard('closeForm')" x-on:close.capture="handleEditorClose($event)"
        x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
        <flux:modal name="new-meal-template" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
            x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'new-meal-template-heading')"
            x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
            class="w-[calc(100%-2rem)] min-w-0 max-w-lg p-4 sm:p-6">
            @if ($editorBaseline !== null)
                <form wire:submit="createTemplate" wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-4">
                    <flux:heading id="new-meal-template-heading" level="2" size="lg" tabindex="-1" autofocus>{{ __('Create template') }}</flux:heading>
                    <flux:input wire:model="draft.name" :label="__('Template name')" maxlength="120" required />
                    <div class="flex flex-wrap justify-end gap-2">
                        <flux:button type="button" variant="ghost" x-on:click="requestDiscard()">{{ __('Cancel') }}</flux:button>
                        <flux:button variant="primary" type="submit">{{ __('Create template') }}</flux:button>
                    </div>
                </form>
                @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-new-meal-template'])
            @endif
        </flux:modal>
    </div>
</div>
