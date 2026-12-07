@use('App\Models\FitnessProfile')
@use('App\Support\DateDisplay')
@use('App\Support\FitnessMeasurementUnits')
@use('Carbon\CarbonImmutable')

@php
    $step = $estimateStep;
    $heightUnit = FitnessMeasurementUnits::unit('circumference', $estimateUnits);
    $weightUnit = FitnessMeasurementUnits::unit('weight', $estimateUnits);
@endphp

<form wire:key="nutrition-estimate-step-{{ $step }}" wire:submit="{{ match ($step) { 1 => 'reviewInformation', 2 => 'previewEstimate', 3 => 'applyEstimate' } }}"
    wire:ignore.self x-bind:hidden="confirmation !== null" class="min-w-0 space-y-4">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0 space-y-1">
            <flux:text size="sm">{{ __('Step :step of 3', ['step' => $step]) }}</flux:text>
            <flux:heading level="2" id="nutrition-estimate-heading" size="lg" tabindex="-1" autofocus>
                {{ match ($step) { 1 => __('Review information'), 2 => __('Choose an objective'), 3 => __('Review estimated targets') } }}
            </flux:heading>
        </div>
        <flux:button type="button" variant="ghost" size="sm" icon="x-mark" :aria-label="__('Close modal')" x-on:click="requestDiscard()" />
    </div>

    <div aria-live="polite">
        <flux:error name="estimation" />
        <flux:error name="estimateDraft" />
        <flux:error name="target" />
    </div>

    @if ($step === 1)
        <flux:text>{{ __('These calculations provide general nutrition estimates for eligible adults. Your actual nutritional needs may vary depending on your health, lifestyle and individual circumstances.') }}</flux:text>

        <div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
            <flux:input wire:model="estimateDraft.age" type="number" inputmode="numeric" :label="__('Age in completed years')"
                :description:trailing="__('For ages 19 to 78.')" />
            <flux:select wire:model="estimateDraft.coefficient" :label="__('Equation coefficient')">
                <flux:select.option value="">{{ __('Select a coefficient') }}</flux:select.option>
                <flux:select.option value="male">{{ __('Male') }}</flux:select.option>
                <flux:select.option value="female">{{ __('Female') }}</flux:select.option>
            </flux:select>
            <flux:input wire:model="estimateDraft.height" type="number" inputmode="decimal" step="0.001"
                :label="__('Height (:unit)', ['unit' => __($heightUnit)])" />
            <flux:input wire:model="estimateDraft.weight" type="number" inputmode="decimal" step="0.001" :label="__('Body weight (:unit)', ['unit' => __($weightUnit)])"
                :description:trailing="$estimateWeightDate === null ? null : __('Prefill from measurement on :date.', ['date' => DateDisplay::general(CarbonImmutable::parse($estimateWeightDate))])" />
        </div>

        <flux:select wire:model="estimateDraft.activity_level" :label="__('Activity level')">
            <flux:select.option value="">{{ __('Choose an activity level') }}</flux:select.option>
            @foreach (FitnessProfile::ACTIVITY_LEVELS as $value => $label)
                <flux:select.option :value="$value">{{ __($label) }}</flux:select.option>
            @endforeach
        </flux:select>

        <fieldset class="min-w-0 space-y-2">
            <legend class="mb-2 text-sm font-medium">{{ __('Eligibility confirmation') }}</legend>
            <flux:text size="sm">{{ __('Use manual targets if any of the following apply to you:') }}</flux:text>
            <ul class="list-disc space-y-0.5 ps-5 text-sm text-zinc-600 dark:text-zinc-400">
                <li>{{ __('Pregnancy or breastfeeding') }}</li>
                <li>{{ __('Current or past eating disorders or disordered eating') }}</li>
                <li>{{ __('Medical circumstances requiring individualized nutrition guidance') }}</li>
                <li>{{ __('Recent unexplained weight loss') }}</li>
            </ul>
            <flux:text size="sm">{{ __('BMI is an imperfect screening measure. The calculator uses it to screen which estimates are available.') }}</flux:text>
            <flux:checkbox wire:model="estimateDraft.eligible" :label="__('I confirm that none of these circumstances apply to me.')" />
        </fieldset>
    @elseif ($step === 2)
        <flux:radio.group wire:model.live="estimateDraft.objective" :label="__('Fitness objective')">
            <flux:radio value="fat_loss" :label="__('Fat loss')" :description="__('Estimate a modest reduction from maintenance.')" />
            <flux:radio value="maintenance" :label="__('Weight maintenance')" :description="__('Estimate intake at maintenance.')" />
            <flux:radio value="muscle_gain" :label="__('Muscle gain')" :description="__('Estimate a modest increase from maintenance.')" />
        </flux:radio.group>

        @if (($estimateDraft['objective'] ?? null) === 'muscle_gain')
            <flux:text size="sm">{{ __('Building muscle also requires an appropriate resistance-training stimulus.') }}</flux:text>
            <flux:checkbox wire:model="estimateDraft.resistance_training" :label="__('I confirm I do resistance training.')" />
        @endif
    @elseif ($estimateReview !== null)
        <div class="min-w-0 space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
            <flux:heading level="3">{{ __('Estimated daily targets') }}</flux:heading>
            @include('fitness.nutrition-target-values', ['targetValues' => $estimateReview['calculation']['outputs']])
            <flux:text size="sm">{{ __('Targets effective :date', ['date' => DateDisplay::general(CarbonImmutable::parse($estimateReview['date']))]) }}</flux:text>
        </div>
        <flux:text size="sm">{{ __('These targets are estimates, not medical advice. Review them carefully before applying them to your nutrition plan.') }}</flux:text>

        @include('fitness.nutrition-estimate-calculation', ['calculation' => $estimateReview['calculation']])

        @if ($this->current !== null)
            <details class="min-w-0 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
                <summary class="cursor-pointer rounded-sm text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-4">
                    {{ __('Existing targets for this date') }}
                </summary>
                <div class="mt-3 min-w-0">
                    @if ($this->current->isStopped())
                        <flux:text size="sm">{{ __('Target tracking is off.') }}</flux:text>
                    @else
                        @include('fitness.nutrition-target-values', ['targetValues' => $this->current->values()])
                    @endif
                </div>
            </details>
        @endif
    @endif

    @if ($step === 3 && $this->reviewOutdated)
        <flux:callout icon="exclamation-triangle" color="amber">
            <flux:callout.text>{{ __('Targets changed elsewhere. Review the latest targets before saving.') }}</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" type="button" wire:click="reviewLatestEstimate">{{ __('Review latest targets') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <div class="flex flex-wrap justify-end gap-2">
        <flux:button type="button" variant="ghost" x-on:click="requestDiscard()" x-bind:disabled="closing">{{ __('Cancel') }}</flux:button>
        @if ($step > 1)
            <flux:button type="button" variant="ghost" wire:click="editEstimate" wire:loading.attr="disabled">{{ __('Back') }}</flux:button>
        @endif
        @if ($step < 3)
            <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                {{ $step === 1 ? __('Continue') : __('Calculate estimate') }}
            </flux:button>
        @elseif ($estimateReview !== null)
            <flux:button type="button" variant="ghost" wire:click="editEstimateAsManual" wire:loading.attr="disabled" :disabled="$this->reviewOutdated">{{ __('Edit as manual targets') }}</flux:button>
            <flux:button type="submit" variant="primary" wire:loading.attr="disabled" :disabled="$this->reviewOutdated">{{ __('Apply estimated targets') }}</flux:button>
        @endif
    </div>
</form>
