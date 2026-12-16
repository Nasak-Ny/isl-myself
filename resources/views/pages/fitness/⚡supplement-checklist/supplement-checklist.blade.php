@use('App\Models\Supplement')
@use('App\Support\DateDisplay')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5"
    x-data="workoutDraftGuard('closeEditor', ['amount'])" x-on:close.capture="handleEditorClose($event)"
    x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)"
    x-on:submit.window.capture="guardLanguageSwitch($event)">
    <flux:breadcrumbs class="flex-wrap" :aria-label="__('Breadcrumbs')">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Supplements') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
        <div class="min-w-0 space-y-1">
            <flux:heading level="1" size="xl">{{ __('Supplements') }}</flux:heading>
            <flux:text size="sm">{{ __('Today') }} · <time datetime="{{ $today->toDateString() }}">{{ DateDisplay::general($today) }}</time></flux:text>
        </div>
        <div class="flex min-w-0 flex-wrap gap-2">
            <flux:button :href="route('fitness.supplements.history')" icon="clock" class="min-h-10" wire:navigate>{{ __('Supplement history') }}</flux:button>
            <flux:button :href="route('fitness.supplements.analytics')" icon="chart-bar" class="min-h-10" wire:navigate>{{ __('Supplement analytics') }}</flux:button>
            <flux:button :href="route('fitness.supplements.manage')" icon="adjustments-horizontal" class="min-h-10" wire:navigate>{{ __('Manage supplements') }}</flux:button>
        </div>
    </header>

    @if ($editorBaseline === null)
        <flux:error name="intake" />
    @endif

    <flux:card class="min-w-0 space-y-3">
        <header class="flex flex-wrap items-baseline justify-between gap-2">
            <flux:heading level="2" size="lg">{{ __('Planned intakes') }}</flux:heading>
            @if ($plannedCount > 0)
                <flux:text size="sm" aria-live="polite">{{ __(':done of :total recorded', ['done' => $recordedCount, 'total' => $plannedCount]) }}</flux:text>
            @endif
        </header>

        @if ($plannedCount === 0)
            <flux:text>{{ __('No planned intakes today.') }}</flux:text>
        @else
            <ul class="min-w-0 divide-y divide-zinc-200 dark:divide-white/10">
                @foreach ($products as $product)
                    @foreach ($product['slots'] as $slot)
                        @include('fitness.supplement-checklist-slot', ['slot' => $slot, 'day' => $product['day'], 'supplement' => $product['supplement']])
                    @endforeach
                @endforeach
            </ul>
        @endif
    </flux:card>

    <flux:card class="min-w-0 space-y-3">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <flux:heading level="2" size="lg">{{ __('Unplanned intakes') }}</flux:heading>
            @if ($available !== [])
                <flux:button type="button" icon="plus" size="sm" class="min-h-10" wire:click="openUnplanned"
                    wire:loading.attr="disabled" wire:target="openUnplanned">{{ __('Log unplanned intake') }}</flux:button>
            @endif
        </header>
        @if ($unplannedCount === 0)
            <flux:text>{{ __('No unplanned intakes recorded today.') }}</flux:text>
        @else
            <ul class="min-w-0 divide-y divide-zinc-200 dark:divide-white/10">
                @foreach ($products as $product)
                    @foreach ($product['unplanned'] as $entry)
                        @include('fitness.supplement-checklist-slot', ['slot' => null, 'day' => $product['day'], 'supplement' => $product['supplement']])
                    @endforeach
                @endforeach
            </ul>
        @endif
    </flux:card>

    @include('fitness.supplement-intake-editor')
</section>
