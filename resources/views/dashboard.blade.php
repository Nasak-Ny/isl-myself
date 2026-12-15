@use('App\Support\WorkspaceNavigation')
@use('Illuminate\Support\Arr')

<x-layouts::app :title="__('Overview')" :$domains>
    <div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-8">
        <section aria-labelledby="workspace-greeting" class="relative isolate overflow-hidden rounded-3xl bg-[#143a2e] px-6 py-8 text-white sm:px-10 sm:py-11 dark:bg-[#123427]">
            <div aria-hidden="true" class="pointer-events-none absolute -end-20 -top-28 -z-10 size-80 rounded-full border border-white/15 ring-[2.5rem] ring-white/[0.035]"></div>
            <div aria-hidden="true" class="pointer-events-none absolute -end-36 -top-44 -z-10 size-[28rem] rounded-full border border-white/10"></div>

            <div class="flex min-w-0 flex-col items-start gap-5">
                <div class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1.5 text-sm text-emerald-50">
                    <flux:icon.calendar-days class="size-4 shrink-0" aria-hidden="true" />
                    <time datetime="{{ $localDate }}">{{ $formattedDate }}</time>
                </div>

                <div class="max-w-2xl min-w-0">
                    <h1 id="workspace-greeting" class="text-3xl leading-tight font-semibold wrap-anywhere sm:text-4xl">{{ __('Hello, :name', ['name' => $displayName]) }}</h1>
                    <p class="mt-3 text-sm leading-relaxed text-emerald-50/90 sm:text-base">{{ __('Keep the areas you care about together in one place.') }}</p>
                </div>
            </div>
        </section>

        <section aria-labelledby="life-domains-heading" class="flex min-w-0 flex-col gap-4">
            <flux:heading id="life-domains-heading" level="2" size="lg">{{ __('Life domains') }}</flux:heading>

            @forelse (Arr::except($domains, WorkspaceNavigation::WORKSPACE_FEATURES) as $domain)
                <flux:card class="flex min-w-0 flex-col gap-4 border-zinc-200/80! dark:border-white/10!">
                    <div class="flex min-w-0 items-start gap-4">
                        <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300">
                            <flux:icon :name="$domain['icon']" class="size-5" aria-hidden="true" />
                        </div>

                        <div class="min-w-0 wrap-anywhere">
                            <flux:heading level="3">{{ __($domain['name']) }}</flux:heading>
                            <flux:text class="mt-1">{{ __($domain['description']) }}</flux:text>
                        </div>
                    </div>

                    @if ($domain['link'] !== null || $domain['modules'] !== [])
                        <div class="flex flex-wrap gap-2 border-t border-zinc-200 pt-4 dark:border-white/10">
                            @if ($domain['link'] !== null)
                                <flux:button :href="$domain['link']['url']" icon-trailing="arrow-up-right" size="sm" wire:navigate>
                                    {{ __('Open :domain', ['domain' => __($domain['name'])]) }}
                                </flux:button>
                            @endif

                            @foreach ($domain['modules'] as $module)
                                <flux:button :href="$module['url']" :icon="$module['icon']" size="sm" wire:navigate>
                                    {{ __($module['name']) }}
                                </flux:button>
                            @endforeach
                        </div>
                    @endif
                </flux:card>
            @empty
                <flux:card class="flex flex-col items-start gap-4 border-zinc-200/80! dark:border-white/10!">
                    <div class="flex size-11 items-center justify-center rounded-xl bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-200">
                        <flux:icon.squares-2x2 class="size-5" aria-hidden="true" />
                    </div>
                    <div>
                        <flux:heading level="3">{{ __('No life domains are visible') }}</flux:heading>
                        <flux:text class="mt-1">{{ __('Choose which domains to show in My Modules.') }}</flux:text>
                    </div>
                    <flux:button :href="route('modules.edit')" icon-trailing="chevron-right" size="sm" wire:navigate>
                        {{ __('My Modules') }}
                    </flux:button>
                </flux:card>
            @endforelse
        </section>

        <div @class([
            'grid min-w-0 items-start gap-4',
            'lg:grid-cols-2' => $journal !== null,
        ])>
            <section aria-labelledby="quick-access-heading" class="min-w-0">
                <flux:card class="@container flex min-w-0 flex-col gap-3 border-zinc-200/80! dark:border-white/10!">
                    <flux:heading id="quick-access-heading" level="2" size="lg">{{ __('Quick access') }}</flux:heading>

                    <div class="grid min-w-0 divide-y divide-zinc-200 @md:grid-cols-3 @md:divide-x @md:divide-y-0 dark:divide-white/10">
                        @foreach ([
                            ['route' => 'personal-profile.edit', 'icon' => 'user-circle', 'label' => 'Personal profile'],
                            ['route' => 'preferences.edit', 'icon' => 'adjustments-horizontal', 'label' => 'Preferences'],
                            ['route' => 'modules.edit', 'icon' => 'squares-2x2', 'label' => 'My Modules'],
                        ] as $shortcut)
                            <div class="min-w-0 p-1">
                                <a href="{{ route($shortcut['route']) }}" wire:navigate class="flex min-h-11 min-w-0 items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 @md:gap-2 @md:px-2 dark:text-zinc-200 dark:hover:bg-white/10">
                                    <flux:icon :name="$shortcut['icon']" class="size-5 shrink-0 text-zinc-500 dark:text-zinc-400" aria-hidden="true" />
                                    <span class="min-w-0 flex-1 wrap-anywhere">{{ __($shortcut['label']) }}</span>
                                    <flux:icon.chevron-right variant="mini" class="size-4 shrink-0 text-zinc-500 @md:hidden dark:text-zinc-400" aria-hidden="true" />
                                </a>
                            </div>
                        @endforeach
                    </div>
                </flux:card>
            </section>

            @if ($journal !== null)
                @include('pages.journal.dashboard-status')
            @endif
        </div>

        @if ($showHabits)
            @livewire('pages::habit-checklist', ['overview' => true])
        @endif

        @if ($fitness !== null)
            <section aria-labelledby="dashboard-fitness-heading" class="flex min-w-0 flex-col gap-4">
                <header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
                    <flux:heading id="dashboard-fitness-heading" level="2" size="lg">{{ __('Health & Fitness') }}</flux:heading>
                    @include('fitness.overview-actions')
                </header>
                @include('fitness.overview', ['workspace' => false])
            </section>
        @endif
    </div>
</x-layouts::app>
