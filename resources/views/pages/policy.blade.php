<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
    <head>
        @include('partials.head', ['title' => __("policies.$policy.title")])
    </head>
    <body class="min-h-svh bg-white text-zinc-900 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <header class="mx-auto flex w-full max-w-5xl flex-wrap items-center justify-between gap-3 px-5 py-5 sm:px-6">
            <x-app-logo :href="route('home')" />
            <x-language-switcher />
        </header>

        <main class="mx-auto w-full max-w-3xl px-5 py-8 sm:px-6 sm:py-12">
            <article class="space-y-8">
                <header class="space-y-4">
                    <h1 class="text-3xl font-semibold sm:text-4xl">{{ __("policies.$policy.title") }}</h1>
                    <flux:text>{{ __('policies.version', ['version' => \App\Support\AccountEligibility::POLICY_VERSION]) }}</flux:text>
                    <flux:callout icon="information-circle">
                        <flux:callout.text>{{ __('policies.draft') }}</flux:callout.text>
                    </flux:callout>
                </header>

                @foreach (trans("policies.$policy.sections") as $section)
                    <section class="space-y-3">
                        <h2 class="text-lg font-semibold">{{ $section['title'] }}</h2>
                        @foreach ($section['paragraphs'] as $paragraph)
                            <p class="leading-relaxed text-zinc-700 dark:text-zinc-300">{{ $paragraph }}</p>
                        @endforeach
                    </section>
                @endforeach
            </article>

            <footer class="mt-10 border-t border-zinc-200 pt-5 dark:border-zinc-700">
                <x-policy-links />
            </footer>
        </main>

        @fluxScripts
    </body>
</html>
