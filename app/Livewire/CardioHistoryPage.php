<?php

namespace App\Livewire;

use App\Models\CardioActivity;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

abstract class CardioHistoryPage extends CardioPage
{
    private const DEFAULT_FILTERS = ['from' => '', 'to' => '', 'activity_type' => '', 'intensity' => ''];

    /** @var array<string, mixed> */
    public array $filterInput = self::DEFAULT_FILTERS;

    /** @var array{from: string, to: string, activity_type: string, intensity: string} */
    #[Locked]
    public array $filters = self::DEFAULT_FILTERS;

    #[Locked]
    public bool $filtersPending = false;

    public function updatedFilterInput(): void
    {
        $this->owner();
        $this->filtersPending = true;
        $dateRules = ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.CardioActivity::EARLIEST_DATE];
        $input = $this->validate([
            'filterInput' => ['required', 'array:from,to,activity_type,intensity'],
            'filterInput.from' => $dateRules,
            'filterInput.to' => [...$dateRules, ...(filled($this->filterInput['from'] ?? null) ? ['after_or_equal:filterInput.from'] : [])],
            'filterInput.activity_type' => ['nullable', 'string', Rule::in(array_keys(CardioActivity::TYPES))],
            'filterInput.intensity' => ['nullable', 'string', Rule::in([...range(1, 10), 'missing'])],
        ], attributes: [
            'filterInput' => __('Filters'),
            'filterInput.from' => __('Start date'),
            'filterInput.to' => __('End date'),
            'filterInput.activity_type' => __('Activity type'),
            'filterInput.intensity' => __('Perceived intensity'),
        ])['filterInput'];

        $filters = [
            'from' => $input['from'] ?? '',
            'to' => $input['to'] ?? '',
            'activity_type' => $input['activity_type'] ?? '',
            'intensity' => $input['intensity'] ?? '',
        ];
        $this->filtersPending = false;
        if ($filters !== $this->filters) {
            $this->filters = $filters;
            $this->resetPage();
            unset($this->activities);
        }
    }

    public function resetFilters(): void
    {
        $this->owner();
        $this->filterInput = $this->filters = self::DEFAULT_FILTERS;
        $this->filtersPending = false;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $this->resetPage();
        unset($this->activities);
    }

    /** @return LengthAwarePaginator<int, CardioActivity> */
    #[Computed]
    public function activities(): LengthAwarePaginator
    {
        $query = $this->owner()->cardioActivities();
        $filters = $this->filters;

        return $query
            ->when($filters['from'] !== '', fn ($query) => $query->where('activity_date', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn ($query) => $query->where('activity_date', '<=', $filters['to']))
            ->when($filters['activity_type'] !== '', fn ($query) => $query->where('activity_type', $filters['activity_type']))
            ->when($filters['intensity'] === 'missing', fn ($query) => $query->whereNull('intensity'))
            ->when($filters['intensity'] !== '' && $filters['intensity'] !== 'missing', fn ($query) => $query->where('intensity', (int) $filters['intensity']))
            ->latest('activity_date')->latest('id')->paginate(12);
    }
}
