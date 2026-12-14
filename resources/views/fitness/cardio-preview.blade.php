@use('App\Models\CardioActivity')
@use('App\Support\DateDisplay')

<ul class="divide-y divide-zinc-200 dark:divide-white/10">
    @foreach ($activities as $activity)
        <li wire:key="cardio-preview-{{ $activity->id }}" class="min-w-0 space-y-1 py-2 first:pt-0 last:pb-0">
            <div class="flex flex-wrap items-baseline gap-x-2">
                <span class="text-sm font-semibold">{{ __(CardioActivity::TYPES[$activity->activity_type]) }}</span>
                @if ($showDate)
                    <time datetime="{{ $activity->activity_date->toDateString() }}" class="text-sm text-zinc-600 dark:text-zinc-400">
                        {{ DateDisplay::general($activity->activity_date) }}
                    </time>
                @endif
            </div>
            @include('fitness.cardio-activity-metrics', ['activity' => $activity, 'system' => $system])
        </li>
    @endforeach
</ul>
