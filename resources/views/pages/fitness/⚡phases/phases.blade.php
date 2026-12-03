
<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6 sm:gap-8" @if ($openShortcut) wire:init="newPhase" @endif>
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Fitness phases') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <section aria-labelledby="fitness-phases-heading" class="flex min-w-0 flex-col gap-4 rounded-3xl border border-emerald-100 bg-emerald-50 p-6 sm:flex-row sm:items-center sm:gap-6 sm:p-9 dark:border-emerald-400/15 dark:bg-[#123427]">
        <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white text-emerald-700 sm:size-14 dark:bg-white/10 dark:text-emerald-200">
            <flux:icon.rectangle-stack class="size-6" aria-hidden="true" />
        </div>
        <div class="min-w-0 flex-1">
            <h1 id="fitness-phases-heading" class="text-3xl leading-tight font-semibold wrap-anywhere text-emerald-950 sm:text-4xl dark:text-white">{{ __('Fitness phases') }}</h1>
            <p class="mt-2 text-sm leading-relaxed text-emerald-900 sm:text-base dark:text-emerald-50/90">{{ __('Record your fitness focus over time and link goals to a phase when it helps.') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($this->analyticsVisible)
                <flux:button :href="route('fitness.body-progress.analytics', ['tab' => 'phases'])"
                    wire:navigate variant="ghost" icon="chart-bar">{{ __('Phase analytics') }}</flux:button>
            @endif
            @if ($this->currentPhase === null)
                <flux:button wire:click="newPhase" variant="primary" icon="plus">{{ __('Start phase') }}</flux:button>
            @endif
        </div>
    </section>

    <div role="group" aria-label="{{ __('Phase views') }}" class="flex flex-wrap gap-2">
        <flux:button wire:click="selectView('current')" :variant="$selectedView === 'current' ? 'filled' : 'ghost'" :aria-pressed="$selectedView === 'current' ? 'true' : 'false'" size="sm">
            {{ __('Current phase') }}
        </flux:button>
        <flux:button wire:click="selectView('history')" :variant="$selectedView === 'history' ? 'filled' : 'ghost'" :aria-pressed="$selectedView === 'history' ? 'true' : 'false'" size="sm">
            {{ __('History') }}
        </flux:button>
    </div>

    @if ($selectedView === 'current')
        @if ($this->currentPhase === null)
            <flux:card class="flex flex-col items-start gap-2">
                <flux:heading level="2">{{ __('No active phase') }}</flux:heading>
                <flux:text>{{ __('Start a phase when you want to record a fitness focus. Linking goals is optional.') }}</flux:text>
            </flux:card>
        @else
            <div class="grid min-w-0 items-start gap-4 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
                @include('fitness.phase-card', ['phase' => $this->currentPhase, 'localDate' => $this->today])

                <flux:card class="flex min-w-0 flex-col gap-3 border-zinc-200/80! dark:border-white/10!">
                    <flux:heading level="2" size="lg">{{ __('Linked goals') }}</flux:heading>
                    @include('fitness.phase-goals', ['goals' => $this->currentGoals, 'context' => 'current', 'action' => null, 'empty' => __('No goals linked to this phase.')])
                </flux:card>
            </div>
        @endif
    @else
        <div class="flex min-w-0 flex-col gap-4">
            @unless ($this->phases->isEmpty())
                <flux:text size="sm" class="leading-relaxed text-zinc-600 dark:text-zinc-400">{{ __('The start date is included. The end date is the first day outside the phase.') }}</flux:text>
            @endunless

            <div class="grid min-w-0 gap-4 lg:grid-cols-2">
                @forelse ($this->phases as $phase)
                    @include('fitness.phase-card', ['phase' => $phase, 'localDate' => $this->today])
                @empty
                    <flux:card class="flex flex-col items-start gap-2 lg:col-span-2">
                        <flux:heading level="2">{{ __('No ended phases yet') }}</flux:heading>
                        <flux:text>{{ __('Phases appear here after you end them.') }}</flux:text>
                    </flux:card>
                @endforelse
            </div>
            @if ($this->phases->hasPages())
                {{ $this->phases->links(data: ['scrollTo' => false]) }}
            @endif
        </div>
    @endif

    <flux:modal name="fitness-phase-form" class="w-full max-w-xl">
        @include('fitness.phase-form')
    </flux:modal>

    <flux:modal name="end-fitness-phase" class="w-full max-w-lg">
        <form wire:submit="endPhase" class="flex flex-col gap-4">
            <div class="flex flex-col gap-2">
                <flux:heading level="2" size="lg">{{ __('End this phase?') }}</flux:heading>
                <flux:text>{{ __('Its details and linked goals will stay in your history.') }}</flux:text>
            </div>
            <flux:input wire:model="endDate" type="date" :label="__('End date')" />
            <flux:text size="sm" class="leading-relaxed text-zinc-600 dark:text-zinc-400">
                {{ __('The end date is the first day outside the phase. A new phase can start that day.') }}
            </flux:text>

            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('End phase') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="fitness-phase-goals" wire:close="closeGoals" class="w-full max-w-xl">
        <div class="flex min-w-0 flex-col gap-5">
            <div class="flex flex-col gap-2">
                <flux:heading level="2" size="lg">{{ __('Manage goals') }}</flux:heading>
                <flux:text>{{ __('Link active or paused fitness goals to organize them with this phase.') }}</flux:text>
            </div>
            <flux:error name="goalAssociation" />

            @if ($this->managedGoals !== null && $this->availableGoals !== null)
                <section class="flex min-w-0 flex-col gap-2">
                    <flux:heading level="3">{{ __('Linked goals') }}</flux:heading>
                    @include('fitness.phase-goals', ['goals' => $this->managedGoals, 'context' => 'managed', 'action' => 'unlink', 'empty' => __('No goals linked to this phase.')])
                </section>
                <flux:separator />
                <section class="flex min-w-0 flex-col gap-2">
                    <flux:heading level="3">{{ __('Available goals') }}</flux:heading>
                    @include('fitness.phase-goals', ['goals' => $this->availableGoals, 'context' => 'available', 'action' => 'link', 'empty' => __('No other active or paused goals are available to link.')])
                </section>
            @endif
        </div>
    </flux:modal>

    <flux:modal name="fitness-phase-history" wire:close="closeHistory" class="w-full max-w-xl">
        @if ($this->historicalPhase)
            <div class="flex min-w-0 flex-col gap-4">
                <div class="flex min-w-0 flex-col gap-1">
                    <flux:heading level="2" size="lg" class="wrap-anywhere">{{ $this->historicalPhase->title }}</flux:heading>
                    <flux:text>{{ __(\App\Models\FitnessPhase::TYPES[$this->historicalPhase->type]['label']) }}</flux:text>
                </div>
                @include('fitness.phase-dates', ['phase' => $this->historicalPhase, 'localDate' => $this->today])
                @if ($this->analyticsVisible)
                    <flux:button :href="route('fitness.body-progress.analytics', ['tab' => 'phases', 'phase' => $this->historicalPhase->id])"
                        wire:navigate variant="ghost" size="sm" icon="chart-bar" class="self-start">{{ __('Phase analytics') }}</flux:button>
                @endif
                @if ($this->historicalPhase->notes !== null)
                    <flux:text class="leading-relaxed wrap-anywhere whitespace-pre-wrap">{{ $this->historicalPhase->notes }}</flux:text>
                @endif
                <section class="flex min-w-0 flex-col gap-2 border-t border-zinc-100 pt-4 dark:border-white/10">
                    <flux:heading level="3">{{ __('Linked goals') }}</flux:heading>
                    <flux:text size="sm" class="leading-relaxed text-zinc-600 dark:text-zinc-400">{{ __('Goal statuses reflect their current state.') }}</flux:text>
                    @include('fitness.phase-goals', ['goals' => $this->historicalGoals, 'context' => 'history', 'action' => null, 'empty' => __('No goals linked to this phase.')])
                </section>
            </div>
        @endif
    </flux:modal>
</div>
