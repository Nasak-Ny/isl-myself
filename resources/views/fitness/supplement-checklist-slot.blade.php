@use('App\Models\Supplement')
@use('App\Support\DateDisplay')

@php
    $window = $slot['window'] ?? null;
    $intake = $window === null ? $entry : ($slot['intake'] ?? null);
    $logged = $intake?->recorded_at !== null;
    $name = $intake?->supplement_name ?? $window?->supplement_name;
    $archived = $supplement->archived_at !== null;
    $canChange = $window === null ? ! $archived : $slot['editable'];
    $date = $day->toDateString();
@endphp

<li wire:key="supplement-checklist-{{ $window === null ? 'intake-'.$intake->id : 'slot-'.$window->id.'-'.$date }}"
    class="flex min-w-0 flex-wrap items-center justify-between gap-2 py-3">
    <div class="min-w-0 flex-1 basis-48 space-y-1">
        <div class="flex min-w-0 flex-wrap items-baseline gap-2">
            <flux:heading level="3" class="wrap-anywhere">{{ $name }}</flux:heading>
            @if ($archived)
                <flux:badge size="sm">{{ __('Archived') }}</flux:badge>
            @endif
        </div>
        @if ($window !== null)
            <flux:text size="sm" class="wrap-anywhere">
                {{ $window->label }} · {{ __('Planned :amount', ['amount' => Supplement::quantityLabel($window->amount, $window->unit)]) }}
            </flux:text>
        @endif
        @if ($logged && $intake->amount !== null)
            <flux:text size="sm">{{ __('Recorded :amount', ['amount' => Supplement::quantityLabel($intake->amount, $intake->unit)]) }}</flux:text>
        @endif
        @if ($date !== $today->toDateString())
            <flux:text size="sm"><time datetime="{{ $date }}">{{ DateDisplay::general($day) }}</time></flux:text>
        @endif
    </div>
    @if ($canChange)
        @if ($logged)
            <flux:button type="button" size="sm" variant="ghost" class="min-h-10"
                wire:click="undoIntake({{ $supplement->id }}, {{ $intake->id }}, @js($date), {{ $intake->revision }})"
                wire:target="undoIntake" wire:loading.attr="disabled"
                :aria-label="__('Undo intake for :name', ['name' => $window === null ? $name : $name.' · '.$window->label])">{{ __('Undo') }}</flux:button>
        @else
            <flux:button type="button" size="sm" class="min-h-10"
                wire:click="openPlanned({{ $supplement->id }}, {{ $window->id }}, @js($date), {{ $intake->revision ?? 0 }})"
                wire:target="openPlanned" wire:loading.attr="disabled"
                :aria-label="__('Log intake for :name', ['name' => $name.' · '.$window->label])">{{ __('Log intake') }}</flux:button>
        @endif
    @endif
</li>
