<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-6" x-data="workoutDraftGuard('closeCreation')"
    x-on:close.capture="handleEditorClose($event)"
    x-on:livewire:navigate.window="guardNavigation($event)"
    x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Dashboard') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Workout Programs') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-1">
            <flux:heading level="1" size="xl">{{ __('Workout Programs') }}</flux:heading>
            <flux:text>{{ __('Build and manage private, reusable workout routines.') }}</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="newProgram">{{ __('New program') }}</flux:button>
    </header>

    <flux:card class="grid min-w-0 items-end gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(9rem,auto)_auto]">
        <flux:input type="search" wire:model.live.debounce.400ms="filterInput.search" icon="magnifying-glass" :label="__('Search programs')" maxlength="120" />
        <flux:select wire:model.live.change="filterInput.status" :label="__('Status')">
            <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
            <flux:select.option value="archived">{{ __('Archived') }}</flux:select.option>
        </flux:select>
        <flux:button size="sm" variant="ghost" class="justify-self-start" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
        <flux:error name="filterInput" />
    </flux:card>

    <div class="space-y-3">
        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <p role="status" class="text-sm text-zinc-600 dark:text-zinc-400">{{ trans_choice(':count program|:count programs', $this->programs->total()) }}</p>
            @include('fitness.filter-feedback', ['targets' => 'filterInput,resetFilters,gotoPage,nextPage,previousPage', 'pending' => $filtersPending])
        </div>
        <flux:error name="program" />
        @forelse ($this->programs as $program)
            <flux:card wire:key="program-{{ $program->id }}" class="flex min-w-0 flex-wrap items-center justify-between gap-4">
                <div class="min-w-0 flex-1 basis-64 space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading level="2" size="lg" class="wrap-anywhere">{{ $program->name }}</flux:heading>
                        @if ($program->archived_at !== null)
                            <flux:badge size="sm">{{ __('Archived') }}</flux:badge>
                        @endif
                    </div>
                    @if ($program->description !== null)
                        <flux:text class="line-clamp-2 wrap-anywhere">{{ $program->description }}</flux:text>
                    @endif
                    <flux:text size="sm">{{ trans_choice(':count workout day|:count workout days', $program->days_count) }} · {{ trans_choice(':count exercise|:count exercises', $program->exercise_entries_count) }}</flux:text>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button :href="route('fitness.programs.show', ['program' => $program])" size="sm" wire:navigate>{{ __('Open program') }}</flux:button>
                    <flux:dropdown position="bottom" align="end">
                        <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :item', ['item' => $program->name])" />
                        <flux:menu>
                            @if ($program->archived_at === null)
                                <flux:menu.item icon="pencil-square" :href="route('fitness.programs.show', ['program' => $program, 'edit' => 1])" wire:navigate>{{ __('Edit program') }}</flux:menu.item>
                                <flux:menu.item icon="archive-box" wire:click="confirmLifecycle({{ $program->id }}, 'archive')">{{ __('Archive') }}</flux:menu.item>
                            @else
                                <flux:menu.item icon="arrow-uturn-left" wire:click="restoreProgram({{ $program->id }}, {{ $program->revision }})">{{ __('Restore') }}</flux:menu.item>
                            @endif
                            <flux:menu.item icon="document-duplicate" wire:click="confirmLifecycle({{ $program->id }}, 'duplicate')">{{ __('Duplicate program') }}</flux:menu.item>
                        </flux:menu>
                    </flux:dropdown>
                </div>
            </flux:card>
        @empty
            <flux:card class="space-y-2">
                <flux:heading level="2">{{ __('No programs found') }}</flux:heading>
                <flux:text>{{ $filters['status'] === 'archived' ? __('There are no archived programs matching these filters.') : __('Create a program or try another search.') }}</flux:text>
            </flux:card>
        @endforelse
        {{ $this->programs->links() }}
    </div>

    <flux:modal name="new-program" :dismissible="false" :escapable="false" :closable="false" data-program-form
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'program-create-title')"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-lg p-4 sm:p-6">
        @if ($creationToken !== null)
            <div wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-5">
                <div class="flex items-start justify-between gap-3">
                    <flux:heading level="2" size="lg" id="program-create-title" tabindex="-1" autofocus>{{ __('New program') }}</flux:heading>
                    <flux:button type="button" size="sm" variant="ghost" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
                </div>
                @include('fitness.workout-program-form', ['creating' => true])
            </div>
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-new-program'])
        @endif
    </flux:modal>

    <flux:modal name="program-lifecycle" wire:close="closeLifecycle" class="w-full max-w-lg">
        @if ($pending !== null)
            <div class="space-y-5">
                <div class="space-y-2">
                    <flux:heading size="lg">{{ $pending['operation'] === 'archive' ? __('Archive program?') : __('Duplicate program?') }}</flux:heading>
                    <flux:text>{{ $pending['operation'] === 'archive'
                        ? __('Archive :program? You can restore it later.', ['program' => $pending['name']])
                        : __('Create an independent copy of :program with all its days and prescriptions.', ['program' => $pending['name']]) }}</flux:text>
                </div>
                <flux:error name="program" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button :variant="$pending['operation'] === 'archive' ? 'danger' : 'primary'" wire:click="runLifecycle">
                        {{ $pending['operation'] === 'archive' ? __('Archive') : __('Duplicate program') }}
                    </flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
