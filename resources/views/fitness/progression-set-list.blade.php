@use('App\Support\ExerciseProgression', 'Progression')

<ul class="space-y-1 text-sm">
    @foreach ($sets as $set)
        <li wire:key="progression-list-set-{{ $set->id }}" class="flex flex-wrap items-baseline gap-x-2">
            <span class="text-zinc-600 dark:text-zinc-400">{{ __('Set :number', ['number' => $set->position]) }}</span>
            <span class="tabular-nums">{{ Progression::setValue($set, $units) }}</span>
        </li>
    @endforeach
</ul>
