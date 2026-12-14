@use('App\Models\RecoveryEntry')

<dl class="grid min-w-0 grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-4">
    <div class="min-w-0">
        <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Sleep duration') }}</dt>
        @php($seconds = $entry->sleep_duration_seconds)
        <dd class="font-medium tabular-nums">
            {{ $seconds === null ? __('Not recorded') : __(':hours h :minutes min', [
                'hours' => intdiv($seconds, 3600), 'minutes' => intdiv($seconds, 60) % 60,
            ]) }}
        </dd>
    </div>
    @foreach (RecoveryEntry::RATINGS as $field => $rating)
        @php($level = $entry->{$field})
        <div class="min-w-0">
            <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __($rating['label']) }}</dt>
            <dd class="font-medium tabular-nums">
                {{ $level === null ? __('Not recorded') : $level.' · '.__($rating['levels'][$level]) }}
            </dd>
        </div>
    @endforeach
</dl>

@if ($entry->notes !== null)
    <div class="space-y-1">
        <flux:heading level="3" size="sm">{{ __('Notes') }}</flux:heading>
        <p class="whitespace-pre-wrap wrap-anywhere">{{ $entry->notes }}</p>
    </div>
@endif
