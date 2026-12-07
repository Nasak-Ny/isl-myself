<div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
    <flux:text size="sm">{{ trans_choice(':count food entry|:count food entries', $day['count']) }}</flux:text>
    @if ($day['estimated'])
        <flux:badge size="sm" color="amber">{{ __('Includes estimates') }}</flux:badge>
    @endif
</div>
@if ($day['count'] === 0)
    <flux:text>{{ __('No food logged for this date.') }}</flux:text>
@endif
@if ($day['count'] > 0 || $comparisons !== [])
    @include('fitness.food-diary-totals', [
        'totals' => $day['nutrients'], 'compact' => false, 'comparisons' => $comparisons,
        'showLogged' => $day['count'] > 0, 'columnClasses' => 'gap-y-4',
    ])
@endif
@if ((($showIntakeNote ?? false) && $day['count'] > 0) || $comparisons === [])
    <flux:text size="sm">
        @if (($showIntakeNote ?? false) && $day['count'] > 0){{ __('Logged so far today.') }}@endif
        @if ($comparisons === []){{ __('No targets apply to this date.') }}@endif
    </flux:text>
@endif
