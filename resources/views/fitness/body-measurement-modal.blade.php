<flux:modal name="body-measurement-form" wire:close="closeMeasurement" class="w-full max-w-xl">
    @if ($formOpen)
        @include('fitness.body-measurement-form')
    @endif
</flux:modal>
