@use('App\Models\Supplement')
@use('App\Support\DateDisplay')
@use('Illuminate\Support\Arr')

@php
    $day = $supplement->localDate($this->clock);
    $date = $day->toDateString();
    $archived = $supplement->archived_at !== null;
    $paused = $supplement->schedulePausedOn($day);
    $windows = $archived ? collect() : $supplement->scheduleWindows;
    $todaySlots = $windows->filter(fn ($window) => $window->starts_on->toDateString() <= $date
        && ($window->ends_on === null || $window->ends_on->toDateString() > $date));
    $pendingSlots = $windows->filter(fn ($window) => $window->starts_on->toDateString() > $date);
    $pendingDate = $pendingSlots->first()?->starts_on
        ?? $todaySlots->first()?->ends_on;
    $pendingStatus = $supplement->schedule_status_on?->toDateString() > $date ? $supplement->schedule_status_on : null;
    $slotDetails = fn ($slots) => $slots->map(fn ($window) => Arr::except($window->snapshot(), 'supplement_name'))->values()->all();
    $hasPendingChanges = $pendingStatus !== null || ($pendingDate !== null && $slotDetails($todaySlots) !== $slotDetails($pendingSlots));
@endphp

<li wire:key="supplement-{{ $supplement->id }}" class="flex min-w-0 flex-wrap items-start justify-between gap-3 p-4">
    <div class="min-w-0 flex-1 basis-56 space-y-2">
        <div class="flex min-w-0 flex-wrap items-baseline gap-2">
            <flux:heading level="2" class="wrap-anywhere">{{ $supplement->name }}</flux:heading>
            @if ($archived || $paused)
                <flux:badge size="sm">{{ $archived ? __('Archived') : __('Paused') }}</flux:badge>
            @endif
        </div>
        <flux:text size="sm">{{ Supplement::quantityLabel($supplement->default_amount, $supplement->unit) }}</flux:text>
        @unless ($archived)
            <section aria-labelledby="supplement-current-{{ $supplement->id }}" class="space-y-1.5">
                <flux:heading id="supplement-current-{{ $supplement->id }}" level="3">{{ __('Current intake slots') }}</flux:heading>
                @if ($todaySlots->isEmpty())
                    <flux:text size="sm">{{ __('No active intake slots.') }}</flux:text>
                @else
                    @include('fitness.supplement-slot-list', ['slots' => $todaySlots])
                @endif
            </section>

            @if ($hasPendingChanges)
                <section aria-labelledby="supplement-pending-{{ $supplement->id }}"
                    class="space-y-1.5 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 dark:border-white/10 dark:bg-white/5">
                    <flux:heading id="supplement-pending-{{ $supplement->id }}" level="3">{{ __('Pending schedule changes') }}</flux:heading>
                    @if ($pendingStatus !== null)
                        <flux:text size="sm">{{ __($supplement->schedule_paused ? 'Pauses on :date.' : 'Resumes on :date.', ['date' => DateDisplay::general($pendingStatus)]) }}</flux:text>
                    @else
                        <flux:text size="sm">{{ __('Schedule changes on :date.', ['date' => DateDisplay::general($pendingDate)]) }}</flux:text>
                    @endif
                    @if ($pendingSlots->isEmpty())
                        <flux:text size="sm">{{ __('No intake slots after this change.') }}</flux:text>
                    @elseif ($pendingStatus === null || ! $supplement->schedule_paused)
                        @include('fitness.supplement-slot-list', ['slots' => $pendingSlots])
                    @endif
                </section>
            @endif
        @endunless
    </div>

    <div class="flex flex-wrap items-center gap-1.5">
        @if ($archived)
            <flux:button size="sm" variant="ghost" class="min-h-10"
                wire:click="changeStatus({{ $supplement->id }}, {{ $supplement->revision }}, 'restore')" wire:loading.attr="disabled" wire:target="changeStatus">{{ __('Restore') }}</flux:button>
        @else
            <flux:button size="sm" variant="ghost" class="min-h-10"
                wire:click="editSupplement({{ $supplement->id }})" wire:loading.attr="disabled" wire:target="editSupplement">{{ __('Edit') }}</flux:button>
            <flux:dropdown align="end">
                <flux:button variant="ghost" icon="ellipsis-horizontal" class="min-h-10 min-w-10"
                    :aria-label="__('Actions for :item', ['item' => $supplement->name])" />
                <flux:menu>
                    @if ($supplement->schedule_paused)
                        <flux:menu.item icon="play" wire:click="changeStatus({{ $supplement->id }}, {{ $supplement->revision }}, 'resume')">{{ __('Resume') }}</flux:menu.item>
                    @else
                        <flux:menu.item icon="pause" wire:click="changeStatus({{ $supplement->id }}, {{ $supplement->revision }}, 'pause')">{{ __('Pause') }}</flux:menu.item>
                    @endif
                    <flux:menu.item icon="archive-box" wire:click="confirmArchive({{ $supplement->id }}, {{ $supplement->revision }})">{{ __('Archive') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        @endif
    </div>
</li>
