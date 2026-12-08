<x-layouts::admin :title="__('Administration overview')">
    <div class="min-w-0 space-y-5">
        <flux:heading level="1" size="xl">{{ __('Administration overview') }}</flux:heading>

        <div class="grid min-w-0 items-start gap-4 sm:grid-cols-2">
            @if ($accounts !== null)
                <flux:card data-admin-accounts class="min-w-0 space-y-3 p-4! sm:p-5!">
                    <flux:heading level="2" size="lg">{{ __('Manage users') }}</flux:heading>
                    <dl>
                        <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Registered accounts') }}</dt>
                        <dd data-admin-count="accounts" class="text-2xl font-semibold tabular-nums">{{ number_format($accounts->aggregate) }}</dd>
                    </dl>
                    <dl class="grid min-w-0 grid-cols-2 gap-3">
                        <div class="min-w-0">
                            <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Active accounts') }}</dt>
                            <dd class="font-semibold tabular-nums" data-admin-count="active">{{ number_format($accounts->aggregate - $accounts->suspended_count) }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Suspended accounts') }}</dt>
                            <dd class="font-semibold tabular-nums" data-admin-count="suspended">{{ number_format($accounts->suspended_count) }}</dd>
                        </div>
                    </dl>
                    <flux:button :href="route('admin.users.index')" variant="subtle" icon-trailing="chevron-right" size="sm" class="min-h-10">{{ __('User Management') }}</flux:button>
                </flux:card>
            @endif

            @if ($catalogs !== null)
                <flux:card data-admin-catalogs class="min-w-0 space-y-3 p-4! sm:p-5!">
                    <flux:heading level="2" size="lg">{{ __('Manage shared catalogs') }}</flux:heading>
                    <flux:text size="sm">{{ __('Active shared catalog records') }}</flux:text>
                    <dl class="flex min-w-0 flex-col divide-y divide-zinc-200 dark:divide-white/10">
                        @foreach (\App\Support\SharedCatalog::cases() as $catalog)
                            <div class="flex min-w-0 items-baseline justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                <dt class="min-w-0">
                                    <flux:link :href="route($catalog->routeName())" class="wrap-anywhere">{{ $catalog->label() }}</flux:link>
                                </dt>
                                <dd data-admin-count="{{ $catalog->value }}" class="text-lg font-semibold tabular-nums">{{ number_format($catalogs[$catalog->value]) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </flux:card>
            @endif
        </div>
    </div>
</x-layouts::admin>
