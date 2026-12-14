<?php

use App\Models\RecoveryEntry;
use App\Models\User;
use App\Support\MeasurementAnalytics;
use App\Support\RecoveryAnalytics;
use App\Support\WorkoutAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Recovery analytics')] class extends Component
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
        Gate::authorize('viewAny', RecoveryEntry::class);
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

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    #[Computed]
    public function period(): array
    {
        if ($this->range['preset'] === 'custom' && $this->range['end'] <= $this->today->toDateString()) {
            return self::customPeriod($this->range['start'], $this->range['end']);
        }

        $days = $this->range['preset'] === 'custom' ? (int) self::DEFAULT_RANGE['preset'] : (int) $this->range['preset'];

        return MeasurementAnalytics::preset($this->today, $days);
    }

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    #[Computed]
    public function precedingPeriod(): array
    {
        return WorkoutAnalytics::preceding($this->period);
    }

    #[Computed]
    public function report(): array
    {
        return RecoveryAnalytics::report($this->owner(), $this->period);
    }

    #[Computed]
    public function precedingReport(): ?array
    {
        return $this->comparePeriod ? RecoveryAnalytics::report($this->owner(), $this->precedingPeriod) : null;
    }

    public function updatedRangeInput(): void
    {
        $this->owner();
        $this->rangePending = true;
        $this->resetValidation(['rangeInput', 'rangeInput.*']);
        $dateRules = [
            'exclude_unless:rangeInput.preset,custom', 'bail', 'nullable', 'string', 'date_format:Y-m-d',
            'after_or_equal:'.RecoveryEntry::EARLIEST_DATE, 'before_or_equal:'.$this->today->toDateString(),
        ];
        $input = $this->validate([
            'rangeInput' => ['required', 'array:preset,start,end'],
            'rangeInput.preset' => ['required', 'string', Rule::in(array_keys(MeasurementAnalytics::PRESETS))],
            'rangeInput.start' => $dateRules,
            'rangeInput.end' => $dateRules,
        ], attributes: [
            'rangeInput' => __('Filters'), 'rangeInput.preset' => __('Date range'),
            'rangeInput.start' => __('Start date'), 'rangeInput.end' => __('End date'),
        ])['rangeInput'];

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
            if (MeasurementAnalytics::days(self::customPeriod($range['start'], $range['end'])) > MeasurementAnalytics::MAX_DAYS) {
                $this->addError('rangeInput.end', __('Choose a date range of 366 days or fewer.'));

                return;
            }
        }

        $this->rangePending = false;
        $this->range = $range;
        unset($this->period, $this->precedingPeriod, $this->report, $this->precedingReport);
    }

    public function resetRange(): void
    {
        $this->owner();
        $this->rangeInput = $this->range = self::DEFAULT_RANGE;
        $this->rangePending = false;
        $this->resetValidation(['rangeInput', 'rangeInput.*']);
        unset($this->period, $this->precedingPeriod, $this->report, $this->precedingReport);
    }

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    private static function customPeriod(string $start, string $end): array
    {
        return ['start' => MeasurementAnalytics::civilDate($start), 'end' => MeasurementAnalytics::civilDate($end)];
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', RecoveryEntry::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
};
