@use('App\Support\DateDisplay')
@use('App\Support\MeasurementAnalytics')

<li wire:key="habit-checklist-{{ $row['id'] }}" class="min-w-0 space-y-1 py-2">
    <label class="flex min-h-11 min-w-0 cursor-pointer items-center gap-3 rounded-lg px-2 py-2 hover:bg-zinc-50 dark:hover:bg-white/5">
        <input type="checkbox" data-habit-id="{{ $row['id'] }}" wire:ignore
            @checked($row['control']['checked'])
            x-effect="syncCheckbox($el)" x-on:change="change($el)"
            x-bind:aria-busy="Boolean(pending[$el.dataset.habitId]) || null"
            aria-describedby="habit-detail-{{ $row['id'] }} habit-error-{{ $row['id'] }}"
            class="peer size-5 shrink-0 accent-emerald-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 aria-busy:opacity-60 dark:accent-emerald-400 dark:focus-visible:outline-emerald-400" />
        <span class="min-w-0 flex-1 font-medium wrap-anywhere peer-checked:line-through">{{ $row['name'] }}</span>
    </label>

    <div id="habit-detail-{{ $row['id'] }}" class="min-w-0 space-y-1 ps-10 text-sm wrap-anywhere">
        @if ($row['category'] !== null)
            <flux:text size="sm">{{ $row['category'] }}</flux:text>
        @endif
        @if ($row['timezone'] !== $timezone)
            <flux:text size="sm">
                <time datetime="{{ $row['control']['date'] }}">{{ DateDisplay::general(MeasurementAnalytics::civilDate($row['control']['date'])) }}</time>
                · {{ $row['timezone'] }}
            </flux:text>
        @endif
        @if ($row['week'] !== null)
            <flux:text size="sm">
                {{ DateDisplay::general($row['week']['start']) }} – {{ DateDisplay::general($row['week']['end']) }}
            </flux:text>
            <p id="habit-weekly-progress-{{ $row['id'] }}" class="text-sm font-medium tabular-nums" aria-live="polite">
                {{ __(':done of :target days completed', ['done' => $row['week']['completed'], 'target' => $row['week']['target']]) }}
            </p>
            @if ($row['week']['target'] > 0)
                <progress max="{{ $row['week']['target'] }}" value="{{ min($row['week']['completed'], $row['week']['target']) }}"
                    aria-labelledby="habit-weekly-progress-{{ $row['id'] }}" class="block h-1.5 w-full max-w-48 accent-emerald-700 dark:accent-emerald-400"></progress>
            @endif
            @if ($row['week']['target'] < $row['week']['configuredTarget'])
                <flux:text size="sm">{{ __('Adjusted for a partial week') }}</flux:text>
            @endif
        @endif
    </div>

    <span role="status" class="sr-only">
        <span x-cloak x-show="pending[@js($row['id'])]">{{ __('Saving check-in…') }}</span>
    </span>
    <p id="habit-error-{{ $row['id'] }}" x-cloak x-show="failures[@js($row['id'])]" x-text="failures[@js($row['id'])]"
        role="alert" class="ps-10 text-sm text-red-700 dark:text-red-400"></p>
</li>
