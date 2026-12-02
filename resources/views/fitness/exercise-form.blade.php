@use('App\Support\ExerciseClassification', 'Classification')

@php
    $mode = is_string($draft['tracking_mode'] ?? null) ? $draft['tracking_mode'] : '';
    $loads = Classification::allowedLoads($mode);
    $load = is_string($draft['load_convention'] ?? null) ? (Classification::LOADS[$draft['load_convention']] ?? null) : null;
@endphp

<form wire:submit="saveExercise" class="space-y-5">
    <flux:heading size="lg">{{ $editingId === null ? __('New exercise') : __('Edit exercise') }}</flux:heading>
    <flux:error name="exercise" />
    <flux:error name="draft" />
    <flux:input wire:model="draft.name" :label="__('Exercise name')" required maxlength="120" />

    <div class="grid gap-4 sm:grid-cols-2">
        <flux:select wire:model.live="draft.equipment_type" :label="__('Equipment')">
            @foreach (Classification::EQUIPMENT as $key => $label)
                <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="draft.tracking_mode" :label="__('Tracking mode')">
            @foreach (Classification::TRACKING as $key => $label)
                <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($loads !== [])
        <flux:select wire:model.live="draft.load_convention" :label="__('Load convention')" :description="$load === null ? null : __($load['description'])">
            <flux:select.option value="">{{ __('No load convention') }}</flux:select.option>
            @foreach ($loads as $key)
                <flux:select.option :value="$key">{{ __(Classification::LOADS[$key]['label']) }}</flux:select.option>
            @endforeach
        </flux:select>
    @else
        <flux:error name="draft.load_convention" />
    @endif

    @foreach (['primary' => __('Primary muscles'), 'secondary' => __('Secondary muscles')] as $role => $label)
        <flux:checkbox.group :wire:model="'draft.'.$role" :label="$label" :description="$role === 'primary' ? __('Choose at least one primary muscle.') : null" class="grid grid-cols-2 gap-x-3 sm:grid-cols-3">
            @foreach (Classification::MUSCLES as $key => $muscle)
                <flux:checkbox :value="$key" :label="__($muscle)" />
            @endforeach
        </flux:checkbox.group>
        @foreach ($errors->get('draft.'.$role.'.*') as $messages)
            @foreach ($messages as $message)
                <p class="text-sm text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
            @endforeach
        @endforeach
    @endforeach

    <flux:textarea wire:model="draft.instructions" :label="__('Instructions')" rows="3" maxlength="4000" />
    <flux:textarea wire:model="draft.common_mistakes" :label="__('Common mistakes')" rows="3" maxlength="4000" />

    <div class="flex flex-wrap justify-end gap-2">
        <flux:modal.close><flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
        <flux:button type="submit" variant="primary">{{ __('Save exercise') }}</flux:button>
    </div>
</form>
