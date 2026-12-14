@use('App\Models\CardioActivity')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5"
    x-data="workoutDraftGuard('closeEditor', ['minutes', 'seconds', 'distance', 'activity_count', 'intensity'])"
    x-on:close.capture="handleEditorClose($event)" x-on:livewire:navigate.window="guardNavigation($event)"
    x-on:beforeunload.window="guardUnload($event)">
    @include('fitness.cardio-breadcrumbs', ['page' => __('Cardio history')])

    <header class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ __('Cardio history') }}</flux:heading>
        <flux:button :href="route('fitness.workouts.cardio.analytics')" icon="chart-bar" class="min-h-10" wire:navigate>
            {{ __('Cardio analytics') }}
        </flux:button>
    </header>

    <flux:card class="space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @include('fitness.workout-history-date-filters')
            <flux:select wire:model.live.change="filterInput.activity_type" :label="__('Activity type')">
                <flux:select.option value="">{{ __('All activities') }}</flux:select.option>
                @foreach (CardioActivity::TYPES as $key => $label)
                    <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live.change="filterInput.intensity" :label="__('Perceived intensity')">
                <flux:select.option value="">{{ __('All intensities') }}</flux:select.option>
                <flux:select.option value="missing">{{ __('Not recorded') }}</flux:select.option>
                @foreach (range(1, 10) as $rating)
                    <flux:select.option :value="$rating">{{ $rating }}/10</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <flux:error name="filterInput" />
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
            <flux:text aria-live="polite">{{ __('Activities found: :count', ['count' => $this->activities->total()]) }}</flux:text>
            <flux:button type="button" variant="ghost" size="sm" wire:click="resetFilters" wire:loading.attr="disabled"
                wire:target="filterInput, resetFilters">{{ __('Clear filters') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['pending' => $filtersPending, 'targets' => 'filterInput, resetFilters'])
    </flux:card>

    @include('fitness.cardio-activity-list', ['emptyMessage' => __('No cardio activities match your filters.')])
    @include('fitness.cardio-activity-dialogs')
</section>
