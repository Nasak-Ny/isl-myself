@use('App\Support\DateDisplay')
@use('App\Support\NutritionAnalytics', 'Analytics')
@use('Carbon\CarbonInterface')

@php
    $firstWeek = $calendarMonth->startOfWeek(CarbonInterface::MONDAY);
    $lastWeek = $calendarMonth->endOfMonth()->startOfDay()->startOfWeek(CarbonInterface::MONDAY);
@endphp

<flux:card class="min-w-0 space-y-4" data-nutrition-coverage>
    <div class="flex flex-wrap items-end justify-between gap-3">
        <flux:heading level="2" size="lg">{{ __('Logging coverage') }}</flux:heading>
        @if (count($months) > 1)
            <div class="w-full sm:max-w-56">
                <flux:select wire:model.live.change="monthInput" :label="__('Calendar month')">
                    @foreach ($months as $key => $choice)
                        <flux:select.option :value="$key">{{ $choice->locale(app()->getLocale())->translatedFormat('F Y') }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        @endif
    </div>

    <dl class="grid min-w-0 grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            __('Calendar days') => $coverage['calendar'], __('Logged days') => $coverage['logged'],
            __('Days without entries') => $coverage['missing'], __('Coverage') => __(':value%', ['value' => Analytics::number($coverage['percent'], 1)]),
        ] as $label => $value)
            <div class="min-w-0">
                <dt class="text-sm text-zinc-600 wrap-anywhere dark:text-zinc-400">{{ $label }}</dt>
                <dd class="font-semibold tabular-nums">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <table class="w-full max-w-xl table-fixed border-separate border-spacing-1 text-center text-xs">
        <caption class="pb-2 text-start text-sm text-zinc-600 dark:text-zinc-400">{{ $calendarMonth->locale(app()->getLocale())->translatedFormat('F Y') }}</caption>
        <thead>
            <tr>
                @for ($weekday = 0; $weekday < 7; $weekday++)
                    <th scope="col" class="pb-1 font-medium wrap-anywhere">{{ $firstWeek->addDays($weekday)->locale(app()->getLocale())->isoFormat('ddd') }}</th>
                @endfor
            </tr>
        </thead>
        <tbody>
            @for ($week = $firstWeek; $week <= $lastWeek; $week = $week->addWeek())
                <tr wire:key="nutrition-calendar-{{ $week->toDateString() }}">
                    @for ($column = 0; $column < 7; $column++)
                        @php
                            $date = $week->addDays($column);
                            $key = $date->toDateString();
                            $visible = $date->month === $calendarMonth->month && isset($days[$key]);
                            $logged = ($days[$key]['totals']['count'] ?? 0) > 0;
                        @endphp
                        @if ($visible)
                            <td wire:key="nutrition-calendar-day-{{ $key }}" data-nutrition-logged="{{ $logged ? 'true' : 'false' }}"
                                @class([
                                    'rounded-md py-2 tabular-nums',
                                    'bg-emerald-100 font-semibold text-emerald-900 dark:bg-emerald-900/50 dark:text-emerald-100' => $logged,
                                    'bg-zinc-100 text-zinc-600 dark:bg-white/5 dark:text-zinc-400' => !$logged,
                                ])>
                                <span class="sr-only">{{ DateDisplay::general($date) }} · {{ $logged ? __('Food logged') : __('No food logged') }}</span>
                                <span aria-hidden="true">{{ $date->day }}</span>
                            </td>
                        @else
                            <td></td>
                        @endif
                    @endfor
                </tr>
            @endfor
        </tbody>
    </table>
    <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-zinc-600 dark:text-zinc-400">
        <span class="inline-flex items-center gap-2"><span aria-hidden="true" class="size-3 shrink-0 rounded bg-emerald-200 dark:bg-emerald-900"></span>{{ __('Food logged') }}</span>
        <span class="inline-flex items-center gap-2"><span aria-hidden="true" class="size-3 shrink-0 rounded bg-zinc-200 dark:bg-white/10"></span>{{ __('No food logged') }}</span>
    </div>
    <flux:text size="sm">{{ __('A logged day contains at least one entry.') }}</flux:text>
</flux:card>
