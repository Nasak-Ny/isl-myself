<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
    <head>
        @include('partials.head')
    </head>
    <body class="flex min-h-svh flex-col bg-white text-zinc-900 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <header class="mx-auto flex w-full max-w-xl items-center justify-between gap-3 px-5 py-4 sm:px-8">
            <x-app-logo :href="route('home')" />
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:button type="submit" size="sm" variant="ghost">{{ __('Log out') }}</flux:button>
            </form>
        </header>

        <main class="mx-auto flex w-full max-w-xl flex-1 flex-col justify-center px-5 pt-4 pb-12 sm:px-8">
            {{ $slot }}
        </main>

        @fluxScripts
    </body>
</html>
