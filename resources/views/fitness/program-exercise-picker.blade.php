@use('App\Support\ExerciseClassification', 'Classification')

<div class="space-y-3">
    @include('fitness.exercise-catalog-filters', ['includeArchived' => false])
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <p role="status" class="text-sm text-zinc-600 dark:text-zinc-400">{{ trans_choice(':count exercise|:count exercises', $this->exerciseOptions->total()) }}</p>
        @include('fitness.filter-feedback', ['targets' => 'filterInput,resetFilters,gotoPage,nextPage,previousPage', 'pending' => $filtersPending])
    </div>
    <ul class="divide-y divide-zinc-200 dark:divide-white/10">
        @forelse ($this->exerciseOptions as $option)
            <li wire:key="picker-exercise-{{ $option->id }}" class="flex min-w-0 flex-wrap items-center justify-between gap-2 py-3">
                <div class="min-w-0 flex-1 basis-40 space-y-1">
                    <flux:heading class="wrap-anywhere">{{ $option->displayName(app()->getLocale()) }}</flux:heading>
                    <flux:text size="sm" class="wrap-anywhere">{{ __(Classification::EQUIPMENT[$option->equipment_type]) }} · {{ $option->muscles->where('role', 'primary')->map(fn ($muscle) => __(Classification::MUSCLES[$muscle->muscle_key]))->implode(' · ') }}</flux:text>
                </div>
                <div class="flex flex-wrap items-center gap-1">
                    <flux:button size="sm" variant="ghost" wire:click="showCatalogDetails({{ $option->id }})" :aria-label="__('View details for :exercise', ['exercise' => $option->displayName(app()->getLocale())])">{{ __('View details') }}</flux:button>
                    @if (in_array($option->id, $this->addedExerciseIds, true))
                        <flux:badge size="sm">{{ __('Already added') }}</flux:badge>
                    @else
                        <flux:button size="sm" wire:click="chooseExercise({{ $option->id }})" :aria-label="__('Choose :exercise', ['exercise' => $option->displayName(app()->getLocale())])">{{ __('Choose') }}</flux:button>
                    @endif
                </div>
            </li>
        @empty
            <li class="py-3"><flux:text>{{ __('No exercises found') }}. {{ __('Try another search or clear your filters.') }}</flux:text></li>
        @endforelse
    </ul>
    {{ $this->exerciseOptions->links() }}
</div>
