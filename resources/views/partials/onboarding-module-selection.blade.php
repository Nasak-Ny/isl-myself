<div class="space-y-2">
    <flux:heading size="xl" level="1">{{ __('Choose your modules') }}</flux:heading>
    <flux:text>{{ __('Show the features you want in your workspace. Hiding a feature keeps its data.') }}</flux:text>
</div>

<flux:error name="moduleSelections" />

@foreach ($this->moduleOptions as $key => $feature)
    @continue(isset($feature['parent']))
    @php($children = array_filter($this->moduleOptions, fn ($option) => ($option['parent'] ?? null) === $key))

    <flux:card wire:key="onboarding-module-{{ $key }}" class="flex min-w-0 flex-col gap-4">
        <flux:switch
            wire:model="moduleSelections.{{ $key }}"
            :label="__('Show :domain in my workspace', ['domain' => __($feature['name'])])"
            :description="__($feature['description'])"
        />

        @if ($children !== [])
            <flux:separator />
            <flux:text size="sm">{{ __('Modules in this group appear when the workspace is shown.') }}</flux:text>
            <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                @foreach ($children as $childKey => $child)
                    <div wire:key="onboarding-module-{{ $childKey }}">
                        <flux:switch
                            wire:model="moduleSelections.{{ $childKey }}"
                            :label="__($child['name'])"
                        />
                    </div>
                @endforeach
            </div>
        @endif
    </flux:card>
@endforeach
