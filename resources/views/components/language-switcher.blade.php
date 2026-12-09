<form method="POST" action="{{ route('locale.update') }}" data-language-switcher {{ $attributes->class('min-w-0') }}>
    @csrf

    <div role="group" aria-label="{{ __('Language') }}" class="flex flex-wrap gap-1">
        @foreach (config('app.supported_locales') as $locale => $label)
            <flux:button
                type="submit"
                name="locale"
                :value="$locale"
                :lang="$locale"
                :variant="app()->isLocale($locale) ? 'filled' : 'ghost'"
                aria-pressed="{{ app()->isLocale($locale) ? 'true' : 'false' }}"
                size="sm"
            >
                {{ $label }}
            </flux:button>
        @endforeach
    </div>

    <flux:error name="locale" />
</form>
