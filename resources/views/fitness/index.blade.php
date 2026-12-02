@use('App\Models\FitnessPhase')
@use('App\Support\DateDisplay')

<x-layouts::app :title="__('Health & Fitness')" :$domains>
    <div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6 sm:gap-8">
        <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
            <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item aria-current="page">{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        <section aria-labelledby="fitness-heading" class="flex min-w-0 flex-col gap-4 rounded-3xl border border-emerald-100 bg-emerald-50 p-6 sm:flex-row sm:items-center sm:gap-6 sm:p-9 dark:border-emerald-400/15 dark:bg-[#123427]">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white text-emerald-700 sm:size-14 dark:bg-white/10 dark:text-emerald-200">
                <flux:icon.heart class="size-6" aria-hidden="true" />
            </div>
            <div class="min-w-0">
                <h1 id="fitness-heading" class="text-3xl leading-tight font-semibold wrap-anywhere text-emerald-950 sm:text-4xl dark:text-white">{{ __('Health & Fitness') }}</h1>
                <p class="mt-2 text-sm leading-relaxed text-emerald-900 sm:text-base dark:text-emerald-50/90">{{ __('Your workspace for fitness goals and body progress.') }}</p>
            </div>
        </section>

        @if ($profileLink !== null || $goalsLink !== null || $phasesLink !== null || $bodyProgressLink !== null)
            <div class="grid min-w-0 gap-5 sm:grid-cols-2">
                @if ($profileLink !== null)
                    <flux:card class="flex min-w-0 flex-col items-start gap-4 border-zinc-200/80! dark:border-white/10!">
                        <div class="flex size-11 items-center justify-center rounded-xl bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-200">
                            <flux:icon :name="$profileLink['icon']" class="size-5" aria-hidden="true" />
                        </div>
                        <div>
                            <flux:heading level="2" size="lg">{{ __($profileLink['name']) }}</flux:heading>
                            <flux:text class="mt-1">
                                {{ $hasFitnessProfileDetails ? __('You have saved fitness details. You can update them anytime.') : __('Add optional details about your height, activity, and training.') }}
                            </flux:text>
                        </div>
                        <flux:button :href="$profileLink['url']" size="sm" icon-trailing="chevron-right" class="mt-auto" wire:navigate>
                            {{ __('Open :domain', ['domain' => __($profileLink['name'])]) }}
                        </flux:button>
                    </flux:card>
                @endif
                @if ($goalsLink !== null)
                    <flux:card class="flex min-w-0 flex-col items-start gap-4 border-zinc-200/80! dark:border-white/10!">
                        <div class="flex size-11 items-center justify-center rounded-xl bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-200">
                            <flux:icon :name="$goalsLink['icon']" class="size-5" aria-hidden="true" />
                        </div>
                        <div>
                            <flux:heading level="2" size="lg">{{ __($goalsLink['name']) }}</flux:heading>
                            <flux:text class="mt-1">
                                {{ $activeGoalCount === 0 ? __('You have no active fitness goals.') : __('Active goals: :count', ['count' => $activeGoalCount]) }}
                            </flux:text>
                        </div>
                        <flux:button :href="$goalsLink['url']" size="sm" icon-trailing="chevron-right" class="mt-auto" wire:navigate>
                            {{ __('Open :domain', ['domain' => __($goalsLink['name'])]) }}
                        </flux:button>
                    </flux:card>
                @endif
                @if ($phasesLink !== null)
                    <flux:card class="flex min-w-0 flex-col items-start gap-4 border-zinc-200/80! dark:border-white/10!">
                        <div class="flex size-11 items-center justify-center rounded-xl bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-200">
                            <flux:icon :name="$phasesLink['icon']" class="size-5" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <flux:heading level="2" size="lg">{{ __($phasesLink['name']) }}</flux:heading>
                            @if ($currentPhase === null)
                                <flux:text class="mt-1">{{ __('No active phase') }}</flux:text>
                            @else
                                <p class="mt-2 font-medium wrap-anywhere">{{ $currentPhase->title }}</p>
                                <flux:text class="mt-1">{{ __(FitnessPhase::TYPES[$currentPhase->type]['label']) }}</flux:text>
                                <flux:text size="sm" class="mt-1">{{ __('Started :date', ['date' => DateDisplay::general($currentPhase->start_date)]) }}</flux:text>
                            @endif
                        </div>
                        <flux:button :href="$phasesLink['url']" size="sm" icon-trailing="chevron-right" class="mt-auto" wire:navigate>
                            {{ __('Open :domain', ['domain' => __($phasesLink['name'])]) }}
                        </flux:button>
                    </flux:card>
                @endif
                @if ($bodyProgressLink !== null)
                    <flux:card class="flex min-w-0 flex-col items-start gap-4 border-zinc-200/80! dark:border-white/10!">
                        <div class="flex size-11 items-center justify-center rounded-xl bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-200">
                            <flux:icon :name="$bodyProgressLink['icon']" class="size-5" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <flux:heading level="2" size="lg">{{ __($bodyProgressLink['name']) }}</flux:heading>
                            <flux:text class="mt-1">
                                {{ $latestMeasurementDate === null
                                    ? __('You have no measurement records yet.')
                                    : __('Latest measurement date :date', ['date' => DateDisplay::general($latestMeasurementDate)]) }}
                            </flux:text>
                        </div>
                        <flux:button :href="$bodyProgressLink['url']" size="sm" icon-trailing="chevron-right" class="mt-auto" wire:navigate>
                            {{ __('Open :domain', ['domain' => __($bodyProgressLink['name'])]) }}
                        </flux:button>
                    </flux:card>
                @endif
            </div>
        @endif
    </div>
</x-layouts::app>
