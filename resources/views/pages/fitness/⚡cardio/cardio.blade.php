@use('App\Models\CardioActivity')
@use('App\Models\WorkoutSession')
@use('App\Support\CardioMetrics')
@use('App\Support\DateDisplay')
@use('Carbon\CarbonImmutable')

@php
    $system = $this->measurementSystem;
    $unit = CardioMetrics::distanceUnit($system);
@endphp
<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5"
    x-data="workoutDraftGuard('closeEditor', ['minutes', 'seconds', 'distance', 'activity_count', 'intensity'])"
    x-on:close.capture="handleEditorClose($event)" x-on:livewire:navigate.window="guardNavigation($event)"
    x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Workouts') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Cardio') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ __('Cardio') }}</flux:heading>
        <flux:button type="button" variant="primary" icon="plus" class="min-h-10" wire:click="newActivity"
            wire:loading.attr="disabled" wire:target="newActivity">{{ __('Log activity') }}</flux:button>
    </header>

    @if ($this->activities->isEmpty())
        <flux:card>
            <flux:text>{{ __('No cardio activities yet.') }}</flux:text>
        </flux:card>
    @else
        <ul aria-label="{{ __('Cardio activities') }}"
            class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10">
            @foreach ($this->activities as $activity)
                @php
                    $type = $activity->activity_type;
                    $name = __(CardioActivity::TYPES[$type]);
                    $distance = $activity->distance_metres;
                    $pace = $distance !== null && in_array($type, ['running', 'walking'], true)
                        ? CardioMetrics::paceSeconds($activity->duration_seconds, $distance, $system) : null;
                    $speed = $distance !== null && $type === 'cycling'
                        ? CardioMetrics::speed($activity->duration_seconds, $distance, $system) : null;
                @endphp
                <li wire:key="cardio-{{ $activity->id }}" class="flex min-w-0 items-start justify-between gap-2 px-3 py-3 sm:px-4">
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                            <flux:heading level="2">{{ $name }}</flux:heading>
                            <flux:text size="sm">
                                <time datetime="{{ $activity->activity_date->toDateString() }}">{{ DateDisplay::general($activity->activity_date) }}</time>
                            </flux:text>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-zinc-600 dark:text-zinc-300">
                            <span>{{ __('Duration') }} · {{ WorkoutSession::durationLabel($activity->duration_seconds) }}</span>
                            @if ($distance !== null)
                                <span>{{ CardioMetrics::displayDistance($distance, $system) }} {{ __($unit) }}</span>
                            @endif
                            @if ($pace !== null)
                                <span>{{ __('Pace') }} · {{ sprintf('%d:%02d', intdiv($pace, 60), $pace % 60) }} / {{ __($unit) }}</span>
                            @endif
                            @if ($speed !== null)
                                <span>{{ __('Speed') }} · {{ $speed }} {{ __($system === 'imperial' ? 'mph' : 'km/h') }}</span>
                            @endif
                            @if ($activity->activity_count !== null && CardioActivity::countLabel($type) !== null)
                                <span>{{ __(CardioActivity::countLabel($type)) }} · {{ $activity->activity_count }}</span>
                            @endif
                            @if ($activity->intensity !== null)
                                <span>{{ __('Perceived intensity') }} · {{ $activity->intensity }}/10</span>
                            @endif
                        </div>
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

    <flux:modal name="cardio-editor" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'cardio-editor-heading')"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-lg p-4 sm:p-6">
        @if ($editorBaseline !== null)
            @php
                $editing = $editorBaseline['id'] !== null;
                $draftType = is_string($draft['activity_type'] ?? null) ? $draft['activity_type'] : '';
                $distanceUnit = CardioMetrics::distanceUnit($editorBaseline['system']);
                $lastDate = max($this->today, $editorBaseline['values']['activity_date']);
            @endphp
            <form wire:submit="saveActivity" wire:ignore.self x-bind:hidden="confirmation !== null" class="min-w-0 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <flux:heading id="cardio-editor-heading" level="2" size="lg" tabindex="-1" autofocus>
                        {{ $editing ? __('Edit activity') : __('Log activity') }}
                    </flux:heading>
                    <flux:button type="button" variant="ghost" icon="x-mark" size="sm" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
                </div>
                <flux:error name="activity" />
                <flux:error name="draft" />
                <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
                    <flux:select wire:model.live.change="draft.activity_type" :label="__('Activity type')" :placeholder="__('Choose an activity')" required>
                        @foreach (CardioActivity::TYPES as $key => $label)
                            <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="draft.activity_date" type="date" :label="__('Activity date')"
                        :min="CardioActivity::EARLIEST_DATE" :max="$lastDate" required />
                </div>
                <fieldset class="space-y-2">
                    <legend class="text-sm font-medium">{{ __('Duration') }}</legend>
                    <div class="grid min-w-0 items-start grid-cols-2 gap-3">
                        <flux:input wire:model="draft.minutes" type="number" inputmode="numeric" step="1" min="0" max="1440"
                            :label="__('Minutes')" required />
                        <flux:input wire:model="draft.seconds" type="number" inputmode="numeric" step="1" min="0" max="59"
                            :label="__('Seconds')" required />
                    </div>
                </fieldset>
                <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
                    @if (CardioActivity::allowsDistance($draftType))
                        <flux:input wire:model="draft.distance" type="number" inputmode="decimal" step="0.001" min="0.001"
                            :label="__('Distance (:unit)', ['unit' => __($distanceUnit)])" :badge="__('Optional')" />
                    @elseif (CardioActivity::countLabel($draftType) !== null)
                        <flux:input wire:model="draft.activity_count" type="number" inputmode="numeric" step="1" min="1" max="1000000"
                            :label="__(CardioActivity::countLabel($draftType))" :badge="__('Optional')" />
                    @endif
                    <flux:select wire:model="draft.intensity" :label="__('Perceived intensity')" :badge="__('Optional')"
                        :description:trailing="__('1 is easiest and 10 is hardest.')">
                        <flux:select.option value="">{{ __('Not recorded') }}</flux:select.option>
                        @foreach (range(1, 10) as $rating)
                            <flux:select.option :value="$rating">{{ $rating }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:textarea wire:model="draft.notes" :label="__('Notes')" :badge="__('Optional')" maxlength="2000" rows="2" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveActivity">
                        {{ $editing ? __('Save') : __('Log activity') }}
                    </flux:button>
                </div>
            </form>
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-cardio-editor'])
        @endif
    </flux:modal>

    <flux:modal name="remove-cardio-activity" wire:close="cancelRemoval"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'remove-cardio-heading')"
        class="w-[calc(100%-2rem)] min-w-0 max-w-md p-4 sm:p-6">
        @if ($pendingRemoval !== null)
            <div class="min-w-0 space-y-4">
                <flux:heading id="remove-cardio-heading" level="2" size="lg">{{ __('Remove cardio activity?') }}</flux:heading>
                <flux:text>{{ __('Remove :activity on :date?', [
                    'activity' => __($pendingRemoval['name']),
                    'date' => DateDisplay::general(CarbonImmutable::parse($pendingRemoval['date'])),
                ]) }}</flux:text>
                <flux:error name="activity" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button type="button" variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="button" variant="danger" wire:click="removeActivity"
                        wire:loading.attr="disabled" wire:target="removeActivity">{{ __('Remove activity') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
