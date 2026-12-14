@php($saved = $recovery['readings'] !== null)

@if ($saved)
    <flux:text size="sm">{{ __('Recovery check-in is saved.') }}</flux:text>
    @include('fitness.recovery-readings', ['readings' => $recovery['readings'], 'compact' => true])
@else
    <flux:text>{{ __('No recovery check-in for this date.') }}</flux:text>
@endif

@if ($recovery['canOpen'])
    <flux:button :href="route('fitness.recovery', ['date' => $recovery['date']] + ($saved ? ['edit' => '1'] : []))"
        size="sm" :variant="$saved ? 'ghost' : 'filled'" :icon="$saved ? 'pencil-square' : 'plus'"
        class="mt-auto min-h-10 self-start" wire:navigate>
        {{ $saved ? __('Edit recovery check-in') : __('Log a check-in') }}
    </flux:button>
@endif
