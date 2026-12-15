@use('App\Support\DateDisplay')
@use('App\Support\HabitTimeline')

@php
    $icons = ['completed' => 'check', 'not_recorded' => 'x-mark', 'skipped' => 'minus', 'in_progress' => 'clock'];
@endphp

<flux:card class="min-w-0 space-y-3">
    <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
        <div class="min-w-0 space-y-1">
            <flux:heading level="2">{{ __('Completion calendar') }}</flux:heading>
            <flux:text class="wrap-anywhere">{{ $calendar['name'] }} · {{ $calendar['month']->locale(app()->getLocale())->translatedFormat('F Y') }}</flux:text>
        </div>
        <div class="flex gap-1">
            <flux:button type="button" icon="chevron-left" variant="ghost" class="min-h-10"
                :disabled="! $calendar['previous']" :aria-label="__('Previous month')" wire:click="moveCalendar(-1)" />
            <flux:button type="button" icon="chevron-right" variant="ghost" class="min-h-10"
                :disabled="! $calendar['next']" :aria-label="__('Next month')" wire:click="moveCalendar(1)" />
        </div>
    </div>

    <div class="grid grid-cols-7 gap-1 text-center text-sm tabular-nums">
        @foreach (range(0, 6) as $offset)
            <span class="text-xs text-zinc-600 dark:text-zinc-300">{{ $calendar['month']->startOfWeek(1)->addDays($offset)->locale(app()->getLocale())->isoFormat('dd') }}</span>
        @endforeach
        @for ($offset = 1; $offset < $calendar['month']->dayOfWeekIso; $offset++)
            <span aria-hidden="true"></span>
        @endfor
        @foreach ($calendar['days'] as $cell)
            <div @class([
                'min-w-0 rounded-md border border-zinc-200 px-0.5 py-1.5 dark:border-white/10',
                'bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300' => $cell['state'] === 'completed',
                'text-zinc-500 dark:text-zinc-400' => $cell['state'] === null,
            ])>
                <time datetime="{{ $cell['date']->toDateString() }}">
                    <span class="sr-only">{{ DateDisplay::general($cell['date']) }}</span>
                    <span aria-hidden="true">{{ $cell['date']->day }}</span>
                </time>
                @if ($cell['state'] !== null)
                    <flux:icon :name="$icons[$cell['state']]" variant="micro" class="mx-auto size-4" aria-hidden="true" />
                    <span class="sr-only">{{ __(HabitTimeline::STATES[$cell['state']]) }}</span>
                @endif
            </div>
        @endforeach
    </div>
    <ul class="flex flex-wrap gap-x-4 gap-y-2 text-xs text-zinc-600 dark:text-zinc-300">
        @foreach (HabitTimeline::STATES as $state => $label)
            <li class="flex items-center gap-1"><flux:icon :name="$icons[$state]" variant="micro" class="size-4" aria-hidden="true" />{{ __($label) }}</li>
        @endforeach
    </ul>
</flux:card>
