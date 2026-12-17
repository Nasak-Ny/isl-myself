@use('App\Models\ProgressPhoto')
@use('App\Support\DateDisplay')

@php
    $angles = array_map(__(...), ProgressPhoto::angleLabels());
    $sides = ['first' => __('First photo'), 'second' => __('Second photo')];
    $selection = $this->comparison;
@endphp

<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6 sm:gap-8">
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.body-progress')" wire:navigate>{{ __('Body Progress') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.body-progress.photos.index')" wire:navigate>{{ __('Progress Photos') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Compare photos') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 space-y-2">
            <flux:heading level="1" size="xl">{{ __('Compare photos') }}</flux:heading>
            <flux:text role="status">
                @if ($selection['days'] !== null)
                    {{ trans_choice(':count calendar day apart|:count calendar days apart', $selection['days']) }}
                @else
                    {{ __('Choose two photos to compare.') }}
                @endif
            </flux:text>
        </div>
        <flux:button type="button" variant="ghost" icon="arrows-right-left" wire:click="swapPhotos"
            wire:loading.attr="disabled" wire:target="swapPhotos,selectPhoto" :disabled="$selection['days'] === null">
            {{ __('Swap photos') }}
        </flux:button>
    </header>

    <div class="grid min-w-0 items-start gap-4 md:grid-cols-2">
        @foreach ($sides as $side => $label)
            @php($photo = $selection[$side])
            <section wire:key="comparison-side-{{ $side }}" aria-labelledby="comparison-heading-{{ $side }}" class="min-w-0">
                <flux:card class="flex min-w-0 flex-col gap-3 border-zinc-200/80! p-4 sm:p-5 dark:border-white/10!">
                    <div class="flex min-w-0 flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0 space-y-1">
                            <flux:heading level="2" id="comparison-heading-{{ $side }}">{{ $label }}</flux:heading>
                            @if ($photo !== null)
                                <flux:text>
                                    <time datetime="{{ $photo->photo_date->toDateString() }}">{{ DateDisplay::general($photo->photo_date) }}</time>
                                    <span aria-hidden="true">·</span>
                                    {{ $angles[$photo->angle] }}
                                </flux:text>
                            @endif
                        </div>
                        <flux:button type="button" size="sm" wire:click="openPicker('{{ $side }}')"
                            wire:loading.attr="disabled" wire:target="openPicker,selectPhoto,swapPhotos"
                            aria-haspopup="dialog" :aria-label="$photo ? __('Change :side', ['side' => $label]) : __('Choose :side', ['side' => $label])">
                            {{ $photo ? __('Change photo') : __('Choose photo') }}
                        </flux:button>
                    </div>
                    @if ($photo !== null)
                        <div wire:key="comparison-image-{{ $side }}-{{ $photo->id }}" class="min-w-0">
                            @include('fitness.progress-photo-image', ['variant' => 'image', 'alt' => $angles[$photo->angle]])
                        </div>
                    @elseif ($selectedIds[$side] !== null)
                        <flux:text role="status">{{ __('This photo is no longer available.') }}</flux:text>
                    @endif
                </flux:card>
            </section>
        @endforeach
    </div>

    <flux:modal name="comparison-photo-picker" wire:close="closePicker" class="w-[calc(100%-2rem)] min-w-0 max-w-3xl p-4 sm:p-6"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'comparison-picker-title')">
        @if ($pickerSide !== null)
            @php($options = $this->pickerPhotos)
            <div id="comparison-picker-options" class="min-w-0 space-y-4">
                <flux:heading level="2" size="lg" id="comparison-picker-title" class="pe-8">
                    {{ __('Choose :side', ['side' => $sides[$pickerSide]]) }}
                </flux:heading>
                <flux:error name="selection" />
                @if ($options->total() === 0)
                    <flux:text>{{ __('No other progress photos are available.') }}</flux:text>
                @elseif ($options->isNotEmpty())
                    <ul class="grid min-w-0 grid-cols-2 items-start gap-3 sm:grid-cols-3">
                        @foreach ($options as $photo)
                            <li wire:key="comparison-option-{{ $photo->id }}" class="min-w-0">
                                <button type="button" wire:click="selectPhoto({{ $photo->id }})"
                                    wire:loading.attr="disabled" wire:target="selectPhoto,gotoPage,nextPage,previousPage"
                                    aria-label="{{ __('Select photo :number, :angle from :date', [
                                        'number' => $options->firstItem() + $loop->index,
                                        'angle' => $angles[$photo->angle],
                                        'date' => DateDisplay::general($photo->photo_date),
                                    ]) }}"
                                    class="flex w-full min-w-0 flex-col gap-2 overflow-hidden rounded-xl border border-zinc-200 bg-white p-2 text-start hover:border-zinc-400 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:border-white/10 dark:bg-zinc-900 dark:hover:border-white/40">
                                    @include('fitness.progress-photo-image', ['variant' => 'thumbnail', 'alt' => ''])
                                    <span class="flex flex-col gap-0.5 px-1 text-sm">
                                        <span class="font-medium wrap-anywhere">{{ $angles[$photo->angle] }}</span>
                                        <time class="text-zinc-600 dark:text-zinc-400" datetime="{{ $photo->photo_date->toDateString() }}">{{ DateDisplay::general($photo->photo_date) }}</time>
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
                {{ $options->links(data: ['scrollTo' => '#comparison-picker-options']) }}
                <div class="flex justify-end">
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        @endif
    </flux:modal>
</div>
