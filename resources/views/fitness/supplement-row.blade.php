@use('App\Models\Supplement')
@use('App\Models\SupplementScheduleWindow')
@use('App\Support\DateDisplay')

@php
    $day = $supplement->localDate($this->clock);
    $date = $day->toDateString();
    $archived = $supplement->archived_at !== null;
    $paused = $supplement->schedulePausedOn($day);
    $windows = $archived ? collect() : $supplement->scheduleWindows;
    $todaySlots = $windows->filter(fn ($window) => $window->starts_on->toDateString() <= $date
        && ($window->ends_on === null || $window->ends_on->toDateString() > $date));
    $pending = $windows->first(fn ($window) => $window->starts_on->toDateString() > $date)?->starts_on
        ?? $todaySlots->first()?->ends_on;
    $pendingStatus = $supplement->schedule_status_on?->toDateString() > $date ? $supplement->schedule_status_on : null;
    $unit = __(Supplement::UNITS[$supplement->unit]);
@endphp

<li wire:key="supplement-{{ $supplement->id }}" class="flex min-w-0 flex-wrap items-start justify-between gap-3 p-4">
    <div class="min-w-0 flex-1 basis-56 space-y-2">
        <div class="flex min-w-0 flex-wrap items-baseline gap-2">
            <flux:heading level="2" class="wrap-anywhere">{{ $supplement->name }}</flux:heading>
            @if ($archived || $paused)
                <flux:badge size="sm">{{ $archived ? __('Archived') : __('Paused') }}</flux:badge>
            @endif
        </div>
        <flux:text size="sm" class="wrap-anywhere">{{ $supplement->default_amount }} {{ $unit }} · {{ $supplement->timezone }}</flux:text>
        @unless ($archived)
            @if ($todaySlots->isEmpty())
                <flux:text size="sm">{{ __('No active intake slots.') }}</flux:text>
            @else
                <ul class="space-y-1">
                    @foreach ($todaySlots as $window)
                        <li wire:key="supplement-window-{{ $window->id }}">
                            <flux:text size="sm" class="wrap-anywhere">
                                <span class="font-medium">{{ $window->label }}</span> · {{ $window->amount }} {{ __(Supplement::UNITS[$window->unit]) }} ·
                                {{ $window->weekdays === null ? __('Daily') : implode(', ', array_map(fn ($weekday) => __(SupplementScheduleWindow::WEEKDAYS[$weekday]), $window->weekdays)) }}
                            </flux:text>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($pendingStatus !== null)
                <flux:text size="sm">{{ __($supplement->schedule_paused ? 'Pauses on :date.' : 'Resumes on :date.', ['date' => DateDisplay::general($pendingStatus)]) }}</flux:text>
            @elseif ($pending !== null)
                <flux:text size="sm">{{ __('Schedule changes on :date.', ['date' => DateDisplay::general($pending)]) }}</flux:text>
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
