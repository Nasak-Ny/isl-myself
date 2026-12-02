@use('App\Support\DateDisplay')

<dl class="flex min-w-0 flex-wrap gap-x-6 gap-y-2 rounded-xl border border-zinc-200/70 bg-zinc-50 px-4 py-3 text-sm dark:border-white/10 dark:bg-white/5">
    <div>
        <dt class="text-xs text-zinc-600 dark:text-zinc-400">{{ __('Start date') }}</dt>
        <dd class="mt-1 font-medium text-zinc-800 tabular-nums dark:text-zinc-200">
            <time datetime="{{ $phase->start_date->toDateString() }}">{{ DateDisplay::general($phase->start_date) }}</time>
        </dd>
    </div>
    @if ($phase->end_date !== null)
        <div>
            <dt class="text-xs text-zinc-600 dark:text-zinc-400">{{ __('End date') }}</dt>
            <dd class="mt-1 font-medium text-zinc-800 tabular-nums dark:text-zinc-200">
                <time datetime="{{ $phase->end_date->toDateString() }}">{{ DateDisplay::general($phase->end_date) }}</time>
            </dd>
        </div>
    @endif
    <div>
        <dt class="text-xs text-zinc-600 dark:text-zinc-400">{{ __('Calendar days') }}</dt>
        <dd class="mt-1 font-medium text-zinc-800 tabular-nums dark:text-zinc-200">{{ $phase->calendarDays($localDate) }}</dd>
    </div>
</dl>
