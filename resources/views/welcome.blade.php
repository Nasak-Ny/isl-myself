<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
    <head>
        @include('partials.head', ['title' => __('Welcome')])
    </head>
    <body class="flex min-h-svh flex-col bg-white text-zinc-900 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <header class="mx-auto flex w-full max-w-5xl flex-wrap items-center justify-between gap-3 px-6 py-5">
            <x-app-logo :href="route('home')" />
            <x-language-switcher />
        </header>

        <main class="mx-auto flex w-full max-w-5xl flex-1 items-center px-6 py-16 sm:py-24">
            <section class="max-w-2xl space-y-6">
                @if (session('status') === 'account-deleted')
                    <flux:callout icon="check-circle" color="emerald" role="status">
                        <flux:callout.text>{{ __('Your account and personal records have been deleted from the live application.') }}</flux:callout.text>
                    </flux:callout>
                @endif
                <h1 class="text-4xl font-semibold sm:text-6xl">
                    {{ __('Take care of yourself, one day at a time.') }}
                </h1>

                <p class="max-w-lg text-base text-zinc-600 sm:text-lg dark:text-zinc-300">
                    {{ __('ISL MYself means I Love Myself. We are building a personal space for fitness, nutrition, and well-being.') }}
                </p>

                <nav aria-label="{{ __('Account') }}" class="flex flex-wrap gap-3">
                    @auth
                        <flux:button variant="primary" :href="route('dashboard')" wire:navigate>{{ __('Dashboard') }}</flux:button>
                    @else
                        <flux:button variant="primary" :href="route('login')" wire:navigate>{{ __('Log in') }}</flux:button>

                        @if (Route::has('register'))
                            <flux:button :href="route('register')" wire:navigate>{{ __('Create account') }}</flux:button>
                        @endif
                    @endauth
                </nav>
            </section>
        </main>

        <footer class="mx-auto w-full max-w-5xl px-6 py-5">
            <x-policy-links />
        </footer>

        @fluxScripts
    </body>
</html>
