<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6 sm:gap-8">
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.body-progress')" wire:navigate>{{ __('Body Progress') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Progress Analytics') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-start justify-between gap-4">
        <h1 class="text-3xl leading-tight font-semibold wrap-anywhere sm:text-4xl">{{ __('Progress Analytics') }}</h1>
        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('fitness.body-progress')" wire:navigate variant="ghost" icon="arrow-left">{{ __('Return to Body Progress') }}</flux:button>
            <flux:button :href="route('fitness.body-progress.history')" wire:navigate variant="ghost" icon="clock">{{ __('Measurement History') }}</flux:button>
        </div>
    </header>

    <div role="group" aria-label="{{ __('Analytics sections') }}" class="flex flex-wrap gap-2">
        @foreach ($this::SECTIONS as $key => $label)
            <flux:button wire:key="analytics-tab-{{ $key }}" wire:click="selectSection('{{ $key }}')" size="sm"
                :variant="$section === $key ? 'filled' : 'ghost'" :aria-pressed="$section === $key ? 'true' : 'false'">{{ __($label) }}</flux:button>
        @endforeach
    </div>

    <section aria-labelledby="analytics-section-heading" wire:key="analytics-{{ $section }}" class="flex min-w-0 flex-col gap-4">
        <flux:heading id="analytics-section-heading" level="2" size="lg">{{ __($this::SECTIONS[$section]) }}</flux:heading>
        @if ($section === 'trends')
            @include('fitness.analytics-trends')
        @elseif ($section === 'goals')
            @include('fitness.analytics-goals')
        @else
            @include('fitness.analytics-phases')
        @endif
    </section>
</div>
