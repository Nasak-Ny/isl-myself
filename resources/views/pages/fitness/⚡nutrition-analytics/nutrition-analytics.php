<?php

use App\Models\FoodDiaryEntry;
use App\Models\User;
use App\Support\FoodCatalog;
use App\Support\MeasurementAnalytics;
use App\Support\MeasurementChart;
use App\Support\NutritionAnalytics;
use App\Support\WorkoutAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Nutrition Analytics')] class extends Component
{
    private const DEFAULT_RANGE = ['preset' => '30', 'start' => '', 'end' => ''];

    #[Locked]
    public int $ownerId;

    public array $rangeInput = self::DEFAULT_RANGE;

    #[Locked]
    public array $range = self::DEFAULT_RANGE;

    #[Locked]
    public bool|string $rangePending = false;

    public mixed $nutrientInput = 'calories_kcal';

    #[Locked]
    public string $nutrient = 'calories_kcal';

    public mixed $monthInput = '';

    #[Locked]
    public string $month = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', FoodDiaryEntry::class);
        $this->ownerId = Auth::user()->id;
        $this->monthInput = $this->month = $this->today->format('Y-m');
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function today(): CarbonImmutable
    {
        return MeasurementAnalytics::civilDate($this->owner()->preferences->localDate()->toDateString());
    }

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    #[Computed]
    public function period(): array
    {
        if ($this->range['preset'] === 'custom' && $this->range['end'] <= $this->today->toDateString()) {
            return ['start' => MeasurementAnalytics::civilDate($this->range['start']), 'end' => MeasurementAnalytics::civilDate($this->range['end'])];
        }

        return MeasurementAnalytics::preset($this->today, $this->range['preset'] === 'custom' ? 30 : (int) $this->range['preset']);
    }

    #[Computed]
    public function report(): array
    {
        return NutritionAnalytics::report($this->owner(), $this->period);
    }

    #[Computed]
    public function weekly(): bool
    {
        return MeasurementAnalytics::days($this->period) > NutritionAnalytics::DAILY_CHART_DAYS;
    }

    #[Computed]
    public function trend(): array
    {
        return NutritionAnalytics::trend($this->period, $this->report['days'], $this->nutrient);
    }

    #[Computed]
    public function chart(): array
    {
        $readings = $groups = $names = [];
        $group = 0;
        foreach ($this->trend as $row) {
            if ($row['intake']['average'] === null) {
                $group++;

                continue;
            }

            $readings[] = ['date' => $row['start'], 'value' => NutritionAnalytics::number($row['intake']['average'], 6)];
            $groups[] = $group;
            $names[] = $row['intake']['estimated'] ? __('Includes estimates') : '';
        }

        $layout = MeasurementChart::series($this->period, $readings);
        $sequences = [];
        foreach ($layout['points'] as $index => $point) {
            $sequences[$groups[$index]][] = $point;
        }

        return ['layout' => $layout, 'sequences' => $sequences, 'names' => $names];
    }

    /** @return array<string, CarbonImmutable> */
    #[Computed]
    public function months(): array
    {
        return WorkoutAnalytics::months($this->period);
    }

    #[Computed]
    public function calendarMonth(): CarbonImmutable
    {
        return $this->months[$this->month] ?? $this->period['end']->startOfMonth();
    }

    public function updatedRangeInput(): void
    {
        $this->owner();
        $this->rangePending = true;
        $this->resetValidation(['rangeInput', 'rangeInput.preset', 'rangeInput.start', 'rangeInput.end']);
        $dateRules = [
            'exclude_unless:rangeInput.preset,custom', 'bail', 'nullable', 'string', 'date_format:Y-m-d',
            'after_or_equal:'.FoodDiaryEntry::EARLIEST_DATE, 'before_or_equal:'.$this->today->toDateString(),
        ];
        $validator = Validator::make(['rangeInput' => $this->rangeInput], [
            'rangeInput' => ['required', 'array:preset,start,end'],
            'rangeInput.preset' => ['required', 'string', Rule::in(array_keys(MeasurementAnalytics::PRESETS))],
            'rangeInput.start' => $dateRules,
            'rangeInput.end' => $dateRules,
        ], attributes: ['rangeInput.preset' => __('Date range'), 'rangeInput.start' => __('Start date'), 'rangeInput.end' => __('End date')]);
        if ($validator->fails()) {
            $this->getErrorBag()->merge($validator->errors());

            return;
        }

        $range = array_replace(self::DEFAULT_RANGE, $validator->validated()['rangeInput']);
        if ($range['preset'] === 'custom') {
            if (blank($range['start']) || blank($range['end'])) {
                $this->rangePending = 'incomplete';

                return;
            }
            if ($range['end'] < $range['start']) {
                $this->addError('rangeInput.end', __('The end date must be on or after the start date.'));

                return;
            }
            $period = ['start' => MeasurementAnalytics::civilDate($range['start']), 'end' => MeasurementAnalytics::civilDate($range['end'])];
            if (MeasurementAnalytics::days($period) > MeasurementAnalytics::MAX_DAYS) {
                $this->addError('rangeInput.end', __('Choose a date range of 366 days or fewer.'));

                return;
            }
        }

        $this->rangePending = false;
        if ($range !== $this->range) {
            $this->range = $range;
            $this->refreshPeriod();
        }
    }

    public function resetRange(): void
    {
        $this->owner();
        $this->rangeInput = $this->range = self::DEFAULT_RANGE;
        $this->rangePending = false;
        $this->resetValidation(['rangeInput', 'rangeInput.preset', 'rangeInput.start', 'rangeInput.end']);
        $this->refreshPeriod();
    }

    public function updatedNutrientInput(): void
    {
        $this->owner();
        $this->nutrient = $this->validateOnly('nutrientInput', [
            'nutrientInput' => ['required', 'string', Rule::in(array_keys(FoodCatalog::NUTRIENTS))],
        ], attributes: ['nutrientInput' => __('Nutrient')])['nutrientInput'];
        unset($this->trend, $this->chart);
    }

    public function updatedMonthInput(): void
    {
        $this->owner();
        $this->month = $this->validateOnly('monthInput', [
            'monthInput' => ['required', 'string', Rule::in(array_keys($this->months))],
        ], attributes: ['monthInput' => __('Calendar month')])['monthInput'];
        unset($this->calendarMonth);
    }

    private function refreshPeriod(): void
    {
        unset($this->period, $this->report, $this->weekly, $this->trend, $this->chart, $this->months, $this->calendarMonth);
        $this->monthInput = $this->month = $this->period['end']->format('Y-m');
        $this->resetValidation('monthInput');
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', FoodDiaryEntry::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
