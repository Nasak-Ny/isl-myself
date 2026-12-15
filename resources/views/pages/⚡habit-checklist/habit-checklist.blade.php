@use('App\Support\DateDisplay')

<section @class([
        'flex w-full min-w-0 flex-col gap-5',
        'mx-auto max-w-5xl' => ! $overview,
        'rounded-xl border border-zinc-200 bg-white p-5 dark:border-white/10 dark:bg-zinc-800' => $overview,
    ]) x-data="habitChecklist"
    @if ($overview) aria-labelledby="overview-habits-heading" @endif
    data-habit-changed="{{ __('The checklist changed. Review the saved state and try again.') }}"
    data-habit-save-error="{{ __('Could not save this check-in. Try again.') }}"
    x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
    @unless ($overview)
        <flux:breadcrumbs class="flex-wrap" :aria-label="__('Breadcrumbs')">
            <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item aria-current="page">{{ __('Habits') }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>
    @endunless

    <header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
        @if ($overview)
            <flux:heading id="overview-habits-heading" level="2" size="lg">{{ __("Today's habits") }}</flux:heading>
            <flux:button :href="route('habits.index')" icon-trailing="chevron-right" size="sm" class="min-h-10" wire:navigate>{{ __('Open :domain', ['domain' => __('Habits')]) }}</flux:button>
        @else
            <div class="min-w-0 space-y-1">
                <flux:heading level="1" size="xl">{{ __('Habits') }}</flux:heading>
                <flux:text size="sm">{{ __('Today') }} · <time datetime="{{ $today->toDateString() }}">{{ DateDisplay::general($today) }}</time></flux:text>
            </div>
            <div class="flex min-w-0 flex-wrap gap-2">
                <flux:button :href="route('habits.history')" icon="clock" class="min-h-10" wire:navigate>{{ __('Habit history') }}</flux:button>
                <flux:button :href="route('habits.analytics')" icon="chart-bar" class="min-h-10" wire:navigate>{{ __('Habit analytics') }}</flux:button>
                <flux:button :href="route('habits.manage')" icon="adjustments-horizontal" class="min-h-10" wire:navigate>{{ __('Manage habits') }}</flux:button>
            </div>
        @endif
    </header>

    <p x-cloak x-show="removedRowErrors()" x-text="removedRowErrors()" role="alert" class="text-sm text-red-700 dark:text-red-400"></p>

    <div @class(['grid min-w-0 items-start gap-4', 'lg:grid-cols-2' => ! $overview || ($dailyCount > 0 && $weeklyCount > 0)])>
        @if (! $overview || $dailyCount > 0 || $weeklyCount === 0)
            @include('pages.habit-checklist-group', [
                'rows' => $daily, 'total' => $dailyCount, 'done' => $dailyDone,
                'heading' => __('Daily & weekday habits'), 'empty' => __('No daily or weekday habits due today.'),
            ])
        @endif
        @if (! $overview || $weeklyCount > 0)
            @include('pages.habit-checklist-group', [
                'rows' => $weekly, 'total' => $weeklyCount, 'done' => null,
                'heading' => __('Weekly targets'), 'empty' => __('No active weekly targets.'),
            ])
        @endif
    </div>
</section>
