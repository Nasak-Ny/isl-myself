@use('App\Models\FitnessPhase')

<form wire:submit="savePhase" class="flex flex-col gap-5">
    <flux:heading level="2" size="lg">{{ $editingPhaseId === null ? __('Start phase') : __('Edit phase') }}</flux:heading>
    <flux:error name="phase" />

    <flux:input wire:model="title" :label="__('Phase title')" maxlength="120" />

    <div class="grid min-w-0 items-start gap-4 sm:grid-cols-2">
        <flux:select wire:model.live="type" :label="__('Phase type')">
            @foreach (FitnessPhase::TYPES as $key => $definition)
                <flux:select.option :value="$key">{{ __($definition['label']) }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:input wire:model="startDate" type="date" :label="__('Start date')" :disabled="$editingPhaseId !== null" />
    </div>

    @if (is_string($type) && isset(FitnessPhase::TYPES[$type]))
        <flux:text size="sm" class="leading-relaxed text-zinc-600 dark:text-zinc-400">{{ __(FitnessPhase::TYPES[$type]['description']) }}</flux:text>
    @endif

    <flux:textarea wire:model="notes" :label="__('Notes')" :badge="__('Optional')" rows="3" maxlength="2000" />

    <div class="flex flex-wrap justify-end gap-2">
        <flux:modal.close>
            <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
        </flux:modal.close>
        <flux:button type="submit" variant="primary">{{ $editingPhaseId === null ? __('Start phase') : __('Save') }}</flux:button>
    </div>
</form>
