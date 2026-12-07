@use('App\Support\DateDisplay')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5"
    x-data="workoutDraftGuard('closeForm', ['calories_kcal', 'protein_g', 'carbohydrates_g', 'fat_g', 'age', 'height', 'weight'])"
    x-on:close.capture="handleEditorClose($event)" x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.nutrition')" wire:navigate>{{ __('Food Diary') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Nutrition Targets') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ __('Nutrition Targets') }}</flux:heading>
        <div class="flex min-w-0 flex-wrap gap-2">
            <flux:button size="sm" class="min-h-10" wire:click="openEstimate" wire:loading.attr="disabled">{{ __('Estimate targets') }}</flux:button>
            <flux:button variant="primary" size="sm" icon="plus" class="min-h-10" wire:click="newRevision" wire:loading.attr="disabled">{{ __('New target revision') }}</flux:button>
        </div>
    </header>

    <flux:card data-current-target class="min-w-0 space-y-3">
        <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
            <flux:heading level="2" size="lg">{{ __('Current daily targets') }}</flux:heading>
            @if ($this->history->total() > 0)
                <flux:button size="sm" variant="ghost" class="min-h-10" wire:click="stopTracking">{{ __('Stop tracking targets') }}</flux:button>
            @endif
        </div>
        @if ($this->current === null)
            <flux:text>{{ __('No nutrition targets are configured.') }}</flux:text>
        @else
            <div class="flex flex-wrap items-center gap-2">
                <flux:text size="sm">{{ __('Targets effective :date', ['date' => DateDisplay::general($this->current->effective_from)]) }}</flux:text>
                <flux:badge size="sm">{{ __($this->current->isEstimated() ? 'Estimated' : 'Manual') }}</flux:badge>
            </div>
            @if ($this->current->isStopped())
                <flux:text>{{ __('Target tracking is off.') }}</flux:text>
            @else
                @include('fitness.nutrition-target-values', ['targetValues' => $this->current->values()])
                @include('fitness.nutrition-estimate-details', ['target' => $this->current])
            @endif
        @endif
    </flux:card>

    <section class="min-w-0 space-y-3" aria-labelledby="target-history-heading">
        <flux:heading level="2" id="target-history-heading" size="lg">{{ __('Target history') }}</flux:heading>
        @forelse ($this->history as $target)
            <flux:card wire:key="target-revision-{{ $target->id }}" data-target-revision="{{ $target->id }}" class="min-w-0 space-y-3 p-4! sm:p-5!">
                <div class="flex min-w-0 flex-wrap items-center gap-2">
                    <flux:heading level="3">
                        {{ __('Targets effective :date', ['date' => DateDisplay::general($target->effective_from)]) }}
                    </flux:heading>
                    @if ($target->id === $this->current?->id)
                        <flux:badge size="sm" color="emerald">{{ __('Current') }}</flux:badge>
                    @endif
                    <flux:badge size="sm">{{ __($target->isEstimated() ? 'Estimated' : 'Manual') }}</flux:badge>
                </div>
                @if ($target->isStopped())
                    <flux:text>{{ __('Target tracking stopped') }}</flux:text>
                @else
                    @include('fitness.nutrition-target-values', ['targetValues' => $target->values()])
                    @include('fitness.nutrition-estimate-details', ['target' => $target])
                @endif
                @if (filled($target->notes))
                    <flux:text size="sm" class="whitespace-pre-line wrap-anywhere">{{ $target->notes }}</flux:text>
                @endif
            </flux:card>
        @empty
            <flux:text>{{ __('Saved revisions will appear here.') }}</flux:text>
        @endforelse
        {{ $this->history->links() }}
    </section>

    <flux:modal name="nutrition-target" :dismissible="false" :escapable="false" :closable="false" data-food-form
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'nutrition-target-heading')"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-xl p-4 sm:p-6">
        @if (($editorBaseline['property'] ?? null) === 'draft')
            @include('fitness.nutrition-target-editor', ['stopping' => $editorBaseline['stopping']])
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-nutrition-target'])
        @endif
    </flux:modal>

    <flux:modal name="nutrition-estimate" :dismissible="false" :escapable="false" :closable="false" data-food-form
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'nutrition-estimate-heading')"
        x-on:estimate-step-changed.window="$nextTick(() => $el.querySelector('dialog[open] #nutrition-estimate-heading')?.focus())"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-xl p-4 sm:p-6">
        @if (($editorBaseline['property'] ?? null) === 'estimateDraft')
            @include('fitness.nutrition-estimate-editor')
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-nutrition-estimate'])
        @endif
    </flux:modal>
</section>
