@use('App\Models\Goal')
@use('App\Support\FitnessGoalMeasurement')
@use('App\Support\FitnessGoalProgress')

<flux:card data-fitness-module="goals" class="flex min-w-0 flex-col gap-4 border-zinc-200/80! dark:border-white/10!">
    <div class="flex min-w-0 flex-wrap items-baseline justify-between gap-2">
        <div class="flex min-w-0 items-center gap-2">
            <flux:icon :name="$goals['link']['icon']" class="size-5 shrink-0 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
            <flux:heading :level="$workspace ? '2' : '3'" size="lg">{{ __($goals['link']['name']) }}</flux:heading>
        </div>
        @if ($goals['count'] > 0)
            <flux:text size="sm">{{ __('Active goals: :count', ['count' => $goals['count']]) }}</flux:text>
        @endif
    </div>

    @if ($goals['items'] === [])
        <flux:text>{{ __('You have no active fitness goals.') }}</flux:text>
    @else
        <div class="divide-y divide-zinc-100 dark:divide-white/10">
            @foreach ($goals['items'] as $goal)
                <div data-fitness-goal="{{ $goal->id }}" class="flex min-w-0 flex-col gap-2 py-3 first:pt-0 last:pb-0">
                    <div class="flex min-w-0 flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <flux:heading :level="$workspace ? '3' : '4'" class="wrap-anywhere">{{ $goal->title }}</flux:heading>
                            <flux:text size="sm">{{ __(Goal::KINDS[$goal->kind]) }}</flux:text>
                        </div>
                        @if ($goal->kind === 'custom')
                            <flux:badge size="sm">{{ __(Goal::STATUSES[$goal->status]) }}</flux:badge>
                        @endif
                    </div>
                    @if ($showProgress && isset(FitnessGoalProgress::FIELDS[$goal->kind]))
                        @if ($goal->effectiveTarget === null)
                            <flux:text size="sm">{{ __('No target is effective today.') }}</flux:text>
                        @else
                            <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm">
                                <flux:text size="sm">{{ __('Current target') }}</flux:text>
                                <span class="font-medium tabular-nums">{{ FitnessGoalMeasurement::describe($goal->effectiveTarget, $goal->kind, $units) }}</span>
                            </div>
                            @include('fitness.goal-progress-summary', [
                                'progress' => $goals['progress'][$goal->id] ?? null,
                                'field' => FitnessGoalProgress::FIELDS[$goal->kind], 'units' => $units,
                            ])
                        @endif
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <div class="flex min-w-0 flex-wrap gap-2">
        <flux:button :href="$goals['link']['url']" size="sm" icon-trailing="chevron-right" wire:navigate>{{ __('Open :domain', ['domain' => __($goals['link']['name'])]) }}</flux:button>
        @if ($workspace && $showProgress && $goals['items'] !== [])
            <flux:button :href="route('fitness.body-progress.analytics', ['tab' => 'goals'])" size="sm" variant="ghost" wire:navigate>{{ __('Goal analytics') }}</flux:button>
        @endif
    </div>
</flux:card>
