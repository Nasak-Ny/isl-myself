@use('App\Support\ExerciseClassification', 'Classification')

<flux:card wire:key="exercise-{{ $exercise->id }}" class="flex min-w-0 flex-wrap items-center justify-between gap-x-6 gap-y-4">
    <div class="min-w-0 flex-1 basis-56 space-y-1">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <flux:heading level="2" class="wrap-anywhere">{{ $exercise->displayName(app()->getLocale()) }}</flux:heading>
            <flux:badge size="sm" :color="$exercise->isShared() ? 'zinc' : 'emerald'">{{ $exercise->isShared() ? __('Shared') : __('Personal') }}</flux:badge>
        </div>
        <flux:text size="sm" class="wrap-anywhere">{{ $exercise->muscles->where('role', 'primary')->map(fn ($muscle) => __(Classification::MUSCLES[$muscle->muscle_key]))->implode(' · ') }}</flux:text>
        <flux:text size="sm">
            {{ __(Classification::EQUIPMENT[$exercise->equipment_type]) }}
            @if ($exercise->load_convention !== null && $exercise->load_convention !== 'bodyweight')
                <span class="px-1" aria-hidden="true">·</span>{{ __(Classification::LOADS[$exercise->load_convention]['label']) }}
            @endif
        </flux:text>
    </div>
    <div class="flex max-w-full flex-wrap items-center gap-2">
        <flux:button size="sm" wire:click="showDetails({{ $exercise->id }})">{{ __('View details') }}</flux:button>
        @if (! $exercise->isShared())
            @if ($exercise->archived_at === null)
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :exercise', ['exercise' => $exercise->name])" />
                    <flux:menu>
                        <flux:menu.item icon="pencil-square" wire:click="editExercise({{ $exercise->id }})">{{ __('Edit exercise') }}</flux:menu.item>
                        <flux:menu.item icon="archive-box" wire:click="confirmArchive({{ $exercise->id }})">{{ __('Archive') }}</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            @else
                <flux:button size="sm" variant="ghost" wire:click="restoreExercise({{ $exercise->id }})">{{ __('Restore') }}</flux:button>
            @endif
        @endif
    </div>
</flux:card>
