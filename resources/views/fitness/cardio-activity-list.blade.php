@use('App\Models\CardioActivity')
@use('App\Support\DateDisplay')

@php($system = $this->measurementSystem)

@if ($this->activities->isEmpty())
    <flux:card>
        <flux:text>{{ $emptyMessage ?? __('No cardio activities yet.') }}</flux:text>
    </flux:card>
@else
    <ul aria-label="{{ __('Cardio activities') }}"
        class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10">
        @foreach ($this->activities as $activity)
            @php($name = __(CardioActivity::TYPES[$activity->activity_type]))
            <li wire:key="cardio-{{ $activity->id }}" class="flex min-w-0 items-start justify-between gap-2 px-3 py-3 sm:px-4">
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                        <flux:heading level="2">{{ $name }}</flux:heading>
                        <flux:text size="sm">
                            <time datetime="{{ $activity->activity_date->toDateString() }}">{{ DateDisplay::general($activity->activity_date) }}</time>
                        </flux:text>
                    </div>
                    @include('fitness.cardio-activity-metrics', ['activity' => $activity, 'system' => $system])
                    @if ($activity->notes !== null)
                        <flux:text size="sm" class="whitespace-pre-line wrap-anywhere">{{ $activity->notes }}</flux:text>
                    @endif
                </div>
                <flux:dropdown align="end" class="shrink-0">
                    <flux:button variant="ghost" icon="ellipsis-horizontal" class="min-h-10 min-w-10"
                        :aria-label="__('Actions for :item', ['item' => $name])" />
                    <flux:menu>
                        <flux:menu.item icon="pencil-square" wire:click="editActivity({{ $activity->id }})">
                            {{ __('Edit activity') }}
                        </flux:menu.item>
                        <flux:menu.item icon="trash" variant="danger" wire:click="confirmRemoval({{ $activity->id }})">
                            {{ __('Remove activity') }}
                        </flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            </li>
        @endforeach
    </ul>
    {{ $this->activities->links() }}
@endif
