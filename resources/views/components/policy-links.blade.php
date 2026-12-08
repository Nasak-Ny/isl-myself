@props(['newTab' => false])

<nav aria-label="{{ __('policies.links') }}" {{ $attributes->class('flex flex-wrap gap-x-4 gap-y-2 text-sm') }}>
    <flux:link :href="route('policy.privacy')" :target="$newTab ? '_blank' : null" :rel="$newTab ? 'noopener' : null">
        {{ __('policies.privacy.title') }}
        @if ($newTab)
            <span class="sr-only">{{ __('policies.new_tab') }}</span>
        @endif
    </flux:link>
    <flux:link :href="route('policy.terms')" :target="$newTab ? '_blank' : null" :rel="$newTab ? 'noopener' : null">
        {{ __('policies.terms.title') }}
        @if ($newTab)
            <span class="sr-only">{{ __('policies.new_tab') }}</span>
        @endif
    </flux:link>
</nav>
