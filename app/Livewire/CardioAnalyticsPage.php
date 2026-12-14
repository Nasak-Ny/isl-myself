<?php

namespace App\Livewire;

use App\Models\CardioActivity;
use App\Models\User;
use App\Support\CardioAnalytics;
use App\Support\MeasurementAnalytics;
use App\Support\WorkoutAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * @phpstan-import-type Period from MeasurementAnalytics
 * @phpstan-import-type Report from CardioAnalytics
 *
 * @property-read CarbonImmutable $today
 * @property-read Period $period
 * @property-read Period $precedingPeriod
 * @property-read Report $report
 * @property-read Report|null $precedingReport
 * @property-read string $measurementSystem
 */
abstract class CardioAnalyticsPage extends Component
{
    private const DEFAULT_RANGE = ['preset' => '30', 'start' => '', 'end' => ''];

    #[Locked]
    public int $ownerId;

    /** @var array<string, mixed> */
    public array $rangeInput = self::DEFAULT_RANGE;

    /** @var array{preset: string, start: string, end: string} */
    #[Locked]
    public array $range = self::DEFAULT_RANGE;

    #[Locked]
    public bool|string $rangePending = false;

    public bool $comparePeriod = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', CardioActivity::class);
        $this->ownerId = Auth::user()->id;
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

    /** @return Period */
    #[Computed]
    public function period(): array
    {
        if ($this->range['preset'] === 'custom' && $this->range['end'] <= $this->today->toDateString()) {
            return ['start' => MeasurementAnalytics::civilDate($this->range['start']), 'end' => MeasurementAnalytics::civilDate($this->range['end'])];
        }

        $days = $this->range['preset'] === 'custom' ? (int) self::DEFAULT_RANGE['preset'] : (int) $this->range['preset'];

        return MeasurementAnalytics::preset($this->today, $days);
    }

    /** @return Period */
    #[Computed]
    public function precedingPeriod(): array
    {
        return WorkoutAnalytics::preceding($this->period);
    }

    /** @return Report */
    #[Computed]
    public function report(): array
    {
        return CardioAnalytics::report($this->owner(), $this->period);
    }

    /** @return Report|null */
    #[Computed]
    public function precedingReport(): ?array
    {
        return $this->comparePeriod ? CardioAnalytics::report($this->owner(), $this->precedingPeriod) : null;
    }

    #[Computed]
    public function measurementSystem(): string
    {
        return $this->owner()->preferences->measurement_system;
    }

    public function updatedRangeInput(): void
    {
        $this->owner();
        $this->rangePending = true;
        $this->resetValidation(['rangeInput', 'rangeInput.*']);
        $dateRules = [
            'exclude_unless:rangeInput.preset,custom', 'bail', 'nullable', 'string', 'date_format:Y-m-d',
            'after_or_equal:'.CardioActivity::EARLIEST_DATE, 'before_or_equal:'.$this->today->toDateString(),
        ];
        $validator = Validator::make(['rangeInput' => $this->rangeInput], [
            'rangeInput' => ['required', 'array:preset,start,end'],
            'rangeInput.preset' => ['required', 'string', Rule::in(array_keys(MeasurementAnalytics::PRESETS))],
            'rangeInput.start' => $dateRules,
            'rangeInput.end' => $dateRules,
        ], attributes: [
            'rangeInput' => __('Filters'), 'rangeInput.preset' => __('Date range'),
            'rangeInput.start' => __('Start date'), 'rangeInput.end' => __('End date'),
        ]);
        if ($validator->fails()) {
            $this->getErrorBag()->merge($validator->errors());

            return;
        }

        $input = $validator->validated()['rangeInput'];
        $range = ['preset' => $input['preset'], 'start' => $input['start'] ?? '', 'end' => $input['end'] ?? ''];
        if ($range['preset'] === 'custom') {
            if ($range['start'] === '' || $range['end'] === '') {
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
        $this->range = $range;
    }

    public function resetRange(): void
    {
        $this->owner();
        $this->rangeInput = $this->range = self::DEFAULT_RANGE;
        $this->rangePending = false;
        $this->resetValidation(['rangeInput', 'rangeInput.*']);
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', CardioActivity::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
}
