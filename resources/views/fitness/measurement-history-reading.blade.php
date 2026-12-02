@use('App\Models\BodyMeasurement')
@use('App\Support\FitnessMeasurementUnits')

@php($value = $record->getAttribute($field))
@if ($value === null)
    <span aria-hidden="true">—</span><span class="sr-only">{{ __('Not recorded') }}</span>
@else
    @php($quantity = BodyMeasurement::quantity($field))
    <span class="tabular-nums">
        {{ FitnessMeasurementUnits::forDisplay($value, $quantity, $units, BodyMeasurement::bounds($field)) }}
        {{ __(FitnessMeasurementUnits::unit($quantity, $units)) }}
    </span>
@endif
