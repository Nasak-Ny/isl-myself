@if ($fitness['measurements'] !== null || $fitness['shortcuts']['createGoal'] || $fitness['shortcuts']['startPhase'] || isset($fitness['phase']['current']))
    <div role="group" aria-label="{{ __('Fitness shortcuts') }}" class="flex min-w-0 flex-wrap gap-2">
        @if ($fitness['shortcuts']['log'])
            <flux:button :href="route('fitness.body-progress', ['action' => 'log'])" size="sm" variant="primary" icon="plus" wire:navigate>{{ __('Log measurements') }}</flux:button>
        @endif
        @if ($fitness['shortcuts']['createGoal'])
            <flux:button :href="route('fitness.goals', ['action' => 'create'])" size="sm" icon="flag" wire:navigate>{{ __('Create goal') }}</flux:button>
        @endif
        @if ($fitness['shortcuts']['startPhase'])
            <flux:button :href="route('fitness.phases', ['action' => 'start'])" size="sm" icon="rectangle-stack" wire:navigate>{{ __('Start phase') }}</flux:button>
        @elseif (isset($fitness['phase']['current']))
            <flux:button :href="$fitness['phase']['link']['url']" size="sm" icon="rectangle-stack" wire:navigate>{{ __('View current phase') }}</flux:button>
        @endif
        @if ($fitness['measurements'] !== null)
            <flux:button :href="route('fitness.body-progress.analytics')" size="sm" icon="chart-bar" wire:navigate>{{ __('View progress analytics') }}</flux:button>
        @endif
    </div>
@endif
