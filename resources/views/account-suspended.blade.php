<x-layouts::auth :title="__('Account suspended')">
    <div class="space-y-4">
        <flux:heading level="1" size="xl">{{ __('Account suspended') }}</flux:heading>
        <flux:text>{{ __('Your account is currently suspended. Contact the application administrator for assistance.') }}</flux:text>
        <flux:button :href="route('login')" variant="primary">{{ __('Back to sign in') }}</flux:button>
    </div>
</x-layouts::auth>
