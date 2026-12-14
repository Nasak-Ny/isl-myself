<div wire:key="visibility-{{ $moduleKey }}">
    <flux:switch :checked="$visibility[$moduleKey]" data-module-toggle="{{ $moduleKey }}" wire:ignore.self
        :label="__('Show :domain in my workspace', ['domain' => __($module['name'])])"
        :description="__($module['help'])"
        x-effect="syncSwitch($el, $el.dataset.moduleToggle)"
        x-on:change="change($el.dataset.moduleToggle, $el.checked)"
        x-bind:aria-busy="saving[$el.dataset.moduleToggle] || null"
        class="aria-busy:opacity-60" />
    <span class="sr-only" role="status" x-text="saving[@js($moduleKey)] ? @js(__('Saving module preference…')) : ''"></span>
    <p x-cloak x-show="failed[@js($moduleKey)]" role="alert" class="mt-1 text-sm text-red-700 dark:text-red-400">
        {{ __('Could not save this module preference. Try again.') }}
    </p>
</div>
