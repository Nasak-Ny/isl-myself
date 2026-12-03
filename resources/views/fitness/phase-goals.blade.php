@use('App\Models\Goal')

@if ($goals->isEmpty())
    <flux:text>{{ $empty }}</flux:text>
@else
    <ul class="divide-y divide-zinc-100 dark:divide-white/10">
        @foreach ($goals as $goal)
            <li wire:key="phase-goal-{{ $context }}-{{ $goal->id }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-2.5">
                <span class="min-w-0 flex-1 basis-36 text-sm font-medium wrap-anywhere">{{ $goal->title }}</span>
                <div class="flex flex-wrap items-center gap-2">
                    <flux:badge size="sm" rounded :color="match ($goal->status) {
                        'active' => 'emerald',
                        'paused' => 'amber',
                        'completed' => 'sky',
                        default => 'zinc',
                    }">{{ __(Goal::STATUSES[$goal->status]) }}</flux:badge>
                    @if ($action === 'link')
                        <flux:button wire:click="linkGoal({{ $goal->id }})" variant="ghost" size="sm">{{ __('Link goal') }}</flux:button>
                    @elseif ($action === 'unlink')
                        <flux:button wire:click="unlinkGoal({{ $goal->id }})" variant="ghost" size="sm">{{ __('Remove link') }}</flux:button>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
@endif
@if ($goals->hasPages())
    {{ $goals->links(data: ['scrollTo' => false]) }}
@endif
