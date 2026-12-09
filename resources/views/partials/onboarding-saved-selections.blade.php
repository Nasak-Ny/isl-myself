@use('App\Models\BodyMeasurement')
@use('App\Support\DateDisplay')
@use('App\Support\FeatureRegistry')
@use('App\Support\FitnessGoalMeasurement')
@use('App\Support\FitnessMeasurementUnits')

<flux:card class="space-y-5">
    <div class="space-y-2">
        <flux:heading level="2">{{ __('Visible modules') }}</flux:heading>
        @if ($this->visibleModules === [])
            <flux:text>{{ __('No modules selected.') }}</flux:text>
        @else
            <ul class="flex flex-wrap gap-2">
                @foreach ($this->visibleModules as $feature)
                    <li><flux:badge size="sm">{{ __($feature['name']) }}</flux:badge></li>
                @endforeach
            </ul>
        @endif
    </div>

    @if (isset($this->visibleModules[FeatureRegistry::FITNESS_GOALS]))
        <div class="space-y-1">
            <flux:heading level="2">{{ __('Fitness goals') }}</flux:heading>
            @if ($this->initialGoal !== null)
                <flux:text class="wrap-anywhere">{{ $this->initialGoal->title }}</flux:text>
                @if ($this->initialGoal->effectiveTarget !== null)
                    <flux:text>{{ FitnessGoalMeasurement::describe($this->initialGoal->effectiveTarget, $this->initialGoal->kind, $user->preferences->measurement_system) }}</flux:text>
                @endif
            @else
                <flux:text>{{ __('No goal added during setup.') }}</flux:text>
            @endif
        </div>
    @endif

    @if (isset($this->visibleModules[FeatureRegistry::BODY_PROGRESS]))
        <div class="space-y-1">
            <flux:heading level="2">{{ __('Baseline measurements') }}</flux:heading>
            @if ($this->baseline !== null)
                <flux:text>{{ __('Measurement date: :date', ['date' => DateDisplay::general($this->baseline->measurement_date)]) }}</flux:text>
                <dl class="flex flex-wrap gap-x-4 gap-y-2">
                    @foreach (BodyMeasurement::GROUPS['primary'] as $field => $label)
                        @php($value = $this->baseline->getAttribute($field))
                        @continue($value === null)
                        <div>
                            <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __($label) }}</dt>
                            <dd>{{ FitnessMeasurementUnits::forDisplay($value, BodyMeasurement::quantity($field), $user->preferences->measurement_system, BodyMeasurement::bounds($field)) }} {{ __(FitnessMeasurementUnits::unit(BodyMeasurement::quantity($field), $user->preferences->measurement_system)) }}</dd>
                        </div>
                    @endforeach
                </dl>
            @else
                <flux:text>{{ __('No measurements added during setup.') }}</flux:text>
            @endif
        </div>
    @endif
</flux:card>
