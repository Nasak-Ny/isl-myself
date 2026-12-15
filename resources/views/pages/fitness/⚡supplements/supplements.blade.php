@use('App\Models\Supplement')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5"
    x-data="workoutDraftGuard('closeEditor', ['default_amount', 'amount'])" x-on:close.capture="handleEditorClose($event)"
    x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)"
    x-on:submit.window.capture="guardLanguageSwitch($event)">
    <flux:breadcrumbs class="flex-wrap" :aria-label="__('Breadcrumbs')">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.supplements')" wire:navigate>{{ __('Supplements') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Manage supplements') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ __('Manage supplements') }}</flux:heading>
        <flux:button type="button" variant="primary" icon="plus" class="min-h-10" wire:click="newSupplement"
            wire:loading.attr="disabled" wire:target="newSupplement">{{ __('New supplement') }}</flux:button>
    </header>

    <flux:card class="min-w-0 space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-[minmax(0,1fr)_12rem]">
            <flux:input wire:model.live.debounce.400ms="search" :label="__('Search supplements')" :maxlength="Supplement::NAME_LIMIT" />
            <flux:select wire:model.live.change="status" :label="__('Status')">
                <flux:select.option value="current">{{ __('Active and paused') }}</flux:select.option>
                <flux:select.option value="archived">{{ __('Archived') }}</flux:select.option>
            </flux:select>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:text aria-live="polite">{{ __('Supplements found: :count', ['count' => $this->supplements->total()]) }}</flux:text>
            <flux:button type="button" variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['targets' => 'search,status,clearFilters', 'pending' => $errors->hasAny(['search', 'status'])])
    </flux:card>

    @if ($pendingArchive === null)
        <flux:error name="statusAction" />
    @endif

    @if ($this->supplements->isEmpty())
        <flux:card><flux:text>{{ $appliedSearch === '' && $appliedStatus === 'current'
            ? __('Add a supplement to manage its intake schedule.')
            : __('No supplements match your filters.') }}</flux:text></flux:card>
    @else
        <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10">
            @foreach ($this->supplements as $supplement)
                @include('fitness.supplement-row')
            @endforeach
        </ul>
    @endif
    {{ $this->supplements->links() }}

    @include('fitness.supplement-editor')

    <flux:modal name="archive-supplement" wire:close="cancelArchive" class="w-[calc(100%-2rem)] min-w-0 max-w-md p-4 sm:p-6"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'archive-supplement-heading')">
        @if ($pendingArchive !== null)
            <div class="space-y-4">
                <flux:heading id="archive-supplement-heading" level="2" size="lg">{{ __('Archive supplement?') }}</flux:heading>
                <flux:text class="wrap-anywhere">{{ __('Archive :name now? Saved intakes stay in history. Any unchecked slots today and pending schedule changes will be cleared.', ['name' => $pendingArchive['name']]) }}</flux:text>
                <flux:error name="statusAction" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button type="button" variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="button" variant="danger" wire:click="archiveSupplement" wire:loading.attr="disabled"
                        wire:target="archiveSupplement">{{ __('Archive') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
