@use('App\Models\FoodDiaryEntry')
@use('App\Support\DateDisplay')
@use('App\Support\FoodCatalog')
@use('Carbon\CarbonImmutable')

<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-6"
    x-data="workoutDraftGuard('closeForm', ['quantity'])" x-on:close.capture="handleEditorClose($event)"
    x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Food Diary') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex min-w-0 flex-wrap items-center justify-between gap-x-4 gap-y-3">
        <flux:heading size="xl" level="1">{{ __('Food Diary') }}</flux:heading>
        <div class="flex w-full min-w-0 items-center gap-1.5 sm:w-auto" role="group" aria-label="{{ __('Diary date') }}">
            <flux:button variant="ghost" icon="chevron-left" :aria-label="__('Previous day')" class="min-h-10 shrink-0"
                wire:click="moveDay(-1)" :disabled="$diaryDate === FoodDiaryEntry::EARLIEST_DATE" />
            <div class="min-w-0 flex-1 sm:w-40 sm:flex-none">
                <flux:input type="date" :max="$this->today" :min="FoodDiaryEntry::EARLIEST_DATE" :value="$diaryDate"
                    :aria-label="__('Diary date')" wire:key="diary-date-{{ $diaryDate }}" wire:change="chooseDate($event.target.value)" />
            </div>
            <flux:button variant="ghost" icon="chevron-right" :aria-label="__('Next day')" class="min-h-10 shrink-0"
                wire:click="moveDay(1)" :disabled="$diaryDate >= $this->today" />
            <flux:button size="sm" variant="subtle" class="min-h-10 shrink-0" wire:click="goToToday" :disabled="$diaryDate === $this->today">{{ __('Today') }}</flux:button>
            <span role="status" class="sr-only">{{ DateDisplay::general(CarbonImmutable::parse($diaryDate)) }}</span>
        </div>
        <flux:error name="diaryDate" class="w-full" />
    </header>

    <flux:card class="min-w-0 space-y-4" data-diary-total="day">
        <div class="flex flex-wrap items-center gap-2">
            <flux:heading level="2" size="lg">{{ __('Daily nutrition') }}</flux:heading>
            @if ($this->totals['day']['estimated'])
                <flux:badge size="sm" color="amber">{{ __('Includes estimates') }}</flux:badge>
            @endif
        </div>
        @if ($this->totals['day']['count'] === 0)
            <flux:text>{{ __('No food logged for this date.') }}</flux:text>
        @else
            @include('fitness.food-diary-totals', ['totals' => $this->totals['day']['nutrients'], 'compact' => false])
        @endif
    </flux:card>

    <div class="grid min-w-0 items-start gap-4 xl:grid-cols-2">
        @foreach (FoodDiaryEntry::MEALS as $meal => $label)
            <flux:card wire:key="diary-{{ $meal }}" data-diary-total="{{ $meal }}" class="min-w-0 space-y-3 p-4! sm:p-5!">
                <header class="flex min-w-0 flex-wrap items-center justify-between gap-2">
                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                        <flux:heading level="2" size="lg">{{ __($label) }}</flux:heading>
                        @if ($this->totals[$meal]['estimated'])
                            <flux:badge size="sm" color="amber">{{ __('Includes estimates') }}</flux:badge>
                        @endif
                    </div>
                    @if ($diaryDate <= $this->today)
                        <flux:button size="sm" variant="subtle" icon="plus" class="min-h-10" wire:click="addFood('{{ $meal }}')"
                            :aria-label="__('Add food to :meal', ['meal' => __($label)])">{{ __('Add food') }}</flux:button>
                    @endif
                </header>
                @if ($this->totals[$meal]['count'] === 0)
                    <flux:text>{{ __('No entries for this meal.') }}</flux:text>
                @else
                    @include('fitness.food-diary-totals', ['totals' => $this->totals[$meal]['nutrients'], 'compact' => true])
                    <ul class="min-w-0 divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-white/10 dark:border-white/10">
                        @foreach ($this->meals[$meal] as $entry)
                            @include('fitness.food-diary-row', ['entry' => $entry])
                        @endforeach
                    </ul>
                    {{ $this->meals[$meal]->links() }}
                @endif
            </flux:card>
        @endforeach
    </div>

    <flux:modal name="diary-entry" :dismissible="false" :escapable="false" :closable="false" data-food-form
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'food-diary-heading')"
        x-on:food-diary-step.window="$nextTick(() => $el.querySelector('[data-diary-step-focus]')?.focus())"
        x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
        class="w-[calc(100%-2rem)] min-w-0 max-w-2xl p-4 sm:p-6">
        @if ($editorBaseline !== null)
            <div class="min-w-0 space-y-4" wire:ignore.self x-bind:hidden="confirmation !== null">
                <div class="flex items-start justify-between gap-3">
                    <flux:heading id="food-diary-heading" level="2" size="lg" tabindex="-1" autofocus data-diary-step-focus>
                        {{ isset($editorBaseline['id']) ? __('Edit diary entry') : ($choosingFood ? __('Select food') : __('Configure portion')) }}
                    </flux:heading>
                    <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
                </div>
                @if ($choosingFood)
                    @include('fitness.food-diary-picker')
                @else
                    @include('fitness.food-diary-editor')
                @endif
            </div>
            @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-diary-entry'])
        @endif
    </flux:modal>

    <flux:modal name="remove-diary-entry" wire:close="cancelRemoval"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'remove-diary-entry-heading')"
        class="w-[calc(100%-2rem)] min-w-0 max-w-lg">
        @if ($pendingRemoval !== null)
            <div class="space-y-4">
                <flux:heading id="remove-diary-entry-heading" level="2" size="lg">{{ __('Remove diary entry?') }}</flux:heading>
                <flux:text class="wrap-anywhere">{{ __('Remove :food from this day?', ['food' => $pendingRemoval['name']]) }}</flux:text>
                <flux:error name="entry" />
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost" autofocus>{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="danger" wire:click="removeEntry" wire:loading.attr="disabled" wire:target="removeEntry">{{ __('Remove entry') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
