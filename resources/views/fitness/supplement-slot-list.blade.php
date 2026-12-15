@use('App\Models\Supplement')
@use('App\Models\SupplementScheduleWindow')

<ul class="space-y-1">
    @foreach ($slots as $window)
        <li wire:key="supplement-window-{{ $window->id }}">
            <flux:text size="sm" class="wrap-anywhere">
                <span class="font-medium">{{ $window->label }}</span> · {{ Supplement::quantityLabel($window->amount, $window->unit) }} ·
                {{ $window->weekdays === null ? __('Daily') : implode(', ', array_map(fn ($weekday) => __(SupplementScheduleWindow::WEEKDAYS[$weekday]), $window->weekdays)) }}
            </flux:text>
        </li>
    @endforeach
</ul>
