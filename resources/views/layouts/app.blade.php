@props(['title' => null, 'domains' => null])

<x-layouts::app.sidebar :$title :$domains>
    <flux:main id="workspace-content" role="main" tabindex="-1" class="min-w-0 max-sm:p-4!">
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
