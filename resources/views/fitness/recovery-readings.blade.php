@use('App\Models\RecoveryEntry')
@use('App\Support\RecoveryAnalytics')

<dl @class(['grid min-w-0 grid-cols-2 gap-x-4 gap-y-3', 'sm:grid-cols-4' => ! ($compact ?? false)])>
    <div class="min-w-0">
        <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Sleep duration') }}</dt>
        <dd class="font-medium tabular-nums">{{ RecoveryAnalytics::display('sleep_duration_seconds', $readings['sleep_duration_seconds']) }}</dd>
    </div>
    @foreach (RecoveryEntry::RATINGS as $field => $rating)
        @php($level = $readings[$field])
        <div class="min-w-0">
            <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __($rating['label']) }}</dt>
            <dd class="font-medium tabular-nums">
                {{ $level === null ? __('Not recorded') : $level.' · '.__($rating['levels'][$level]) }}
            </dd>
        </div>
    @endforeach
</dl>
