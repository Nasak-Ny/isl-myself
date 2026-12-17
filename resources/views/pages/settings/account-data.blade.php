<x-layouts::app :title="__('Account Data')">
    <section class="w-full">
        @include('partials.settings-heading')

        <flux:heading level="2" class="sr-only">{{ __('Account Data') }}</flux:heading>

        <x-pages::settings.layout :heading="__('Account Data')" :subheading="__('Download your personal data or permanently delete your account.')">
            <section class="min-w-0 space-y-5" aria-labelledby="account-export-heading">
                <flux:heading level="3" id="account-export-heading" size="lg">{{ __('Export your data') }}</flux:heading>
                <div class="space-y-2">
                    <flux:text>{{ __('Your account, profiles, preferences, goals, body measurements, workouts, nutrition, recovery check-ins, habits and journal entries. Archived records and records from hidden modules are included.') }}</flux:text>
                    <flux:text>{{ __('The download is a versioned JSON file that software can read.') }}</flux:text>
                    <flux:text>{{ __('JSON includes progress photo details. Download JPEGs individually from Progress Photos.') }}</flux:text>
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
            </section>

            <flux:separator class="my-8" />

            @php($protected = auth()->user()->adminPermissions()->exists())
            <section class="min-w-0 space-y-4" aria-labelledby="account-deletion-heading">
                <div class="space-y-2">
                    <flux:heading level="3" id="account-deletion-heading" size="lg">{{ __('Delete account') }}</flux:heading>
                    <flux:text>{{ __('Permanently delete your account and personal records from the live application. This cannot be undone.') }}</flux:text>
                    <flux:text>{{ __('Download a copy of your data before deleting your account if you want to keep it.') }}</flux:text>
                </div>

                @if ($protected)
                    <flux:callout icon="lock-closed">
                        <flux:callout.text>{{ __('Revoke all administrative permissions from the operator console before deleting this account.') }}</flux:callout.text>
                    </flux:callout>
                @else
                    <flux:modal.trigger name="delete-account">
                        <flux:button variant="danger" type="button" data-test="delete-user-button">{{ __('Delete account') }}</flux:button>
                    </flux:modal.trigger>

                    <flux:modal name="delete-account" :closable="false" :dismissible="false"
                        class="w-[calc(100%-2rem)] min-w-0 max-w-lg p-4 sm:p-6"
                        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'delete-account-dialog-heading'); if ($el.hasAttribute('data-deletion-errors')) $nextTick(() => $flux.modal('delete-account').show())"
                        :data-deletion-errors="$errors->accountDeletion->any() ? '' : null"
                        x-on:close.capture="$el.querySelector('form')?.reset()">
                        <form method="POST" action="{{ route('account-data.delete') }}" class="min-w-0 space-y-4" x-data="{ deleting: false }"
                            x-on:submit="if (deleting) { $event.preventDefault() } else { deleting = true }">
                            @csrf
                            <div class="space-y-2">
                                <flux:heading id="delete-account-dialog-heading" level="2" size="lg">{{ __('Permanently delete your account?') }}</flux:heading>
                                <flux:text>{{ __('This deletes your profiles, preferences, goals, measurements, workouts, nutrition records, recovery check-ins, habits and journal entries, including archived records.') }}</flux:text>
                                <flux:text>{{ __('Download a copy of your data before deleting your account if you want to keep it.') }}</flux:text>
                                <flux:text size="sm">{{ __('Backups and retained security records may still contain limited information.') }}</flux:text>
                            </div>

                            @error('account', 'accountDeletion')
                                <p role="alert" class="text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                            @enderror

                            <div class="space-y-1">
                                <flux:input name="password" type="password" autocomplete="current-password" :label="__('Current password')"
                                    :invalid="$errors->accountDeletion->has('password')"
                                    :aria-describedby="$errors->accountDeletion->has('password') ? 'delete-password-error' : null" required />
                                @error('password', 'accountDeletion')
                                    <p id="delete-password-error" role="alert" class="text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="space-y-1">
                                <flux:checkbox name="acknowledge" value="1"
                                    :aria-describedby="$errors->accountDeletion->has('acknowledge') ? 'delete-acknowledgement-error' : null"
                                    :label="__('I understand that my account and personal records will be permanently deleted.')" />
                                @error('acknowledge', 'accountDeletion')
                                    <p id="delete-acknowledgement-error" role="alert" class="text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="flex flex-wrap justify-end gap-2">
                                <flux:modal.close>
                                    <flux:button variant="ghost" type="button" x-bind:disabled="deleting" autofocus>{{ __('Cancel') }}</flux:button>
                                </flux:modal.close>
                                <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button" x-bind:disabled="deleting">
                                    {{ __('Permanently delete') }}
                                </flux:button>
                            </div>
                            <p x-cloak x-show="deleting" role="status" class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Deleting your account…') }}</p>
                        </form>
                    </flux:modal>
                @endif
            </section>
        </x-pages::settings.layout>
    </section>
</x-layouts::app>
