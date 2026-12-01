@use('App\Models\Goal')
@use('App\Support\DateDisplay')
@use('App\Support\FitnessGoalMeasurement')

<flux:card wire:key="goal-{{ $goal->id }}" class="flex min-w-0 flex-col gap-4">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div class="min-w-0">
            <flux:heading level="2" size="lg" class="wrap-anywhere">{{ $goal->title }}</flux:heading>
            <flux:text>{{ __(Goal::KINDS[$goal->kind]) }}</flux:text>
        </div>
        <flux:badge size="sm" :color="match ($goal->status) {
            'active' => 'emerald',
            'paused' => 'amber',
            'completed' => 'sky',
            default => 'zinc',
        }">{{ __(Goal::STATUSES[$goal->status]) }}</flux:badge>
    </div>

    @if ($goal->kind !== 'custom')
        <div>
            <p class="font-medium">
                {{ $goal->effectiveTarget === null ? __('No target is effective today.') : FitnessGoalMeasurement::describe($goal->effectiveTarget, $goal->kind, $units) }}
            </p>
            <flux:text class="mt-1">{{ __('Automatic progress tracking will be available with body measurements and progress analytics.') }}</flux:text>
        </div>
    @endif

    <dl class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
        <div>
            <dt class="text-zinc-600 dark:text-zinc-400">{{ __('Start date') }}</dt>
            <dd>{{ DateDisplay::general($goal->start_date) }}</dd>
        </div>
        @if ($goal->target_date)
            <div>
                <dt class="text-zinc-600 dark:text-zinc-400">{{ __('Target date') }}</dt>
                <dd>{{ DateDisplay::general($goal->target_date) }}</dd>
            </div>
        @endif
    </dl>

    @if ($goal->notes !== null)
        <flux:text class="whitespace-pre-wrap wrap-anywhere">{{ $goal->notes }}</flux:text>
    @endif

    @if ($goal->isEditable() || $goal->kind !== 'custom' || $goal->allowedTransitions() !== [])
        <div class="mt-auto flex flex-wrap gap-1 border-t border-zinc-200 pt-3 dark:border-white/10">
            @if ($goal->isEditable())
                <flux:button wire:click="edit({{ $goal->id }})" variant="ghost" size="sm" icon="pencil-square">{{ __('Edit goal') }}</flux:button>
            @endif
            @if ($goal->kind !== 'custom')
                <flux:button wire:click="showHistory({{ $goal->id }})" variant="ghost" size="sm" icon="clock">{{ __('Target history') }}</flux:button>
            @endif
            @foreach ($goal->allowedTransitions() as $status)
                @php($label = match ($status) {
                    'active' => 'Resume goal',
                    'paused' => 'Pause goal',
                    'completed' => 'Complete goal',
                    'archived' => 'Archive goal',
                })
                @if (in_array($status, ['completed', 'archived'], true))
                    <flux:button wire:click="changeStatus({{ $goal->id }}, '{{ $status }}')" wire:confirm="{{ $status === 'completed' ? __('Mark this goal as completed?') : __('Archive this goal? Archived goals stay in your history.') }}" variant="ghost" size="sm">{{ __($label) }}</flux:button>
                @else
                    <flux:button wire:click="changeStatus({{ $goal->id }}, '{{ $status }}')" variant="ghost" size="sm">{{ __($label) }}</flux:button>
                @endif
            @endforeach
        </div>
    @endif
</flux:card>
