<div class="grid min-w-0 items-start gap-3 sm:grid-cols-2">
    @if ($upload)
        <flux:input type="date" name="photo_date" :value="$this->today" :max="$this->today" min="1000-01-01" :label="__('Photo date')"
            aria-describedby="progress-photo-upload-date-error" x-bind:aria-invalid="Boolean(errors.photo_date)" required />
        <p id="progress-photo-upload-date-error" x-cloak x-show="errors.photo_date" x-text="errors.photo_date" role="alert" class="text-sm text-red-600 sm:row-start-2 dark:text-red-400"></p>
        <flux:select name="angle" :label="__('Photo angle')" aria-describedby="progress-photo-upload-angle-error" x-bind:aria-invalid="Boolean(errors.angle)" required>
            @foreach ($angles as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
        <p id="progress-photo-upload-angle-error" x-cloak x-show="errors.angle" x-text="errors.angle" role="alert" class="text-sm text-red-600 sm:col-start-2 sm:row-start-2 dark:text-red-400"></p>
    @else
        <flux:input type="date" wire:model="photo_date" :max="$this->today" min="1000-01-01" :label="__('Photo date')" required />
        <flux:select wire:model="angle" :label="__('Photo angle')" required>
            @foreach ($angles as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    @endif
</div>
@if ($upload)
    <flux:textarea name="notes" :label="__('Notes (optional)')" aria-describedby="progress-photo-upload-notes-error"
        x-bind:aria-invalid="Boolean(errors.notes)" maxlength="2000" rows="2" />
    <p id="progress-photo-upload-notes-error" x-cloak x-show="errors.notes" x-text="errors.notes" role="alert" class="text-sm text-red-600 dark:text-red-400"></p>
@else
    <flux:textarea wire:model="notes" :label="__('Notes (optional)')" maxlength="2000" rows="2" />
@endif
