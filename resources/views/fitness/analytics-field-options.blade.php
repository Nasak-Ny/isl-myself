@foreach (\App\Models\BodyMeasurement::labels() as $key => $label)
    <flux:select.option wire:key="{{ $context }}-{{ $key }}" :value="$key">{{ __($label) }}</flux:select.option>
@endforeach
