<div role="status" class="min-h-5 text-sm text-zinc-600 dark:text-zinc-400">
    <p wire:loading.delay wire:target="{{ $targets }}">{{ __('Updating results…') }}</p>
    @if ($pending)
        <p wire:loading.remove wire:target="{{ $targets }}">
            @if ($pending === 'incomplete')
                {{ __('Enter both dates to apply the range.') }}
            @endif
            {{ __('Showing results for the last valid filters.') }}
        </p>
    @endif
</div>
