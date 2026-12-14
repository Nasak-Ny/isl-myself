@php
    $byRoute = array_column($modules, null, 'route');
    $strength = $byRoute['fitness.workouts'] ?? null;
    $cardio = $byRoute['fitness.workouts.cardio'] ?? null;
    $cardioCurrent = request()->routeIs('fitness.workouts.cardio', 'fitness.workouts.cardio.*');
    $groupPosition = $strength === null ? 'fitness.workouts.cardio' : 'fitness.workouts';
@endphp

@foreach ($modules as $module)
    @if ($cardio !== null && $module['route'] === $groupPosition)
        <div class="min-w-0 space-y-1" role="group" aria-label="{{ __('Workouts') }}" data-workouts-navigation>
            <div class="px-3 ps-7 text-sm font-medium text-zinc-600 dark:text-zinc-300">{{ __('Workouts') }}</div>
            @if ($strength !== null)
                <flux:sidebar.item :icon="$strength['icon']" :href="$strength['url']"
                    :current="request()->routeIs('fitness.workouts', 'fitness.workouts.*') && ! $cardioCurrent"
                    :aria-current="request()->routeIs($strength['route']) ? 'page' : null" class="ps-10!" wire:navigate>
                    {{ __('Strength training') }}
                </flux:sidebar.item>
            @endif
            <flux:sidebar.item :icon="$cardio['icon']" :href="$cardio['url']" :current="$cardioCurrent"
                :aria-current="request()->routeIs($cardio['route']) ? 'page' : null" class="ps-10!" wire:navigate>
                {{ __($cardio['name']) }}
            </flux:sidebar.item>
        </div>
    @elseif ($module['route'] !== 'fitness.workouts.cardio')
        <flux:sidebar.item :icon="$module['icon']" :href="$module['url']" :current="request()->routeIs($module['route'])"
            :aria-current="request()->routeIs($module['route']) ? 'page' : null" class="ps-7!" wire:navigate>
            {{ __($module['name']) }}
        </flux:sidebar.item>
    @endif
@endforeach
