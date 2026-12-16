@use('App\Models\Supplement')
@use('App\Support\DateDisplay')
@use('App\Support\SupplementTimeline')

<section class="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-5"
    x-data="workoutDraftGuard('closeCorrection', ['amount'])" x-on:close.capture="handleEditorClose($event)"
    x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)"
    x-on:submit.window.capture="guardLanguageSwitch($event)">
    @include('fitness.supplement-report-header', ['title' => __('Supplement history'), 'otherRoute' => 'fitness.supplements.analytics', 'otherIcon' => 'chart-bar', 'otherLabel' => __('Supplement analytics')])

    <flux:card class="min-w-0 space-y-3">
        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            @include('fitness.supplement-report-filter', ['model' => 'filterInput.supplement'])
            <flux:select wire:model.live.change="filterInput.status" :label="__('Intake status')">
                <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
                @foreach (SupplementTimeline::STATUSES as $key => $label)
                    <flux:select.option wire:key="supplement-status-{{ $key }}" :value="$key">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input type="date" wire:model.live.change="filterInput.start" :label="__('Start date')" />
            <flux:input type="date" wire:model.live.change="filterInput.end" :label="__('End date')" />
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:text aria-live="polite">{{ __('Intakes found: :count', ['count' => $this->entries->total()]) }}</flux:text>
            <flux:button type="button" variant="ghost" size="sm" wire:click="resetFilters">{{ __('Clear filters') }}</flux:button>
        </div>
        @include('fitness.filter-feedback', ['targets' => 'filterInput,resetFilters', 'pending' => $filtersPending])
    </flux:card>

    @if ($editorBaseline === null)
        <flux:error name="date" />
        <flux:error name="intake" />
    @endif
    @if ($this->entries->isEmpty())
        <flux:card><flux:text>{{ __('No supplement intakes match these filters.') }}</flux:text></flux:card>
    @else
        <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10">
            @foreach ($this->entries as $row)
                @php
                    $product = $row['supplement'];
                    $window = $row['window'];
                    $intake = $row['intake'];
                    $day = $row['day'];
                    $name = $intake?->supplement_name ?? $window?->supplement_name;
                @endphp
                <li wire:key="supplement-history-{{ $window === null ? 'intake-'.$intake->id : 'slot-'.$window->id.'-'.$day->toDateString() }}"
                    class="flex min-w-0 flex-wrap items-center justify-between gap-3 p-4">
                    <div class="min-w-0 flex-1 basis-52 space-y-1">
                        <div class="flex flex-wrap items-baseline gap-2">
                            <flux:heading level="2" class="wrap-anywhere">{{ $name }}</flux:heading>
                            <flux:badge size="sm">{{ __(SupplementTimeline::STATUSES[$row['status']]) }}</flux:badge>
                            @if ($product->archived_at !== null)
                                <flux:badge size="sm">{{ __('Archived') }}</flux:badge>
                            @endif
                        </div>
                        <flux:text size="sm" class="wrap-anywhere">
                            <time datetime="{{ $day->toDateString() }}">{{ DateDisplay::general($day) }}</time>
                            @if ($window !== null)
                                · {{ $window->label }}
                            @endif
                        </flux:text>
                        <div class="flex flex-wrap gap-x-4 gap-y-1">
                            @if ($window !== null)
                                <flux:text size="sm">{{ __('Planned :amount', ['amount' => Supplement::quantityLabel($window->amount, $window->unit)]) }}</flux:text>
                            @endif
                            @if ($intake?->recorded_at !== null && $intake->amount !== null)
                                <flux:text size="sm">{{ __('Recorded :amount', ['amount' => Supplement::quantityLabel($intake->amount, $intake->unit)]) }}</flux:text>
                            @endif
                        </div>
                    </div>
                    @if ($row['editable'])
                        <flux:button type="button" size="sm" variant="ghost" class="min-h-10"
                            wire:click="openCorrection({{ $product->id }}, @js($day->toDateString()), @js($window?->id), @js($intake?->id), {{ $intake->revision ?? 0 }})"
                            wire:loading.attr="disabled" wire:target="openCorrection"
                            :aria-label="__($row['status'] === 'unrecorded' ? 'Log intake for :name on :date' : 'Correct intake for :name on :date', ['name' => $name.($window === null ? '' : ' · '.$window->label), 'date' => DateDisplay::general($day)])">
                            {{ $row['status'] === 'unrecorded' ? __('Log intake') : __('Correct intake') }}
                        </flux:button>
                    @endif
                </li>
            @endforeach
        </ul>
        {{ $this->entries->links() }}
    @endif

    @include('fitness.supplement-correction-editor')
</section>
