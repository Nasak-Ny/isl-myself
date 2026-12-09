<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 */
#[Fillable(['frequency', 'paused', 'starts_at', 'ends_at'])]
class GoalScheduleWindow extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['paused' => 'boolean', 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Goal, $this> */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    /** @param Builder<GoalScheduleWindow> $query */
    #[Scope]
    protected function effectiveAt(Builder $query, CarbonImmutable $instant): void
    {
        $query->remainingAt($instant)->where('starts_at', '<=', $instant);
    }

    /** @param Builder<GoalScheduleWindow> $query */
    #[Scope]
    protected function remainingAt(Builder $query, CarbonImmutable $instant): void
    {
        $query->where(fn (Builder $ends) => $ends->whereNull('ends_at')->orWhere('ends_at', '>', $instant));
    }
}
