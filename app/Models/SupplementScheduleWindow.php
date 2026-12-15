<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SupplementScheduleWindowFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property list<int>|null $weekdays
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property string $amount
 *
 * @phpstan-type PlanSlot array{slot_key: string, label: string, weekdays: list<int>|null, amount: string, supplement_name: string, unit: string, paused: bool}
 */
class SupplementScheduleWindow extends Model
{
    /** @use HasFactory<SupplementScheduleWindowFactory> */
    use HasFactory;

    public const WEEKDAYS = [
        1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday',
    ];

    public const LIMIT = 12;

    public const LABEL_LIMIT = 80;

    public $timestamps = false;

    protected $attributes = ['paused' => false];

    protected $hidden = ['archive_revision'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:3', 'weekdays' => 'array', 'paused' => 'boolean',
            'starts_on' => 'immutable_date:Y-m-d', 'ends_on' => 'immutable_date:Y-m-d', 'archive_revision' => 'integer',
        ];
    }

    /** @return BelongsTo<Supplement, $this> */
    public function supplement(): BelongsTo
    {
        return $this->belongsTo(Supplement::class);
    }

    /** @param Builder<SupplementScheduleWindow> $query */
    #[Scope]
    protected function effectiveOn(Builder $query, string $date): void
    {
        $query->where('starts_on', '<=', $date)->where(fn (Builder $windows) => $windows->whereNull('ends_on')->orWhere('ends_on', '>', $date));
    }

    public function isEligibleOn(CarbonImmutable $day): bool
    {
        $date = $day->toDateString();

        return ! $this->paused
            && $this->starts_on->toDateString() <= $date
            && ($this->ends_on === null || $this->ends_on->toDateString() > $date)
            && ($this->weekdays === null || in_array($day->dayOfWeekIso, $this->weekdays, true));
    }

    /** @return PlanSlot */
    public function snapshot(): array
    {
        return [
            'slot_key' => $this->slot_key, 'label' => $this->label, 'weekdays' => $this->weekdays, 'amount' => $this->amount,
            'supplement_name' => $this->supplement_name, 'unit' => $this->unit, 'paused' => $this->paused,
        ];
    }
}
