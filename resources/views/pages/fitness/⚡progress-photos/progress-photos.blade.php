@use('App\Models\ProgressPhoto')
@use('App\Support\DateDisplay')
@use('Illuminate\Support\Facades\Gate')

@php
    $photos = $this->photos;
    $usage = $this->usage;
    $angles = array_map(__(...), ProgressPhoto::angleLabels());
    $uploadAccess = Gate::inspect('create', ProgressPhoto::class);
    $canUpload = $uploadAccess->allowed();
    $needsVerification = $uploadAccess->code() === 'verification-required';
    $formatMiB = static fn (int $bytes): string => $bytes > 0 && $bytes < 104858 ? '<0.1' : rtrim(rtrim(number_format($bytes / 1048576, 1), '0'), '.');
@endphp

<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6 sm:gap-8">
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.body-progress')" wire:navigate>{{ __('Body Progress') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Progress Photos') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-2">
            <flux:heading level="1" size="xl">{{ __('Progress Photos') }}</flux:heading>
            <ul aria-label="{{ __('Photo storage usage') }}" class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-zinc-600 dark:text-zinc-400">
                <li>{{ __(':used of :limit photos', ['used' => $usage['count'], 'limit' => config('progress-photos.max_photos')]) }}</li>
                <li>{{ __(':used of :limit MiB used', ['used' => $formatMiB($usage['bytes']), 'limit' => $formatMiB(config('progress-photos.max_bytes'))]) }}</li>
            </ul>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <flux:button :href="route('fitness.body-progress.photos.compare')" wire:navigate icon="photo">{{ __('Compare photos') }}</flux:button>
            @if ($canUpload)
                <flux:modal.trigger name="progress-photo-upload">
                    <flux:button type="button" variant="primary" icon="arrow-up-tray">{{ __('Add photo') }}</flux:button>
                </flux:modal.trigger>
            @endif
        </div>
    </header>

    @if ($needsVerification)
        <flux:callout icon="envelope">
            <flux:callout.text>{{ __('Verify your email before adding progress photos.') }}</flux:callout.text>
            <x-slot name="actions">
                <flux:button :href="route('verification.notice')" size="sm">{{ __('Verify your email address') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <flux:card :aria-label="__('Filter photos')" class="grid min-w-0 items-start gap-3 border-zinc-200/80! sm:grid-cols-3 lg:grid-cols-[repeat(3,minmax(0,1fr))_auto] dark:border-white/10!">
        <flux:input type="date" wire:model.live.change="filterStart" :label="__('Start date')" />
        <flux:input type="date" wire:model.live.change="filterEnd" :label="__('End date')" />
        <flux:select wire:model.live.change="filterAngle" :label="__('Photo angle')">
            <flux:select.option value="all">{{ __('All angles') }}</flux:select.option>
            @foreach ($angles as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:button type="button" wire:click="resetFilters" variant="ghost" class="justify-self-start lg:mt-6">{{ __('Clear filters') }}</flux:button>
    </flux:card>

    <section id="progress-photo-results" aria-labelledby="progress-photo-results-heading" class="flex min-w-0 flex-col gap-4">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <flux:heading level="2" size="lg" id="progress-photo-results-heading">{{ __('Photo gallery') }}</flux:heading>
            <flux:text role="status">{{ trans_choice(':count photo|:count photos', $photos->total()) }}</flux:text>
        </div>
        @include('fitness.filter-feedback', [
            'targets' => 'filterStart,filterEnd,filterAngle,resetFilters,gotoPage,nextPage,previousPage',
            'pending' => $filtersPending,
        ])
        @if ($photos->isEmpty())
            <flux:card class="space-y-2">
                @if ($usage['count'] > 0)
                    <flux:heading level="3">{{ __('No photos match these filters.') }}</flux:heading>
                    <flux:text>{{ __('Try a different date range or clear the filters.') }}</flux:text>
                @else
                    <flux:heading level="3">{{ __('You have no progress photos yet.') }}</flux:heading>
                    @unless ($needsVerification)
                        <flux:text>{{ $canUpload ? __('Upload a photo to get started.') : __('Photo uploads are currently unavailable.') }}</flux:text>
                    @endunless
                @endif
            </flux:card>
        @else
            @foreach ($photos->getCollection()->groupBy(fn (ProgressPhoto $photo) => $photo->photo_date->toDateString()) as $date => $group)
                <div wire:key="photo-date-{{ $date }}" class="min-w-0 space-y-2">
                    <flux:heading level="3"><time datetime="{{ $date }}">{{ DateDisplay::general($group->first()->photo_date) }}</time></flux:heading>
                    <ul class="grid min-w-0 grid-cols-2 items-start gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($group as $photo)
                            <li wire:key="progress-photo-{{ $photo->id }}" class="min-w-0">
                                <button type="button" wire:click="showPhoto({{ $photo->id }})" wire:loading.attr="disabled" wire:target="showPhoto({{ $photo->id }})"
                                    aria-haspopup="dialog" aria-label="{{ __('View :angle photo from :date', ['angle' => $angles[$photo->angle], 'date' => DateDisplay::general($photo->photo_date)]) }}"
                                    class="flex w-full min-w-0 flex-col gap-2 overflow-hidden rounded-xl border border-zinc-200 bg-white p-2 text-start hover:border-zinc-400 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-white/10 dark:bg-zinc-900 dark:hover:border-white/40">
                                    @include('fitness.progress-photo-image', ['variant' => 'thumbnail', 'alt' => ''])
                                    <span class="px-1 text-sm font-medium wrap-anywhere">{{ $angles[$photo->angle] }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        @endif
        {{ $photos->links(data: ['scrollTo' => '#progress-photo-results']) }}
    </section>

    @include('fitness.progress-photo-details')
    @if ($canUpload)
        @include('fitness.progress-photo-upload')
    @endif
</div>
