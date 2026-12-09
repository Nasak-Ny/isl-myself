@use('App\Models\Goal')
@use('App\Support\DateDisplay')
@use('App\Support\FitnessGoalMeasurement')
@use('App\Support\FitnessGoalProgress')

@php($transitions = $goal->allowedTransitions())

<flux:card wire:key="goal-{{ $goal->id }}" class="flex min-w-0 flex-col gap-4 border-zinc-200/80! dark:border-white/10!">
    <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
        <div class="flex min-w-0 flex-1 basis-36 flex-col gap-1">
            <flux:heading level="2" size="lg" class="leading-snug font-semibold wrap-anywhere">{{ $goal->title }}</flux:heading>
            <flux:text class="text-zinc-600 dark:text-zinc-400">{{ $goal->recurrence_timezone === null ? __(Goal::KINDS[$goal->kind]) : __('Recurring goal') }}</flux:text>
        </div>
        <flux:badge size="sm" rounded
            :color="match ($goal->status) {
                'active' => 'emerald',
                'paused' => 'amber',
                'completed' => 'sky',
                default => 'zinc',
            }"
            :class="match ($goal->status) {
                'active' => 'dark:bg-emerald-400/15!',
                'paused' => 'dark:bg-amber-400/15!',
                'completed' => 'dark:bg-sky-400/15!',
                default => 'dark:bg-white/10!',
            }"
        >{{ __(Goal::STATUSES[$goal->status]) }}</flux:badge>
    </div>

    @if ($goal->recurrence_timezone !== null && $goal->isEditable())
        @include('fitness.recurring-goal-check-in')
    @elseif ($goal->kind !== 'custom')
        <div class="flex min-w-0 flex-col gap-1 rounded-xl border border-zinc-200/70 border-s-2 border-s-emerald-500/50 bg-zinc-50 px-4 py-3 dark:border-white/10 dark:border-s-emerald-400/35 dark:bg-white/5">
            <flux:text class="text-zinc-600 dark:text-zinc-400">{{ __('Current target') }}</flux:text>
            @if ($goal->effectiveTarget !== null)
                <p class="text-xl leading-snug font-semibold wrap-anywhere text-zinc-900 tabular-nums dark:text-white">
                    {{ FitnessGoalMeasurement::describe($goal->effectiveTarget, $goal->kind, $units) }}
                </p>
            @else
                <flux:text>{{ __('No target is effective today.') }}</flux:text>
            @endif
            @if ($analyticsVisible)
                @if ($goal->isEditable() && $goal->effectiveTarget !== null)
                    @include('fitness.goal-progress-summary', ['field' => FitnessGoalProgress::FIELDS[$goal->kind]])
                @endif
                <flux:button :href="route('fitness.body-progress.analytics', ['tab' => 'goals', 'goal' => $goal->id])"
                    wire:navigate variant="ghost" size="sm" icon-trailing="chevron-right" class="self-start">{{ __('Goal analytics') }}</flux:button>
            @endif
        </div>
    @endif

    @if ($goal->notes !== null)
        <flux:text class="leading-relaxed wrap-anywhere whitespace-pre-wrap text-zinc-600 dark:text-zinc-400">{{ $goal->notes }}</flux:text>
    @endif

    <dl class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
        <div>
            <dt class="text-xs text-zinc-600 dark:text-zinc-400">{{ __('Start date') }}</dt>
            <dd class="mt-1 font-medium text-zinc-800 tabular-nums dark:text-zinc-200">{{ DateDisplay::general($goal->start_date) }}</dd>
        </div>
        @if ($goal->target_date)
            <div>
                <dt class="text-xs text-zinc-600 dark:text-zinc-400">{{ __('Target date') }}</dt>
                <dd class="mt-1 font-medium text-zinc-800 tabular-nums dark:text-zinc-200">{{ DateDisplay::general($goal->target_date) }}</dd>
            </div>
        @endif
    </dl>

    @if ($goal->isEditable() || $goal->kind !== 'custom' || $goal->recurrence_timezone !== null || $transitions !== [])
        <div class="mt-auto flex items-start justify-between gap-2 border-t border-zinc-100 pt-3 dark:border-white/10">
            <div class="flex min-w-0 flex-wrap items-center gap-1">
                @if ($goal->isEditable())
                    <flux:button wire:click="edit({{ $goal->id }})" variant="ghost" size="sm" icon="pencil-square">{{ __('Edit goal') }}</flux:button>
                @endif
                @if ($goal->kind !== 'custom' || $goal->recurrence_timezone !== null)
                    <flux:button wire:click="showHistory({{ $goal->id }})" variant="ghost" size="sm" icon="clock">{{ $goal->recurrence_timezone === null ? __('Target history') : __('Completion history') }}</flux:button>
                @endif
            </div>

            @if ($transitions !== [])
                <flux:dropdown align="end" class="shrink-0">
                    <flux:button type="button" variant="ghost" size="sm" icon="ellipsis-horizontal" square :aria-label="__('More goal actions')" />

                    <flux:menu>
                        @foreach ($transitions as $status)
                            @php([$label, $icon, $confirmation] = match ($status) {
                                'active' => ['Resume goal', 'play', null],
                                'paused' => ['Pause goal', 'pause', null],
                                'completed' => ['Complete goal', 'check-circle', 'Mark this goal as completed?'],
                                'archived' => ['Archive goal', 'archive-box', 'Archive this goal? Archived goals stay in your history.'],
                            })
                            <flux:menu.item
                                wire:key="goal-{{ $goal->id }}-{{ $status }}"
                                wire:click="changeStatus({{ $goal->id }}, '{{ $status }}')"
                                :wire:confirm="$confirmation === null ? null : __($confirmation)"
                                :$icon
                            >{{ __($label) }}</flux:menu.item>
                        @endforeach
                    </flux:menu>
                </flux:dropdown>
            @endif
        </div>
    @endif
</flux:card>
