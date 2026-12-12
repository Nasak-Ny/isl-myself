@use('App\Models\FoodDiaryEntry')

<div class="grid min-w-0 items-start gap-3 {{ $allowsDateCorrection ? 'sm:grid-cols-2' : '' }}">
    @if ($allowsDateCorrection)
        <flux:input wire:model="draft.diary_date" type="date" :label="__('Diary date')"
            :min="FoodDiaryEntry::EARLIEST_DATE" :max="$this->today" required />
    @endif
    <flux:select wire:model.live.change="draft.meal_type" :label="__('Meal')"
        :placeholder="($draft['meal_type'] ?? '') === '' ? __('Choose a meal') : null" required>
        @foreach (FoodDiaryEntry::MEALS as $key => $label)
            <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
        @endforeach
    </flux:select>
</div>
<flux:textarea wire:model="draft.notes" :label="__('Notes')" :badge="__('Optional')" rows="2" maxlength="2000" />
