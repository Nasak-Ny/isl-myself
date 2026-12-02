@use('App\Support\ExerciseClassification', 'Classification')

<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-6">
    <flux:breadcrumbs>
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Dashboard') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Exercise Library') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-1">
            <flux:heading level="1" size="xl">{{ __('Exercise Library') }}</flux:heading>
            <flux:text>{{ __('Browse shared exercises and manage your private exercise catalog.') }}</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="newExercise">{{ __('New exercise') }}</flux:button>
    </header>

    <flux:card class="space-y-4">
        <div role="group" aria-label="{{ __('Filters') }}" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2 lg:col-span-4">
                <flux:input wire:model.live.debounce.400ms="filterInput.search" type="search" icon="magnifying-glass" :label="__('Search exercises')" maxlength="120" />
            </div>
            <flux:select wire:model.live.change="filterInput.source" :label="__('Catalog')">
                <flux:select.option value="all">{{ __('All exercises') }}</flux:select.option>
                <flux:select.option value="shared">{{ __('Shared exercises') }}</flux:select.option>
                <flux:select.option value="personal">{{ __('My exercises') }}</flux:select.option>
                <flux:select.option value="archived">{{ __('Archived exercises') }}</flux:select.option>
            </flux:select>
            <flux:select wire:model.live.change="filterInput.equipment" :label="__('Equipment')">
                <flux:select.option value="">{{ __('Any equipment') }}</flux:select.option>
                @foreach (Classification::EQUIPMENT as $key => $label)
                    <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live.change="filterInput.muscle" :label="__('Muscle group')">
                <flux:select.option value="">{{ __('Any muscle group') }}</flux:select.option>
                @foreach (Classification::MUSCLES as $key => $label)
                    <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live.change="filterInput.role" :label="__('Muscle involvement')">
                <flux:select.option value="any">{{ __('Primary or secondary') }}</flux:select.option>
                <flux:select.option value="primary">{{ __('Primary only') }}</flux:select.option>
                <flux:select.option value="secondary">{{ __('Secondary only') }}</flux:select.option>
            </flux:select>
            <div class="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-4">
                <flux:button type="button" size="sm" variant="ghost" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
                <flux:error name="filterInput" />
            </div>
        </div>
    </flux:card>

    <div class="space-y-3">
        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <p class="text-sm text-zinc-600 dark:text-zinc-400" role="status">{{ trans_choice(':count exercise|:count exercises', $this->results->total()) }}</p>
            @include('fitness.filter-feedback', ['targets' => 'filterInput,resetFilters,gotoPage,nextPage,previousPage', 'pending' => $filtersPending])
        </div>
        @forelse ($this->results as $exercise)
            @include('fitness.exercise-row', ['exercise' => $exercise])
        @empty
            <flux:card class="space-y-2">
                <flux:heading level="2">{{ __('No exercises found') }}</flux:heading>
                <flux:text>{{ match ($filters['source']) {
                    'archived' => __('There are no archived exercises matching these filters.'),
                    'personal' => __('Create a personal exercise or adjust your filters.'),
                    default => __('Try another search or clear your filters.'),
                } }}</flux:text>
            </flux:card>
        @endforelse
        {{ $this->results->links() }}
    </div>

    <flux:modal name="exercise-details" wire:close="closeDetails" class="w-full max-w-2xl">
        @if ($this->selectedExercise !== null)
            <x-exercise-details :exercise="$this->selectedExercise" wire:key="exercise-details-{{ $detailsId }}" />
        @endif
    </flux:modal>

    <flux:modal name="exercise-form" wire:close="closeForm" class="w-full max-w-2xl">
        @if ($formOpen)
            @include('fitness.exercise-form')
        @endif
    </flux:modal>

    <flux:modal name="archive-exercise" wire:close="closeArchive" class="w-full max-w-sm">
        @if ($pendingArchive !== null)
            <div class="space-y-5">
                <div class="space-y-2">
                    <flux:heading size="lg">{{ __('Archive exercise?') }}</flux:heading>
                    <flux:text>{{ __('Archive :exercise? You can restore it from your archived exercises.', ['exercise' => $pendingArchive['name']]) }}</flux:text>
                </div>
                <flux:error name="exercise" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="danger" wire:click="archiveExercise">{{ __('Archive') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
