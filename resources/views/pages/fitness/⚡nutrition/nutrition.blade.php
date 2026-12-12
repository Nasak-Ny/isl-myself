@use('App\Models\FoodDiaryEntry')
@use('App\Models\MealTemplate')
@use('App\Support\DateDisplay')
@use('App\Support\FoodCatalog')
@use('Carbon\CarbonImmutable')

<section class="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-6"
    @if ($openShortcut) wire:init="startQuickLog" @endif
    x-data="workoutDraftGuard('closeForm', ['quantity', 'templateQuantities.*'])" x-on:close.capture="handleEditorClose($event)"
    x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
    <flux:breadcrumbs class="flex-wrap">
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Food Diary') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex min-w-0 flex-wrap items-center justify-between gap-x-4 gap-y-3">
        <div class="flex w-full min-w-0 flex-wrap items-center justify-between gap-x-4 gap-y-2 sm:w-auto">
            <flux:heading size="xl" level="1">{{ __('Food Diary') }}</flux:heading>
            <flux:button :href="route('fitness.nutrition.history')" size="sm" variant="ghost" icon="clock" wire:navigate>{{ __('Food History') }}</flux:button>
            <flux:button :href="route('fitness.nutrition.templates')" size="sm" variant="ghost" wire:navigate>{{ __('Meal Templates') }}</flux:button>
        </div>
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
        @php($day = $this->totals['day'])
        @php($dayComparisons = $this->targetComparisons)
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <flux:heading level="2" size="lg">{{ __('Daily nutrition') }}</flux:heading>
                @if ($day['estimated'])
                    <flux:badge size="sm" color="amber">{{ __('Includes estimates') }}</flux:badge>
                @endif
            </div>
            <div class="flex min-w-0 flex-wrap items-center gap-1">
                <flux:button :href="route('fitness.nutrition.targets')" size="sm" variant="ghost" icon-trailing="chevron-right" wire:navigate>
                    {{ __('Nutrition Targets') }}
                </flux:button>
                <flux:button :href="route('fitness.nutrition.analytics')" size="sm" variant="ghost" icon-trailing="chevron-right" wire:navigate>
                    {{ __('Nutrition Analytics') }}
                </flux:button>
            </div>
        </div>
        @if ($dayComparisons !== [])
            <flux:text size="sm">
                {{ __('Logged intake vs. target') }} · {{ __('Targets effective :date', ['date' => DateDisplay::general($this->applicableTarget->effective_from)]) }}
            </flux:text>
        @endif
        @if ($day['count'] === 0)
            <flux:text>{{ __('No food logged for this date.') }}</flux:text>
        @endif
        @if ($day['count'] > 0 || $dayComparisons !== [])
            @include('fitness.food-diary-totals', ['totals' => $day['nutrients'], 'compact' => false, 'comparisons' => $dayComparisons, 'showLogged' => $day['count'] > 0])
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
                    @php($canLog = $diaryDate <= $this->today && Gate::allows('create', FoodDiaryEntry::class))
                    @php($canCapture = in_array($meal, $this->capturableMeals, true) && Gate::allows('create', MealTemplate::class))
                    <div class="flex min-w-0 flex-wrap items-center gap-1">
                        @if ($canLog)
                            <flux:button size="sm" variant="subtle" icon="plus" class="min-h-10" wire:click="addFood('{{ $meal }}')"
                                :aria-label="__('Add food to :meal', ['meal' => __($label)])">{{ __('Add food') }}</flux:button>
                        @endif
                        @if ($canCapture || ($canLog && Gate::allows('viewAny', MealTemplate::class)))
                            <flux:dropdown align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" class="min-h-10 min-w-10"
                                    :aria-label="__('Actions for :meal', ['meal' => __($label)])" />
                                <flux:menu>
                                    @if ($canLog && Gate::allows('viewAny', MealTemplate::class))
                                        <flux:menu.item wire:click="openTemplatePicker('{{ $meal }}')">{{ __('Use template') }}</flux:menu.item>
                                    @endif
                                    @if ($canCapture)
                                        <flux:menu.item wire:click="openTemplateCapture('{{ $meal }}')">{{ __('Save as template') }}</flux:menu.item>
                                    @endif
                                </flux:menu>
                            </flux:dropdown>
                        @endif
                    </div>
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

    @include('fitness.food-diary-details-modal')
    @include('fitness.food-diary-modals', ['allowsDateCorrection' => false])
</section>
