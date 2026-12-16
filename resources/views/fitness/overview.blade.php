@use('App\Models\FitnessPhase')
@use('App\Support\DateDisplay')

@if (! isset($fitness['measurements']) && ! isset($fitness['goals']) && ! isset($fitness['phase']) && ! isset($fitness['profile']) && ! isset($fitness['exerciseLibrary']) && ! isset($fitness['workoutPrograms']) && ! isset($fitness['workouts']) && ! isset($fitness['cardio']) && ! isset($fitness['recovery']) && ! isset($fitness['supplements']) && ! isset($fitness['foodLibrary']) && ! isset($fitness['foodDiary']))
    <flux:card class="flex flex-col items-start gap-3 border-zinc-200/80! dark:border-white/10!">
        <flux:heading :level="$workspace ? '2' : '3'">{{ __('No fitness modules are visible') }}</flux:heading>
        <flux:text>{{ __('Choose which fitness modules to show in My Modules.') }}</flux:text>
        <flux:button :href="route('modules.edit')" size="sm" icon-trailing="chevron-right" wire:navigate>{{ __('My Modules') }}</flux:button>
    </flux:card>
@else
    @php($showCatalogCards = $workspace || ! ($fitness['measurements'] || $fitness['goals'] || $fitness['phase'] || $fitness['profile']))

    <div class="flex min-w-0 flex-col gap-4">
        @if ($fitness['workouts'] !== null || $fitness['cardio'] !== null)
            @include('fitness.overview-training', ['training' => $fitness, 'showOverviewLink' => true])
        @endif

        <div class="hidden min-w-0 flex-col gap-4 has-[[data-fitness-module]]:flex lg:flex-row lg:items-start">
            <div class="hidden min-w-0 flex-col gap-4 has-[>*]:flex lg:flex-1">
                @if ($fitness['foodDiary'] !== null)
                    @include('fitness.overview-nutrition', ['nutrition' => $fitness['foodDiary']])
                @endif

                @if ($fitness['recovery'] !== null)
                    @include('fitness.overview-recovery', ['recovery' => $fitness['recovery']])
                @endif

                @if ($fitness['supplements'] !== null)
                    @include('fitness.overview-supplements', ['supplements' => $fitness['supplements']])
                @endif

                @if ($fitness['goals'] !== null)
                    @include('fitness.overview-goals', ['goals' => $fitness['goals'], 'units' => $fitness['units'], 'showProgress' => $fitness['measurements'] !== null])
                @endif

                @if ($fitness['foodLibrary'] !== null && $showCatalogCards)
                    @php($foodLibrary = $fitness['foodLibrary'])
                    <flux:card data-fitness-module="foods" class="flex min-w-0 flex-col items-start gap-3 border-zinc-200/80! dark:border-white/10!">
                        <div class="flex items-center gap-2">
                            <flux:icon :name="$foodLibrary['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
                            <flux:heading :level="$workspace ? '2' : '3'">{{ __($foodLibrary['name']) }}</flux:heading>
                        </div>
                        @if ($workspace)
                            <flux:text>{{ __('Browse shared foods and manage your private food catalog.') }}</flux:text>
                        @endif
                        <flux:button :href="$foodLibrary['url']" size="sm" icon-trailing="chevron-right" wire:navigate>{{ __('Open :domain', ['domain' => __($foodLibrary['name'])]) }}</flux:button>
                    </flux:card>
                @endif
            </div>

            <div class="hidden min-w-0 flex-col gap-4 has-[>*]:flex lg:flex-1">
                @if ($fitness['measurements'] !== null)
                    @include('fitness.overview-measurements', ['measurements' => $fitness['measurements'], 'units' => $fitness['units']])
                @endif

                @if ($fitness['phase'] !== null)
                    @php($phase = $fitness['phase'])
                    <flux:card data-fitness-module="phases" class="flex min-w-0 flex-col items-start gap-4 border-zinc-200/80! dark:border-white/10!">
                        <div class="flex min-w-0 items-center gap-2">
                            <flux:icon :name="$phase['link']['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
                            <flux:heading :level="$workspace ? '2' : '3'" size="lg">{{ __($phase['link']['name']) }}</flux:heading>
                        </div>
                        @if ($phase['current'] === null)
                            <flux:text>{{ __('No active phase') }}</flux:text>
                        @else
                            <div class="min-w-0">
                                <p class="font-semibold wrap-anywhere">{{ $phase['current']->title }}</p>
                                <flux:text size="sm">{{ __(FitnessPhase::TYPES[$phase['current']->type]['label']) }}</flux:text>
                            </div>
                            <dl class="flex min-w-0 flex-wrap gap-x-6 gap-y-2 text-sm">
                                <div>
                                    <dt class="text-zinc-600 dark:text-zinc-400">{{ __('Start date') }}</dt>
                                    <dd class="font-medium tabular-nums">
                                        <time datetime="{{ $phase['current']->start_date->toDateString() }}">{{ DateDisplay::general($phase['current']->start_date) }}</time>
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-zinc-600 dark:text-zinc-400">{{ __('Calendar days') }}</dt>
                                    <dd class="font-medium tabular-nums">{{ $phase['elapsedDays'] }}</dd>
                                </div>
                            </dl>
                        @endif
                        <flux:button :href="$phase['link']['url']" size="sm" icon-trailing="chevron-right" wire:navigate>{{ __('Open :domain', ['domain' => __($phase['link']['name'])]) }}</flux:button>
                    </flux:card>
                @endif

                @if ($fitness['profile'] !== null)
                    @php($profile = $fitness['profile'])
                    <flux:card data-fitness-module="profile" class="flex min-w-0 flex-col items-start gap-4 border-zinc-200/80! dark:border-white/10!">
                        <div class="flex min-w-0 items-center gap-2">
                            <flux:icon :name="$profile['link']['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
                            <flux:heading :level="$workspace ? '2' : '3'" size="lg">{{ __($profile['link']['name']) }}</flux:heading>
                        </div>
                        <flux:text>
                            {{ $profile['hasDetails'] ? __('You have saved fitness details. You can update them anytime.') : __('Add optional details about your height, activity, and training.') }}
                        </flux:text>
                        <flux:button :href="$profile['link']['url']" size="sm" icon-trailing="chevron-right" wire:navigate>{{ __('Open :domain', ['domain' => __($profile['link']['name'])]) }}</flux:button>
                    </flux:card>
                @endif

                @if ($fitness['exerciseLibrary'] !== null && $showCatalogCards)
                    @php($exerciseLibrary = $fitness['exerciseLibrary'])
                    <flux:card data-fitness-module="exercises" class="flex min-w-0 flex-col items-start gap-3 border-zinc-200/80! dark:border-white/10!">
                        <div class="flex items-center gap-2">
                            <flux:icon :name="$exerciseLibrary['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
                            <flux:heading :level="$workspace ? '2' : '3'">{{ __($exerciseLibrary['name']) }}</flux:heading>
                        </div>
                        @if ($workspace)
                            <flux:text>{{ __('Browse shared exercises and manage your private exercise catalog.') }}</flux:text>
                        @endif
                        <flux:button :href="$exerciseLibrary['url']" size="sm" icon-trailing="chevron-right" wire:navigate>{{ __('Open :domain', ['domain' => __($exerciseLibrary['name'])]) }}</flux:button>
                    </flux:card>
                @endif

                @if ($fitness['workoutPrograms'] !== null && $showCatalogCards)
                    @php($workoutPrograms = $fitness['workoutPrograms'])
                    <flux:card data-fitness-module="programs" class="flex min-w-0 flex-col items-start gap-3 border-zinc-200/80! dark:border-white/10!">
                        <div class="flex items-center gap-2">
                            <flux:icon :name="$workoutPrograms['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
                            <flux:heading :level="$workspace ? '2' : '3'">{{ __($workoutPrograms['name']) }}</flux:heading>
                        </div>
                        @if ($workspace)
                            <flux:text>{{ __('Build and manage private, reusable workout routines.') }}</flux:text>
                        @endif
                        <flux:button :href="$workoutPrograms['url']" size="sm" icon-trailing="chevron-right" wire:navigate>{{ __('Open :domain', ['domain' => __($workoutPrograms['name'])]) }}</flux:button>
                    </flux:card>
                @endif
            </div>
        </div>
    </div>
@endif
