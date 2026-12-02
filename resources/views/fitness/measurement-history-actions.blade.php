<flux:dropdown align="end" class="shrink-0">
    <flux:button type="button" variant="ghost" size="sm" icon="ellipsis-horizontal" square
        :aria-label="__('Actions for :date', ['date' => \App\Support\DateDisplay::general($record->measurement_date)])" />
    <flux:menu>
        <flux:menu.item wire:click="showDetails({{ $record->id }})">{{ __('View details') }}</flux:menu.item>
        <flux:menu.item wire:click="editMeasurement({{ $record->id }})">{{ __('Edit measurements') }}</flux:menu.item>
        <flux:menu.item wire:click="confirmDateCorrection({{ $record->id }})">{{ __('Correct date') }}</flux:menu.item>
        <flux:menu.separator />
        <flux:menu.item wire:click="confirmDeletion({{ $record->id }})" variant="danger">{{ __('Delete record') }}</flux:menu.item>
    </flux:menu>
</flux:dropdown>
