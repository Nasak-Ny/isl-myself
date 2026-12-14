<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\HabitScheduleWindowFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property list<int>|null $weekdays
 *
 * @phpstan-type Schedule array{mode: string, weekdays: list<int>|null, weekly_target: int|null}
 */
class HabitScheduleWindow extends Model
{
    /** @use HasFactory<HabitScheduleWindowFactory> */
    use HasFactory;

    public const MODES = ['daily' => 'Daily', 'weekdays' => 'Selected weekdays', 'weekly_target' => 'Weekly target'];

    public const WEEKDAYS = [
        1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday',
    ];

    public $timestamps = false;

    protected $attributes = ['paused' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'weekdays' => 'array', 'weekly_target' => 'integer', 'paused' => 'boolean',
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Habit, $this> */
    public function habit(): BelongsTo
    {
        return $this->belongsTo(Habit::class);
    }

    /** @return Schedule */
    public function settings(): array
    {
        return ['mode' => $this->mode, 'weekdays' => $this->weekdays, 'weekly_target' => $this->weekly_target];
    }

    /** @param Builder<HabitScheduleWindow> $query */
    #[Scope]
    protected function unendedAt(Builder $query, CarbonImmutable $instant): void
    {
        $query->where(fn (Builder $ends) => $ends->whereNull('ends_at')->orWhere('ends_at', '>', $instant));
    }

    /** @param Builder<HabitScheduleWindow> $query */
    #[Scope]
    protected function effectiveAt(Builder $query, CarbonImmutable $instant): void
    {
        $query->unendedAt($instant)->where('starts_at', '<=', $instant);
    }
}
