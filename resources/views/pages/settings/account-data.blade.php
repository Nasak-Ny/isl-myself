<x-layouts::app :title="__('Account Data')">
    <section class="w-full">
        @include('partials.settings-heading')

        <flux:heading level="2" class="sr-only">{{ __('Account Data') }}</flux:heading>

        <x-pages::settings.layout :heading="__('Account Data')" :subheading="__('Download a copy of your personal information.')">
            <div class="min-w-0 space-y-5">
                <div class="space-y-2">
                    <flux:heading level="3">{{ __('What your export includes') }}</flux:heading>
                    <flux:text>{{ __('Your account, profiles, preferences, goals, body measurements, workouts, nutrition and journal entries. Archived records and records from hidden modules are included.') }}</flux:text>
                    <flux:text>{{ __('The download is a versioned JSON file that software can read.') }}</flux:text>
                </div>

                <flux:callout icon="lock-closed">
                    <flux:callout.text>{{ __('Your export may contain private health information, journal entries and other personal records. Keep the downloaded file somewhere secure and only share it with people you trust.') }}</flux:callout.text>
                </flux:callout>

                @error('export')
                    <p role="alert" class="text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                @enderror

                <form method="POST" action="{{ route('account-data.export') }}" x-data="accountDataDownload"
                    x-on:submit="prepare($event)" class="space-y-2">
                    @csrf
                    <input type="hidden" name="download_signal" value="{{ Str::random(24) }}" x-ref="signal" />
                    <flux:button type="submit" variant="primary" icon="arrow-down-tray" x-bind:disabled="preparing">
                        {{ __('Download my data') }}
                    </flux:button>
                    <p x-cloak x-show="preparing" role="status" class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Preparing your download…') }}</p>
                    <p x-cloak x-show="waiting" role="status" class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('The export is taking longer than expected. Check your downloads before trying again.') }}</p>
                </form>
            </div>
        </x-pages::settings.layout>
    </section>
</x-layouts::app>
