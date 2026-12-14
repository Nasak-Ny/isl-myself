@use('App\Models\RecoveryEntry')

@include('fitness.recovery-readings', ['readings' => $entry->only(['sleep_duration_seconds', ...array_keys(RecoveryEntry::RATINGS)])])

@if ($entry->notes !== null)
    <div class="space-y-1">
        <flux:heading level="3" size="sm">{{ __('Notes') }}</flux:heading>
        <p class="whitespace-pre-wrap wrap-anywhere">{{ $entry->notes }}</p>
    </div>
@endif
