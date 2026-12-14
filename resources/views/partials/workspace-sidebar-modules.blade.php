@php
    $byRoute = array_column($modules, null, 'route');
    $strength = $byRoute['fitness.workouts'] ?? null;
    $cardio = $byRoute['fitness.workouts.cardio'] ?? null;
    $overviewCurrent = request()->routeIs('fitness.workouts.overview');
    $cardioCurrent = request()->routeIs('fitness.workouts.cardio', 'fitness.workouts.cardio.*');
    $groupPosition = $strength === null ? 'fitness.workouts.cardio' : 'fitness.workouts';
@endphp

@foreach ($modules as $module)
    @if ($module['route'] === $groupPosition)
        <div class="min-w-0 space-y-1" role="group" aria-label="{{ __('Workouts') }}" data-workouts-navigation>
            <flux:sidebar.item icon="bolt" :href="route('fitness.workouts.overview')" :current="$overviewCurrent"
                :aria-current="$overviewCurrent ? 'page' : null" class="ps-7!" wire:navigate>
                {{ __('Workouts') }}
            </flux:sidebar.item>
            @if ($strength !== null)
                <flux:sidebar.item :icon="$strength['icon']" :href="$strength['url']"
                    :current="request()->routeIs('fitness.workouts', 'fitness.workouts.*') && ! $cardioCurrent && ! $overviewCurrent"
                    :aria-current="request()->routeIs($strength['route']) ? 'page' : null" class="ps-10!" wire:navigate>
                    {{ __($strength['name']) }}
                </flux:sidebar.item>
            @endif
            @if ($cardio !== null)
                <flux:sidebar.item :icon="$cardio['icon']" :href="$cardio['url']" :current="$cardioCurrent"
                    :aria-current="request()->routeIs($cardio['route']) ? 'page' : null" class="ps-10!" wire:navigate>
                    {{ __($cardio['name']) }}
                </flux:sidebar.item>
            @endif
        </div>
    @elseif (! in_array($module['route'], ['fitness.workouts', 'fitness.workouts.cardio'], true))
        <flux:sidebar.item :icon="$module['icon']" :href="$module['url']" :current="request()->routeIs($module['route'])"
            :aria-current="request()->routeIs($module['route']) ? 'page' : null" class="ps-7!" wire:navigate>
            {{ __($module['name']) }}
        </flux:sidebar.item>
    @endif
@endforeach
