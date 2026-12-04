@use('App\Support\DateDisplay')
@use('Carbon\CarbonInterface')

@php
    $first = $calendarMonth->startOfWeek(CarbonInterface::MONDAY);
    $last = $calendarMonth->endOfMonth()->startOfDay()->startOfWeek(CarbonInterface::MONDAY);
@endphp

<flux:card class="min-w-0 space-y-3">
    <flux:heading level="2" size="lg">{{ __('Activity calendar') }}</flux:heading>
    @if (count($months) > 1)
        <flux:select wire:model.live="monthInput" :label="__('Calendar month')">
            @foreach ($months as $key => $month)
                <flux:select.option :value="$key">{{ $month->locale(app()->getLocale())->translatedFormat('F Y') }}</flux:select.option>
            @endforeach
        </flux:select>
    @endif
    <table class="w-full table-fixed border-separate border-spacing-1 text-center text-xs">
        <caption class="pb-2 text-start text-sm text-zinc-600 dark:text-zinc-400">{{ $calendarMonth->locale(app()->getLocale())->translatedFormat('F Y') }} · {{ __('Completed workouts') }}</caption>
        <thead>
            <tr>
                @for ($weekday = 0; $weekday < 7; $weekday++)
                    <th scope="col" class="pb-1 font-medium wrap-anywhere">{{ $first->addDays($weekday)->locale(app()->getLocale())->isoFormat('ddd') }}</th>
                @endfor
            </tr>
        </thead>
        <tbody>
            @for ($week = $first; $week <= $last; $week = $week->addWeek())
                <tr wire:key="workout-calendar-week-{{ $week->toDateString() }}">
                    @for ($column = 0; $column < 7; $column++)
                        @php
                            $date = $week->addDays($column);
                            $visibleDay = $date->month === $calendarMonth->month && $date >= $period['start'] && $date <= $period['end'];
                            $count = $days[$date->toDateString()]['workouts'] ?? 0;
                        @endphp
                        @if ($visibleDay)
                            <td wire:key="workout-day-{{ $date->toDateString() }}" @class([
                                'rounded-md py-1.5 align-top tabular-nums',
                                'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/50 dark:text-emerald-100' => $count > 0,
                                'bg-zinc-100 text-zinc-600 dark:bg-white/5 dark:text-zinc-400' => $count === 0,
                            ])>
                                <span class="sr-only">{{ DateDisplay::general($date) }} · {{ trans_choice(':count workout|:count workouts', $count) }}</span>
                                <span aria-hidden="true" class="block">{{ $date->day }}</span>
                                <span aria-hidden="true" class="block font-semibold">{{ $count > 0 ? $count : '–' }}</span>
                            </td>
                        @else
                            <td></td>
                        @endif
                    @endfor
                </tr>
            @endfor
        </tbody>
    </table>
</flux:card>
