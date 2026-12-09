<?php

namespace App\Models;

use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Database\Factories\GoalFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $target_date
 */
#[Fillable(['title', 'notes', 'target_date'])]
class Goal extends Model
{
    /** @use HasFactory<GoalFactory> */
    use HasFactory;

    public const KINDS = [
        'body_weight' => 'Body weight',
        'waist_circumference' => 'Waist circumference',
        'custom' => 'Custom goal',
    ];

    public const STATUSES = [
        'active' => 'Active',
        'paused' => 'Paused',
        'completed' => 'Completed',
        'archived' => 'Archived',
    ];

    public const EARLIEST_DATE = '1000-01-01';

    /** @return list<string> */
    public static function titleRules(): array
    {
        return ['required', 'string', 'max:120'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'start_date' => 'immutable_date:Y-m-d',
            'target_date' => 'immutable_date:Y-m-d',
            'completed_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /** @return Attribute<never, DateTimeInterface|string> */
    protected function startDate(): Attribute
    {
        return Attribute::set(fn (DateTimeInterface|string $date): string => $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date);
    }

    /** @return Attribute<never, DateTimeInterface|string|null> */
    protected function targetDate(): Attribute
    {
        return Attribute::set(fn (DateTimeInterface|string|null $date): ?string => $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<FitnessPhase, $this> */
    public function fitnessPhases(): BelongsToMany
    {
        return $this->belongsToMany(FitnessPhase::class);
    }

    /** @return HasMany<FitnessGoalTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(FitnessGoalTarget::class);
    }

    /** @return HasMany<GoalScheduleWindow, $this> */
    public function scheduleWindows(): HasMany
    {
        return $this->hasMany(GoalScheduleWindow::class);
    }

    /** @return HasMany<GoalPeriodCompletion, $this> */
    public function periodCompletions(): HasMany
    {
        return $this->hasMany(GoalPeriodCompletion::class);
    }

    /** @return BelongsTo<FitnessGoalTarget, $this> */
    public function effectiveTarget(): BelongsTo
    {
        return $this->belongsTo(FitnessGoalTarget::class, 'effective_target_id');
    }

    /** @param Builder<Goal> $query */
    #[Scope]
    protected function fitness(Builder $query): void
    {
        $query->where('domain_key', FeatureRegistry::HEALTH_FITNESS);
    }

    /** @param Builder<Goal> $query */
    #[Scope]
    protected function withTargetOn(Builder $query, string $date): void
    {
        $query->addSelect([
            'effective_target_id' => FitnessGoalTarget::select('id')
                ->whereColumn('goal_id', 'goals.id')->effectiveOn($date)->limit(1),
        ])->with('effectiveTarget');
    }

    public function targetOn(string $date): ?FitnessGoalTarget
    {
        return $this->targets()->effectiveOn($date)->first();
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['active', 'paused'], true);
    }

    /** @return list<string> */
    public function allowedTransitions(): array
    {
        return match ($this->status) {
            'active' => $this->recurrence_timezone === null ? ['paused', 'completed', 'archived'] : ['paused', 'archived'],
            'paused' => $this->recurrence_timezone === null ? ['active', 'completed', 'archived'] : ['active', 'archived'],
            'completed' => ['archived'],
            default => [],
        };
    }
}
