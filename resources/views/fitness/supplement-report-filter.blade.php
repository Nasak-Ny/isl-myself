<flux:select :wire:model.live.change="$model" :label="__('Supplement')">
    <flux:select.option value="">{{ __('All supplements') }}</flux:select.option>
    @foreach ($this->supplements as $product)
        <flux:select.option wire:key="report-supplement-{{ $product->id }}" :value="$product->id">{{ $product->name }}</flux:select.option>
    @endforeach
</flux:select>
