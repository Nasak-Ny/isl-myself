@use('App\Models\NutritionTarget')
@use('App\Support\DateDisplay')
@use('App\Support\FoodCatalog')

<form wire:submit="save" wire:ignore.self x-bind:hidden="confirmation !== null" class="min-w-0 space-y-4">
    <div class="flex items-start justify-between gap-3">
        <flux:heading level="2" id="nutrition-target-heading" size="lg" tabindex="-1" autofocus>
            {{ $stopping ? __('Stop tracking targets') : __('New target revision') }}
        </flux:heading>
        <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
    </div>
    <flux:error name="target" />
    <flux:error name="draft" />
    @if ($this->reviewOutdated)
        <flux:callout icon="exclamation-triangle" color="amber">
            <flux:callout.text>{{ __('Targets changed elsewhere. Review the latest targets before saving.') }}</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" type="button" wire:click="reviewLatest">{{ __('Review latest targets') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif
    <flux:input type="date" wire:model.live.change="draft.effective_from" :label="__('Effective date')"
        :min="NutritionTarget::EARLIEST_DATE" :max="$this->today" required />
    @if ($this->reviewDate !== null && $this->reviewDate < $this->today)
        <flux:checkbox wire:model="draft.backdated_confirmed" :label="__('I understand this date may change earlier diary comparisons.')" />
    @endif
    @if ($this->reviewDate !== null)
        <div class="min-w-0 space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
            <flux:heading level="3">{{ __('Existing targets for this date') }}</flux:heading>
            @if ($this->applicable === null)
                <flux:text size="sm">{{ __('No targets apply to this date.') }}</flux:text>
            @else
                <flux:text size="sm">{{ __('Targets effective :date', ['date' => DateDisplay::general($this->applicable->effective_from)]) }}</flux:text>
                @if ($this->applicable->isStopped())
                    <flux:text size="sm">{{ __('Target tracking is off.') }}</flux:text>
                @else
                    @include('fitness.nutrition-target-values', ['targetValues' => $this->applicable->values()])
                @endif
            @endif
        </div>
    @endif
    @if ($stopping)
        <flux:text>{{ __('Tracking stays off from this date until the next target revision.') }}</flux:text>
    @else
        <fieldset class="min-w-0 space-y-2">
            <legend class="text-sm font-medium">{{ __('Daily targets') }}</legend>
            <flux:text size="sm">{{ __('Leave a field blank to keep that nutrient without a target.') }}</flux:text>
            <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
                @foreach (FoodCatalog::NUTRIENTS as $key => $label)
                    <flux:input wire:model="draft.{{ $key }}" type="number" inputmode="decimal" :step="NutritionTarget::MIN_AMOUNT"
                        :min="NutritionTarget::MIN_AMOUNT" :max="NutritionTarget::MAX_AMOUNT"
                        :label="__(':nutrient (:unit)', ['nutrient' => __($label), 'unit' => __($key === 'calories_kcal' ? 'kcal' : 'g')])" />
                @endforeach
            </div>
        </fieldset>
    @endif
    <flux:textarea wire:model="draft.notes" :label="__('Notes')" :badge="__('Optional')" rows="2" maxlength="2000" />
    <div class="flex flex-wrap justify-end gap-2">
        <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save" :disabled="$this->reviewOutdated">
            {{ $stopping ? __('Stop tracking targets') : __('Save target revision') }}
        </flux:button>
    </div>
</form>
