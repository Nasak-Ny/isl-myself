<?php

use App\Livewire\HabitReportsPage;
use App\Support\HabitAnalytics;
use App\Support\MeasurementAnalytics;
use App\Support\WorkoutAnalytics;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

new #[Title('Habit analytics')] class extends HabitReportsPage
{
    private const DEFAULT_RANGE = ['preset' => '30', 'start' => '', 'end' => ''];

    public array $rangeInput = self::DEFAULT_RANGE;

    #[Locked]
    public array $range = self::DEFAULT_RANGE;

    #[Locked]
    public bool|string $rangePending = false;

    public mixed $habitInput = '';

    #[Locked]
    public string $habit = '';

    public bool $comparePeriod = false;

    #[Computed]
    public function period(): array
    {
        return $this->range['preset'] === 'custom'
            ? $this->civilPeriod($this->range['start'], $this->range['end'])
            : MeasurementAnalytics::preset($this->today, (int) $this->range['preset']);
    }

    #[Computed]
    public function precedingPeriod(): array
    {
        return WorkoutAnalytics::preceding($this->period);
    }

    #[Computed]
    public function report(): array
    {
        return HabitAnalytics::report($this->selectedHabits($this->habit), $this->period, $this->clock);
    }

    #[Computed]
    public function precedingReport(): ?array
    {
        return $this->comparePeriod ? HabitAnalytics::report($this->selectedHabits($this->habit), $this->precedingPeriod, $this->clock) : null;
    }

    public function updatedHabitInput(): void
    {
        $this->owner();
        $this->habit = $this->validate(['habitInput' => $this->habitRules()], attributes: ['habitInput' => __('Habit')])['habitInput'] ?? '';
    }

    public function updatedRangeInput(): void
    {
        $this->owner();
        $this->rangePending = true;
        $this->resetValidation(['rangeInput', 'rangeInput.*']);
        $dateRules = ['exclude_unless:rangeInput.preset,custom', 'nullable', ...$this->dateRules()];
        $input = $this->validate([
            'rangeInput' => ['required', 'array:preset,start,end'],
            'rangeInput.preset' => ['required', 'string', Rule::in(array_keys(MeasurementAnalytics::PRESETS))],
            'rangeInput.start' => $dateRules, 'rangeInput.end' => $dateRules,
        ], attributes: [
            'rangeInput.preset' => __('Date range'), 'rangeInput.start' => __('Start date'), 'rangeInput.end' => __('End date'),
        ])['rangeInput'];
        $range = ['preset' => $input['preset'], 'start' => $input['start'] ?? '', 'end' => $input['end'] ?? ''];
        if ($range['preset'] === 'custom') {
            if ($range['start'] === '' || $range['end'] === '') {
                $this->rangePending = 'incomplete';

                return;
            }
            if (! $this->validRange($range['start'], $range['end'], 'rangeInput.end')) {
                return;
            }
        }

        $this->range = $range;
        $this->rangePending = false;
    }

    public function resetRange(): void
    {
        $this->owner();
        $this->rangeInput = $this->range = self::DEFAULT_RANGE;
        $this->rangePending = false;
        $this->resetValidation(['rangeInput', 'rangeInput.*']);
    }
};
