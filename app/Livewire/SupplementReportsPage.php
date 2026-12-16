<?php

namespace App\Livewire;

use App\Models\Supplement;
use App\Models\User;
use App\Support\MeasurementAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * @property-read Collection<int, Supplement> $supplements
 * @property-read CarbonImmutable $clock
 * @property-read CarbonImmutable $today
 */
abstract class SupplementReportsPage extends Component
{
    #[Locked]
    public int $ownerId;

    public function mount(): void
    {
        Gate::authorize('viewAny', Supplement::class);
        $this->ownerId = Auth::user()->id;
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    /** @return Collection<int, Supplement> */
    #[Computed]
    public function supplements(): Collection
    {
        return $this->owner()->supplements()->orderBy('name')->orderBy('id')->get();
    }

    #[Computed]
    public function clock(): CarbonImmutable
    {
        return now()->toImmutable();
    }

    #[Computed]
    public function today(): CarbonImmutable
    {
        $date = $this->owner()->preferences->localDate($this->clock)->toDateString();
        foreach ($this->supplements as $product) {
            $date = max($date, $product->localDate($this->clock)->toDateString());
        }

        return MeasurementAnalytics::civilDate($date);
    }

    /** @return Collection<int, Supplement> */
    protected function selectedSupplements(string $id): Collection
    {
        return $id === '' ? $this->supplements : $this->supplements->filter(fn (Supplement $product): bool => (string) $product->id === $id);
    }

    /** @return list<mixed> */
    protected function supplementRules(): array
    {
        return ['nullable', 'string', Rule::in($this->supplements->modelKeys())];
    }

    /** @return list<string> */
    protected function dateRules(): array
    {
        return ['bail', 'string', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:'.$this->today->toDateString()];
    }

    protected function validRange(string $start, string $end, string $field): bool
    {
        if ($end < $start) {
            $this->addError($field, __('The end date must be on or after the start date.'));

            return false;
        }
        if (MeasurementAnalytics::days($this->civilPeriod($start, $end)) > MeasurementAnalytics::MAX_DAYS) {
            $this->addError($field, __('Choose a date range of 366 days or fewer.'));

            return false;
        }

        return true;
    }

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    protected function civilPeriod(string $start, string $end): array
    {
        return ['start' => MeasurementAnalytics::civilDate($start), 'end' => MeasurementAnalytics::civilDate($end)];
    }

    protected function owner(): User
    {
        Gate::authorize('viewAny', Supplement::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
}
