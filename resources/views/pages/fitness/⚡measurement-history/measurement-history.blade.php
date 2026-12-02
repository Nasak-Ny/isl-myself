@use('App\Models\BodyMeasurement')
@use('App\Support\DateDisplay')
@use('Carbon\CarbonImmutable')

<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6 sm:gap-8">
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.body-progress')" wire:navigate>{{ __('Body Progress') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Measurement History') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <header class="flex flex-col items-start gap-4 sm:flex-row sm:items-center sm:justify-between">
        <h1 class="text-3xl leading-tight font-semibold wrap-anywhere sm:text-4xl">{{ __('Measurement History') }}</h1>
        <flux:button :href="route('fitness.body-progress')" wire:navigate icon="arrow-left" variant="ghost">
            {{ __('Return to Body Progress') }}
        </flux:button>
    </header>

    @php($labels = BodyMeasurement::labels())
    <flux:card class="flex min-w-0 flex-col gap-4 border-zinc-200/80! dark:border-white/10!">
        <flux:heading level="2" id="history-filter-heading">{{ __('Filter measurements') }}</flux:heading>
        <div role="group" aria-labelledby="history-filter-heading" class="grid min-w-0 items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <flux:input type="date" wire:model.live.change="filterStart" :label="__('Start date')" :badge="__('Optional')" />
            <flux:input type="date" wire:model.live.change="filterEnd" :label="__('End date')" :badge="__('Optional')" />
            <flux:select wire:model.live.change="filterField" :label="__('Measurement type')" class="min-w-0">
                <flux:select.option value="all">{{ __('All measurements') }}</flux:select.option>
                @foreach ($labels as $field => $label)
                    <flux:select.option wire:key="filter-field-{{ $field }}" :value="$field">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live.change="filterPhase" :label="__('Fitness phase')" class="min-w-0">
                <flux:select.option value="all">{{ __('All phases') }}</flux:select.option>
                <flux:select.option value="outside">{{ __('Outside any phase') }}</flux:select.option>
                @foreach ($this->phaseOptions as $phase)
                    <flux:select.option wire:key="filter-phase-{{ $phase->id }}" :value="$phase->id">
                        {{ $phase->title }} · {{ DateDisplay::general($phase->start_date) }}
                    </flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live.change="filterSort" :label="__('Sort order')">
                <flux:select.option value="newest">{{ __('Newest first') }}</flux:select.option>
                <flux:select.option value="oldest">{{ __('Oldest first') }}</flux:select.option>
            </flux:select>
            <div class="flex flex-wrap gap-2 self-end">
                <flux:button type="button" size="sm" wire:click="resetFilters" variant="ghost">{{ __('Reset filters') }}</flux:button>
            </div>
        </div>
    </flux:card>

    @php($rows = $this->measurements)
    @php($units = $this->measurementSystem)
    @php($displayFields = BodyMeasurement::SUMMARY_FIELDS)
    @if (isset($labels[$filters['filterField']]) && ! in_array($filters['filterField'], $displayFields, true))
        @php($displayFields[] = $filters['filterField'])
    @endif

    <section id="measurement-history-results" aria-labelledby="history-results-heading" class="flex min-w-0 flex-col gap-4">
        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <flux:heading level="2" size="lg" id="history-results-heading">{{ __('Measurement records') }}</flux:heading>
            <flux:text role="status">{{ trans_choice(':count record|:count records', $rows->total()) }}</flux:text>
        </div>
        @include('fitness.filter-feedback', [
            'targets' => 'filterStart,filterEnd,filterField,filterPhase,filterSort,resetFilters,gotoPage,nextPage,previousPage',
            'pending' => $filtersPending,
        ])

        @if ($rows->isEmpty())
            <flux:card class="flex flex-col gap-2 border-zinc-200/80! dark:border-white/10!">
                @if ($filters['filterStart'] !== null || $filters['filterEnd'] !== null || $filters['filterField'] !== 'all' || $filters['filterPhase'] !== 'all')
                    <flux:heading level="3">{{ __('No records match these filters.') }}</flux:heading>
                    <flux:text>{{ __('Try a different date range or reset the filters.') }}</flux:text>
                @else
                    <flux:heading level="3">{{ __('You have no measurement records yet.') }}</flux:heading>
                    <flux:text>{{ __('Log your first daily record with any measurement you want to track.') }}</flux:text>
                @endif
            </flux:card>
        @else
            <flux:card class="hidden min-w-0 overflow-x-auto border-zinc-200/80! md:block dark:border-white/10!">
                <flux:table :aria-label="__('Measurement records')">
                    <flux:table.columns>
                        <flux:table.column>{{ __('Measurement date') }}</flux:table.column>
                        @foreach ($displayFields as $field)
                            <flux:table.column wire:key="history-heading-{{ $field }}">{{ __($labels[$field]) }}</flux:table.column>
                        @endforeach
                        <flux:table.column><span class="sr-only">{{ __('Record actions') }}</span></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($rows as $record)
                            <flux:table.row wire:key="history-row-{{ $record->id }}">
                                <flux:table.cell variant="strong">
                                    <time datetime="{{ $record->measurement_date->toDateString() }}">{{ DateDisplay::general($record->measurement_date) }}</time>
                                </flux:table.cell>
                                @foreach ($displayFields as $field)
                                    <flux:table.cell wire:key="history-cell-{{ $record->id }}-{{ $field }}">
                                        @include('fitness.measurement-history-reading')
                                    </flux:table.cell>
                                @endforeach
                                <flux:table.cell class="text-end">
                                    @include('fitness.measurement-history-actions')
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </flux:card>

            <ul class="grid min-w-0 gap-3 md:hidden">
                @foreach ($rows as $record)
                    <li wire:key="history-card-{{ $record->id }}" class="min-w-0">
                        <flux:card class="flex min-w-0 flex-col gap-3 border-zinc-200/80! p-4 dark:border-white/10!">
                            <div class="flex items-center justify-between gap-2">
                                <time class="text-sm font-semibold tabular-nums" datetime="{{ $record->measurement_date->toDateString() }}">{{ DateDisplay::general($record->measurement_date) }}</time>
                                @include('fitness.measurement-history-actions')
                            </div>
                            <dl class="grid min-w-0 grid-cols-2 gap-x-3 gap-y-2">
                                @foreach ($displayFields as $field)
                                    <div wire:key="history-card-{{ $record->id }}-{{ $field }}" class="min-w-0">
                                        <dt class="text-xs leading-relaxed wrap-anywhere text-zinc-600 dark:text-zinc-400">{{ __($labels[$field]) }}</dt>
                                        <dd class="text-sm font-medium">@include('fitness.measurement-history-reading')</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </flux:card>
                    </li>
                @endforeach
            </ul>
        @endif

        <flux:pagination :paginator="$rows" scroll-to="#measurement-history-results" />
    </section>

    <flux:modal name="body-history-details" wire:close="closeDetails" class="w-full max-w-xl">
        @if ($this->detailRecord)
            @include('fitness.measurement-history-details', ['record' => $this->detailRecord, 'phase' => $this->detailPhase])
        @elseif ($detailsId !== null)
            <flux:heading level="2">{{ __('This measurement record is no longer available.') }}</flux:heading>
        @endif
    </flux:modal>

    <flux:modal name="body-history-confirmation" wire:close="closeConfirmation" class="w-full max-w-lg">
        @if ($confirmation !== null)
            @php($deleting = $confirmation['ability'] === 'delete')
            @php($date = DateDisplay::general(CarbonImmutable::createFromFormat('!Y-m-d', $confirmation['date'])))
            <form wire:submit="{{ $deleting ? 'deleteRecord' : 'correctDate' }}" class="flex min-w-0 flex-col gap-4">
                <div class="flex flex-col gap-2">
                    <flux:heading level="2" size="lg">{{ $deleting ? __('Delete measurement record?') : __('Correct measurement date') }}</flux:heading>
                    <flux:text>{{ __('Measurement recorded on :date.', ['date' => $date]) }}</flux:text>
                    @if ($deleting)
                        <flux:text>{{ __('This permanently removes all measurements and notes for this date.') }}</flux:text>
                    @endif
                </div>
                <flux:error name="record" />
                @unless ($deleting)
                    <flux:input type="date" wire:model="correctedDate" :label="__('Corrected date')" />
                @endunless
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" :variant="$deleting ? 'danger' : 'primary'">
                        {{ $deleting ? __('Delete record') : __('Save corrected date') }}
                    </flux:button>
                </div>
            </form>
        @endif
    </flux:modal>

    @include('fitness.body-measurement-modal')
</div>
