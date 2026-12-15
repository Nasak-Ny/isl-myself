@use('App\Models\Habit')
@use('App\Models\HabitScheduleWindow')
@use('App\Support\DateDisplay')
@use('App\Support\HabitCalendar')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5"
    x-data="workoutDraftGuard('closeEditor', ['weekly_target'])" x-on:close.capture="handleEditorClose($event)"
    x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)"
    x-on:submit.window.capture="guardLanguageSwitch($event)">
    <flux:breadcrumbs class="flex-wrap" :aria-label="__('Breadcrumbs')">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('habits.index')" wire:navigate>{{ __('Habits') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Manage habits') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ __('Manage habits') }}</flux:heading>
        <flux:button type="button" variant="primary" icon="plus" class="min-h-10" wire:click="newHabit"
            wire:loading.attr="disabled" wire:target="newHabit">{{ __('New habit') }}</flux:button>
    </header>

    <flux:card class="min-w-0 space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-[minmax(0,1fr)_12rem]">
            <flux:input wire:model.live.debounce.400ms="search" :label="__('Search habits')" :maxlength="Habit::NAME_LIMIT" />
            <flux:select wire:model.live.change="status" :label="__('Status')">
                <flux:select.option value="current">{{ __('Active and paused') }}</flux:select.option>
                @foreach (Habit::STATUSES as $key => $label)
                    <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:text aria-live="polite">{{ __('Habits found: :count', ['count' => $this->habits->total()]) }}</flux:text>
            <flux:button type="button" variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['targets' => 'search,status,clearFilters', 'pending' => $errors->hasAny(['search', 'status'])])
    </flux:card>

    @if ($pendingArchive === null)
        <flux:error name="statusAction" />
    @endif

    @if ($this->habits->isEmpty())
        <flux:card>
            <flux:text>{{ $appliedSearch === '' && $appliedStatus === 'current'
                ? __('No current habits. Create a habit or change the status filter.')
                : __('No habits match your filters.') }}</flux:text>
        </flux:card>
    @else
        <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10">
            @foreach ($this->habits as $habit)
                @php
                    $schedule = $habit->lastStartedSchedule;
                    $local = $this->clock->setTimezone($habit->timezone);
                    $pending = $habit->status === 'archived' ? null : $habit->scheduleWindows->first(fn ($window) => $window->starts_at > $this->clock);
                    $target = $habit->status === 'active' && $schedule?->weekly_target !== null
                        ? HabitCalendar::effectiveWeeklyTarget($schedule->weekly_target, $local, $habit->scheduleWindows)
                        : null;
                @endphp
                <li wire:key="habit-{{ $habit->id }}" class="flex min-w-0 flex-wrap items-start justify-between gap-3 p-4 sm:p-5">
                    <div class="min-w-0 flex-1 basis-52 space-y-1 wrap-anywhere">
                        <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                            <flux:heading level="2">{{ $habit->name }}</flux:heading>
                            <flux:badge size="sm" :color="$habit->status === 'active' ? 'emerald' : 'zinc'">
                                {{ __(Habit::STATUSES[$habit->status]) }}
                            </flux:badge>
                        </div>
                        @if ($schedule !== null)
                            <flux:text class="font-medium">{{ HabitCalendar::scheduleLabel($schedule) }}</flux:text>
                        @endif
                        <flux:text size="sm">
                            @if ($habit->category !== null){{ $habit->category }} · @endif
                            {{ __('Schedule timezone: :timezone', ['timezone' => $habit->timezone]) }}
                        </flux:text>
                        @if ($habit->description !== null)
                            <flux:text size="sm" class="whitespace-pre-wrap">{{ $habit->description }}</flux:text>
                        @endif
                        @if ($target !== null && $target < $schedule->weekly_target)
                            <flux:text size="sm">{{ trans_choice('Adjusted target this week is :count day.|Adjusted target this week is :count days.', $target) }}</flux:text>
                        @endif
                        @if ($pending !== null)
                            <flux:text size="sm">{{ __(':schedule starts on :date.', [
                                'schedule' => HabitCalendar::scheduleLabel($pending),
                                'date' => DateDisplay::general($pending->starts_at->setTimezone($habit->timezone)),
                            ]) }}</flux:text>
                        @endif
                    </div>

                    <div class="flex items-center gap-1.5">
                        @if ($habit->status === 'archived')
                            <flux:button size="sm" variant="ghost" class="min-h-10"
                                wire:click="changeStatus({{ $habit->id }}, {{ $habit->revision }}, 'active')" wire:loading.attr="disabled" wire:target="changeStatus">{{ __('Restore') }}</flux:button>
                        @else
                            <flux:button size="sm" variant="ghost" class="min-h-10"
                                wire:click="editHabit({{ $habit->id }})" wire:loading.attr="disabled" wire:target="editHabit">{{ __('Edit') }}</flux:button>
                            <flux:dropdown align="end">
                                <flux:button variant="ghost" icon="ellipsis-horizontal" class="min-h-10 min-w-10"
                                    :aria-label="__('Actions for :item', ['item' => $habit->name])" />
                                <flux:menu>
                                    @if ($habit->status === 'active')
                                        <flux:menu.item icon="pause" wire:click="changeStatus({{ $habit->id }}, {{ $habit->revision }}, 'paused')">{{ __('Pause') }}</flux:menu.item>
                                    @else
                                        <flux:menu.item icon="play" wire:click="changeStatus({{ $habit->id }}, {{ $habit->revision }}, 'active')">{{ __('Resume') }}</flux:menu.item>
                                    @endif
                                    <flux:menu.item icon="archive-box" wire:click="confirmArchive({{ $habit->id }}, {{ $habit->revision }})">{{ __('Archive') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
    {{ $this->habits->links() }}

    <flux:modal name="edit-habit" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'edit-habit-heading')"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-lg p-4 sm:p-6">
        @if ($editorBaseline !== null)
            <form wire:submit="saveHabit" wire:ignore.self x-bind:hidden="confirmation !== null" class="min-w-0 space-y-4">
                <flux:heading id="edit-habit-heading" level="2" size="lg" tabindex="-1" autofocus>
                    {{ $editorBaseline['id'] === null ? __('New habit') : __('Edit habit') }}
                </flux:heading>
                <flux:error name="habit" />
                <flux:error name="draft" />
                <flux:input wire:model="draft.name" :label="__('Habit name')" :maxlength="Habit::NAME_LIMIT" required />
                <flux:input wire:model="draft.category" :label="__('Category')" :badge="__('Optional')" :maxlength="Habit::CATEGORY_LIMIT" />
                <flux:textarea wire:model="draft.description" :label="__('Description')" :badge="__('Optional')" :maxlength="Habit::DESCRIPTION_LIMIT" rows="2" />

                <flux:select wire:model.live.change="draft.mode" :label="__('Schedule')">
                    @foreach (HabitScheduleWindow::MODES as $key => $label)
                        <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                    @endforeach
                </flux:select>
                @if (($draft['mode'] ?? null) === 'weekdays')
                    <fieldset class="space-y-2">
                        <legend class="text-sm font-medium">{{ __('Weekdays') }}</legend>
                        <div class="grid min-w-0 grid-cols-2 gap-2 sm:grid-cols-3">
                            @foreach (HabitScheduleWindow::WEEKDAYS as $day => $label)
                                <flux:checkbox :wire:model="'draft.weekdays.'.$day" :label="__($label)" />
                            @endforeach
                        </div>
                        <flux:error name="draft.weekdays" />
                        <flux:error name="draft.weekdays.*" />
                    </fieldset>
                @elseif (($draft['mode'] ?? null) === 'weekly_target')
                    <flux:input wire:model="draft.weekly_target" :label="__('Days per week')" type="number"
                        min="1" max="7" step="1" inputmode="numeric" required />
                @endif

                @if ($editorBaseline['id'] !== null)
                    <flux:text size="sm">{{ __('Schedule changes take effect next Monday in the habit’s timezone.') }}</flux:text>
                @endif
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="closing"
                        wire:loading.attr="disabled" wire:target="saveHabit">{{ __('Cancel') }}</flux:button>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveHabit,draft.mode">{{ __('Save habit') }}</flux:button>
                </div>
            </form>
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-habit'])
        @endif
    </flux:modal>

    <flux:modal name="archive-habit" wire:close="cancelArchive" class="w-[calc(100%-2rem)] min-w-0 max-w-md p-4 sm:p-6"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'archive-habit-heading')">
        @if ($pendingArchive !== null)
            <div class="space-y-4">
                <flux:heading id="archive-habit-heading" level="2" size="lg">{{ __('Archive habit?') }}</flux:heading>
                <flux:text>{{ __('Archive :name and keep its history? You can restore it later. Pending schedule changes will be cleared.', ['name' => $pendingArchive['name']]) }}</flux:text>
                <flux:error name="statusAction" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button type="button" variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="button" variant="danger" wire:click="archiveHabit" wire:loading.attr="disabled"
                        wire:target="archiveHabit">{{ __('Archive') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
