@if ($target->isEstimated() && $target->estimation_snapshot !== null)
    <details class="min-w-0 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
        <summary class="cursor-pointer rounded-sm text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-4">
            {{ __('Calculation details') }}
        </summary>
        <div class="mt-3 min-w-0">
            @include('fitness.nutrition-estimate-calculation', ['calculation' => $target->estimation_snapshot])
        </div>
    </details>
@endif
