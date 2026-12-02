@use('App\Support\ExerciseClassification', 'Classification')
@use('App\Support\ExerciseDemonstration')
@props(['exercise'])

@php
    $load = Classification::LOADS[$exercise->load_convention] ?? null;
    $name = $exercise->displayName(app()->getLocale());
    $instructions = $exercise->displayInstructions(app()->getLocale());
    $mistakes = $exercise->displayCommonMistakes(app()->getLocale());
    $media = ExerciseDemonstration::forExercise($exercise);
@endphp

<div {{ $attributes->class('min-w-0 space-y-5') }}>
    <div class="flex flex-wrap items-center gap-3">
        <flux:heading size="lg" class="wrap-anywhere">{{ $name }}</flux:heading>
        <flux:badge size="sm" :color="$exercise->isShared() ? 'zinc' : 'emerald'">{{ $exercise->isShared() ? __('Shared') : __('Personal') }}</flux:badge>
    </div>
    <dl class="grid gap-4 text-sm sm:grid-cols-2">
        <div><dt class="font-medium">{{ __('Equipment') }}</dt><dd class="text-zinc-600 dark:text-zinc-400">{{ __(Classification::EQUIPMENT[$exercise->equipment_type]) }}</dd></div>
        <div><dt class="font-medium">{{ __('Tracking mode') }}</dt><dd class="text-zinc-600 dark:text-zinc-400">{{ __(Classification::TRACKING[$exercise->tracking_mode]) }}</dd></div>
        @foreach (['primary' => __('Primary muscles'), 'secondary' => __('Secondary muscles')] as $role => $label)
            <div>
                <dt class="font-medium">{{ $label }}</dt>
                <dd class="text-zinc-600 dark:text-zinc-400">{{ $exercise->muscles->where('role', $role)->map(fn ($muscle) => __(Classification::MUSCLES[$muscle->muscle_key]))->implode(' · ') ?: __('None') }}</dd>
            </div>
        @endforeach
        <div class="sm:col-span-2">
            <dt class="font-medium">{{ __('Load convention') }}</dt>
            <dd class="text-zinc-600 dark:text-zinc-400">
                @if ($load !== null)
                    {{ __($load['label']) }}
                    <p class="mt-1">{{ __($load['description']) }}</p>
                @else
                    {{ __('No load convention') }}
                @endif
            </dd>
        </div>
    </dl>

    @foreach ([__('Instructions') => $instructions, __('Common mistakes') => $mistakes] as $heading => $content)
        @if (filled($content))
            <div class="space-y-1">
                <flux:heading>{{ $heading }}</flux:heading>
                <flux:text class="whitespace-pre-line wrap-anywhere">{{ $content }}</flux:text>
            </div>
        @endif
    @endforeach

    @if ($media !== null)
        <div class="space-y-3">
            <flux:heading>{{ __('Exercise demonstration') }}</flux:heading>
            @if ($media['src'] === null)
                <flux:text>{{ __('The demonstration is temporarily unavailable.') }}</flux:text>
            @elseif (str_starts_with($media['mime'], 'video/'))
                <video controls playsinline preload="none" class="max-h-80 w-full rounded-lg bg-black" aria-label="{{ __('Demonstration for :exercise', ['exercise' => $name]) }}" @if ($media['poster'] !== null) poster="{{ $media['poster'] }}" @endif>
                    <source src="{{ $media['src'] }}" type="{{ $media['mime'] }}">
                    {{ __('Your browser cannot play this demonstration.') }}
                </video>
            @else
                <div x-data="{ playing: false }" class="space-y-3">
                    @if ($media['poster'] !== null)
                        <img x-show="! playing" src="{{ $media['poster'] }}" alt="" loading="lazy" class="max-h-80 max-w-full rounded-lg object-contain">
                    @endif
                    <template x-if="playing">
                        <img src="{{ $media['src'] }}" alt="{{ __('Demonstration for :exercise', ['exercise' => $name]) }}" class="max-h-80 max-w-full rounded-lg object-contain">
                    </template>
                    <flux:button type="button" size="sm" x-on:click="playing = ! playing" x-bind:aria-pressed="playing">
                        <span x-text="playing ? @js(__('Stop animation')) : @js(__('Play animation'))">{{ __('Play animation') }}</span>
                    </flux:button>
                </div>
            @endif
        </div>
    @endif
</div>
