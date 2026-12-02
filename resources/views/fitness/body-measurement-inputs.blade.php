@use('App\Models\BodyMeasurement')
@use('App\Support\FitnessMeasurementUnits')

<div class="grid min-w-0 items-start gap-4 sm:grid-cols-2">
    @foreach ($fields as $field => $label)
        <flux:input
            wire:key="body-measurement-input-{{ $field }}"
            wire:model="values.{{ $field }}"
            inputmode="decimal"
            :label="__(':measurement (:unit)', ['measurement' => __($label), 'unit' => __(FitnessMeasurementUnits::unit(BodyMeasurement::quantity($field), $formSystem))])"
        />
    @endforeach
</div>
