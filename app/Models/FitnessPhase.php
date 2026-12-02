<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\FitnessPhaseFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 */
#[Fillable(['type', 'title', 'notes'])]
class FitnessPhase extends Model
{
    /** @use HasFactory<FitnessPhaseFactory> */
    use HasFactory;

    public const EARLIEST_DATE = '1000-01-01';

    public const TYPES = [
        'muscle_gain' => ['label' => 'Muscle gain (Bulking)', 'description' => 'Focus on building muscle.'],
        'fat_loss' => ['label' => 'Fat loss (Cutting)', 'description' => 'Focus on reducing body fat.'],
        'recomposition' => ['label' => 'Body recomposition', 'description' => 'Focus on building muscle and reducing body fat.'],
        'maintenance' => ['label' => 'Maintenance', 'description' => 'Maintain your current fitness routine or results.'],
        'strength' => ['label' => 'Strength development', 'description' => 'Focus on improving strength.'],
        'general_fitness' => ['label' => 'General fitness', 'description' => 'Focus on overall fitness.'],
        'custom' => ['label' => 'Custom', 'description' => 'Choose an objective of your own.'],
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'start_date' => 'immutable_date:Y-m-d',
            'end_date' => 'immutable_date:Y-m-d',
            'ended_at' => 'immutable_datetime',
        ];
    }

    protected function setStartDateAttribute(DateTimeInterface|string $date): void
    {
        $this->attributes['start_date'] = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;
    }

    protected function setEndDateAttribute(DateTimeInterface|string|null $date): void
    {
        $this->attributes['end_date'] = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Goal, $this> */
    public function goals(): BelongsToMany
    {
        return $this->belongsToMany(Goal::class);
    }

    /** @param Builder<FitnessPhase> $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('end_date');
    }

    /** @param Builder<FitnessPhase> $query */
    #[Scope]
    protected function coveringDate(Builder $query, string $date): void
    {
        $query->where('start_date', '<=', $date)
            ->where(fn (Builder $interval) => $interval->whereNull('end_date')->orWhere('end_date', '>', $date));
    }

    public function isActive(): bool
    {
        return $this->end_date === null;
    }

    public function calendarDays(string $localDate): int
    {
        $start = CarbonImmutable::parse($this->start_date->toDateString(), 'UTC');
        $end = CarbonImmutable::parse($this->end_date?->toDateString() ?? $localDate, 'UTC');

        return max(0, (int) $start->diffInDays($end));
    }
}
