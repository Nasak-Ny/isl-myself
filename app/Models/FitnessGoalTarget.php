<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\FitnessGoalTargetFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable $effective_from
 * @property string $target_value
 * @property string|null $target_upper_value
 */
#[Fillable(['comparison', 'target_value', 'target_upper_value', 'effective_from'])]
class FitnessGoalTarget extends Model
{
    /** @use HasFactory<FitnessGoalTargetFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    public const COMPARISONS = [
        'at_least' => 'At least',
        'at_most' => 'At most',
        'range' => 'Between',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'target_value' => 'decimal:2',
            'target_upper_value' => 'decimal:2',
            'effective_from' => 'immutable_date:Y-m-d',
        ];
    }

    /** @return Attribute<never, DateTimeInterface|string> */
    protected function effectiveFrom(): Attribute
    {
        return Attribute::set(fn (DateTimeInterface|string $date): string => $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date);
    }

    /** @return BelongsTo<Goal, $this> */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    /** @param Builder<FitnessGoalTarget> $query */
    #[Scope]
    protected function effectiveOn(Builder $query, string $date): void
    {
        $query->where('effective_from', '<=', $date)->latest('effective_from')->latest('id');
    }
}
