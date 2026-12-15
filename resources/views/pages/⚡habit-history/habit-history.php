<?php

use App\Actions\SetHabitCompletion;
use App\Livewire\HabitReportsPage;
use App\Models\Habit;
use App\Support\HabitTimeline;
use App\Support\MeasurementAnalytics;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Title('Habit history')] class extends HabitReportsPage
{
    use WithPagination;

    public array $filterInput = [];

    #[Locked]
    public array $filters = [];

    #[Locked]
    public bool $filtersPending = false;

    #[Locked]
    public ?string $month = null;

    #[Locked]
    public ?array $correction = null;

    public function mount(): void
    {
        parent::mount();
        $this->resetFilters();
    }

    public function updatedFilterInput(): void
    {
        $this->owner();
        $this->filtersPending = true;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $input = $this->validate([
            'filterInput' => ['required', 'array:habit,category,start,end'],
            'filterInput.habit' => $this->habitRules(),
            'filterInput.category' => ['nullable', 'string', Rule::in($this->categories)],
            'filterInput.start' => ['required', ...$this->dateRules()],
            'filterInput.end' => ['required', ...$this->dateRules()],
        ], attributes: [
            'filterInput.habit' => __('Habit'), 'filterInput.category' => __('Category'),
            'filterInput.start' => __('Start date'), 'filterInput.end' => __('End date'),
        ])['filterInput'];
        if (! $this->validRange($input['start'], $input['end'], 'filterInput.end')) {
            return;
        }

        $this->filtersPending = false;
        $this->filters = ['habit' => $input['habit'] ?? '', 'category' => $input['category'] ?? '', 'start' => $input['start'], 'end' => $input['end']];
        $this->month = null;
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->owner();
        $this->filterInput = $this->filters = [
            'habit' => '', 'category' => '', 'start' => $this->today->subDays(29)->toDateString(), 'end' => $this->today->toDateString(),
        ];
        $this->month = null;
        $this->filtersPending = false;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $this->resetPage();
    }

    #[Computed]
    public function categories(): array
    {
        return $this->habits->pluck('category')->filter(fn (?string $category): bool => $category !== null)->unique()->sort()->values()->all();
    }

    #[Computed]
    public function period(): array
    {
        return $this->civilPeriod($this->filters['start'], $this->filters['end']);
    }

    #[Computed]
    public function timelines(): array
    {
        $category = $this->filters['category'];
        $habits = $this->selectedHabits($this->filters['habit'])->filter(fn (Habit $habit): bool => $category === '' || $habit->category === $category);
        HabitTimeline::load($habits, $this->period, $this->clock);
        $timelines = [];
        foreach ($habits as $habit) {
            $timeline = new HabitTimeline($habit, $this->clock);
            $bounds = $timeline->bounds($this->period);
            if ($bounds !== null) {
                $timelines[] = ['timeline' => $timeline, 'bounds' => $bounds];
            }
        }

        return $timelines;
    }

    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        $perPage = 12;
        $total = array_sum(array_map(fn (array $item): int => MeasurementAnalytics::days($item['bounds']), $this->timelines));
        $page = min($this->getPage(), max(1, (int) ceil($total / $perPage)));
        $skip = ($page - 1) * $perPage;
        $entries = [];
        for ($day = $this->period['end']; $day >= $this->period['start'] && count($entries) < $perPage; $day = $day->subDay()) {
            foreach ($this->timelines as ['timeline' => $timeline, 'bounds' => $bounds]) {
                if ($day < $bounds['start'] || $day > $bounds['end']) {
                    continue;
                }
                if ($skip > 0) {
                    $skip--;

                    continue;
                }
                $entries[] = ['habit' => $timeline->habit, 'day' => $timeline->day($day)];
                if (count($entries) === $perPage) {
                    break;
                }
            }
        }

        return new LengthAwarePaginator($entries, $total, $perPage, $page, ['path' => route('habits.history')]);
    }

    #[Computed]
    public function calendar(): ?array
    {
        if (count($this->timelines) !== 1) {
            return null;
        }

        ['timeline' => $timeline, 'bounds' => $bounds] = $this->timelines[0];
        $month = $this->month === null ? $bounds['end']->startOfMonth() : MeasurementAnalytics::civilDate($this->month);
        $days = [];
        for ($day = $month; $day->month === $month->month; $day = $day->addDay()) {
            $days[] = ['date' => $day, 'state' => $day >= $bounds['start'] && $day <= $bounds['end'] ? $timeline->day($day)['state'] : null];
        }

        return [
            'name' => $timeline->habit->name, 'month' => $month, 'days' => $days,
            'previous' => $month > $bounds['start']->startOfMonth(), 'next' => $month < $bounds['end']->startOfMonth(),
        ];
    }

    public function moveCalendar(int $months): void
    {
        $this->owner();
        $calendar = $this->calendar;
        if ($calendar !== null && (($months === -1 && $calendar['previous']) || ($months === 1 && $calendar['next']))) {
            $this->month = $calendar['month']->addMonths($months)->toDateString();
            unset($this->calendar);
        }
    }

    public function openCorrection(int $id, string $date): void
    {
        $habit = $this->owner()->habits()->findOrFail($id);
        Gate::authorize('recordCompletion', $habit);
        $this->resetValidation(['date', 'checkIn']);
        $this->validateDate($date);
        $day = MeasurementAnalytics::civilDate($date);
        HabitTimeline::load($habit->newCollection([$habit]), ['start' => $day, 'end' => $day], $this->clock);
        $record = (new HabitTimeline($habit, $this->clock))->day($day);
        if (! $record['canCorrect']) {
            $this->addError('checkIn', __('This date or schedule can no longer be corrected. Reopen history to review it.'));

            return;
        }

        $this->correction = [
            'id' => $id, 'name' => $habit->name, 'timezone' => $habit->timezone, 'date' => $date,
            'window' => $record['window']->id, 'revision' => $record['revision'], 'habitRevision' => $habit->revision,
            'checked' => ! $record['checked'],
        ];
        Flux::modal('habit-correction')->show();
    }

    public function saveCorrection(SetHabitCompletion $action): void
    {
        $owner = $this->owner();
        $draft = $this->correction;
        abort_if($draft === null, 404);
        $action->correct($owner, $draft['id'], $draft['date'], $draft['window'], $draft['revision'], $draft['checked'], $draft['habitRevision']);
        unset($this->timelines, $this->entries, $this->calendar);
        $this->closeCorrection();
        Flux::modal('habit-correction')->close();
        Flux::toast(variant: 'success', text: __('Habit check-in corrected.'));
    }

    public function closeCorrection(): void
    {
        $this->owner();
        $this->correction = null;
        $this->resetValidation(['date', 'checkIn']);
    }

    private function validateDate(string $date): void
    {
        validator(['date' => $date], ['date' => ['required', ...$this->dateRules()]])->validate();
    }
};
