<x-layouts::app :title="__('Health & Fitness')" :$domains>
    <div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6 sm:gap-8">
        <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
            <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item aria-current="page">{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        <section aria-labelledby="fitness-heading" class="flex min-w-0 flex-col gap-4 rounded-3xl border border-emerald-100 bg-emerald-50 p-6 sm:flex-row sm:items-center sm:gap-6 sm:p-9 dark:border-emerald-400/15 dark:bg-[#123427]">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white text-emerald-700 sm:size-14 dark:bg-white/10 dark:text-emerald-200">
                <flux:icon.heart class="size-6" aria-hidden="true" />
            </div>
            <div class="min-w-0">
                <h1 id="fitness-heading" class="text-3xl leading-tight font-semibold wrap-anywhere text-emerald-950 sm:text-4xl dark:text-white">{{ __('Health & Fitness') }}</h1>
                <p class="mt-2 text-sm leading-relaxed text-emerald-900 sm:text-base dark:text-emerald-50/90">{{ __('Your workspace for fitness goals and body progress.') }}</p>
            </div>
        </section>

        @include('fitness.overview', ['workspace' => true])
    </div>
</x-layouts::app>
