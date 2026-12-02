@use('App\Support\MeasurementAnalytics')

<flux:select :wire:model.live.change="$prefix.'.preset'" :label="__('Date range')">
    @foreach (MeasurementAnalytics::PRESETS as $size => $label)
        <flux:select.option wire:key="{{ $prefix }}-preset-{{ $size }}" :value="$size">{{ __($label) }}</flux:select.option>
    @endforeach
</flux:select>
@if (($draft['preset'] ?? null) === 'custom')
    <flux:input type="date" :wire:model.live.change="$prefix.'.start'" :label="__('Start date')" />
    <flux:input type="date" :wire:model.live.change="$prefix.'.end'" :label="__('End date')" />
@endif
