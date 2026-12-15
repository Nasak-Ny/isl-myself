@use('App\Support\DateDisplay')

<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-5" x-data="habitChecklist"
    data-habit-changed="{{ __('The checklist changed. Review the saved state and try again.') }}"
    data-habit-save-error="{{ __('Could not save this check-in. Try again.') }}"
    x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs class="flex-wrap" :aria-label="__('Breadcrumbs')">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Habits') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
        <div class="min-w-0 space-y-1">
            <flux:heading level="1" size="xl">{{ __('Habits') }}</flux:heading>
            <flux:text size="sm">{{ __('Today') }} · <time datetime="{{ $today->toDateString() }}">{{ DateDisplay::general($today) }}</time></flux:text>
        </div>
        <div class="flex min-w-0 flex-wrap gap-2">
            <flux:button :href="route('habits.history')" icon="clock" class="min-h-10" wire:navigate>{{ __('Habit history') }}</flux:button>
            <flux:button :href="route('habits.analytics')" icon="chart-bar" class="min-h-10" wire:navigate>{{ __('Habit analytics') }}</flux:button>
            <flux:button :href="route('habits.manage')" icon="adjustments-horizontal" class="min-h-10" wire:navigate>{{ __('Manage habits') }}</flux:button>
        </div>
    </header>

    <p x-cloak x-show="removedRowErrors()" x-text="removedRowErrors()" role="alert" class="text-sm text-red-700 dark:text-red-400"></p>

    <div class="grid min-w-0 items-start gap-4 lg:grid-cols-2">
        <flux:card class="min-w-0 space-y-3">
            <header class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <flux:heading level="2" size="lg">{{ __('Daily & weekday habits') }}</flux:heading>
                @if ($daily !== [])
                    <flux:text size="sm" aria-live="polite">
                        {{ __(':done of :total completed', ['done' => count(array_filter($daily, fn ($row) => $row['control']['checked'])), 'total' => count($daily)]) }}
                    </flux:text>
                @endif
            </header>
            @if ($daily === [])
                <flux:text>{{ __('No daily or weekday habits due today.') }}</flux:text>
            @else
                <ul class="min-w-0 divide-y divide-zinc-200 dark:divide-white/10">
                    @foreach ($daily as $row)
                        @include('pages.habit-checklist-row')
                    @endforeach
                </ul>
            @endif
        </flux:card>

        <flux:card class="min-w-0 space-y-3">
            <flux:heading level="2" size="lg">{{ __('Weekly targets') }}</flux:heading>
            @if ($weekly === [])
                <flux:text>{{ __('No active weekly targets.') }}</flux:text>
            @else
                <ul class="min-w-0 divide-y divide-zinc-200 dark:divide-white/10">
                    @foreach ($weekly as $row)
                        @include('pages.habit-checklist-row')
                    @endforeach
                </ul>
            @endif
        </flux:card>
    </div>
</section>
