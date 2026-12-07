<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\WorkoutSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property-read CarbonImmutable $workout_date
 * @property-read CarbonImmutable $started_at
 * @property-read CarbonImmutable|null $completed_at
 * @property-read CarbonImmutable|null $cancelled_at
 * @property-read CarbonImmutable|null $rest_ends_at
 */
#[Fillable(['name', 'notes'])]
class WorkoutSession extends Model
{
    /** @use HasFactory<WorkoutSessionFactory> */
    use HasFactory;

    public const MAX_EXERCISES = 30;

    protected $attributes = ['status' => 'active', 'revision' => 0];

    protected $hidden = ['creation_token', 'active_slot'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'workout_program_id' => 'integer', 'workout_program_day_id' => 'integer',
            'revision' => 'integer', 'workout_date' => 'immutable_date', 'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime', 'rest_ends_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<WorkoutProgram, $this> */
    public function workoutProgram(): BelongsTo
    {
        return $this->belongsTo(WorkoutProgram::class);
    }

    /** @return BelongsTo<WorkoutProgramDay, $this> */
    public function workoutProgramDay(): BelongsTo
    {
        return $this->belongsTo(WorkoutProgramDay::class);
    }

    /** @return HasMany<WorkoutSessionExercise, $this> */
    public function exercises(): HasMany
    {
        return $this->hasMany(WorkoutSessionExercise::class)->orderBy('position');
    }

    /** @return HasManyThrough<WorkoutSet, WorkoutSessionExercise, $this> */
    public function sets(): HasManyThrough
    {
        return $this->hasManyThrough(WorkoutSet::class, WorkoutSessionExercise::class);
    }

    /** @param Builder<WorkoutSession> $query */
    #[Scope]
    protected function withWorkingSetCount(Builder $query): void
    {
        $query->withCount(['sets as working_sets' => fn ($sets) => $sets->where('workout_sets.status', 'completed')
            ->where('workout_sets.set_type', 'working')]);
    }

    public function elapsedSeconds(): int
    {
        $end = $this->completed_at ?? $this->cancelled_at ?? now();

        return max(0, $end->getTimestamp() - $this->started_at->getTimestamp());
    }

    public function elapsedLabel(): string
    {
        return self::durationLabel($this->elapsedSeconds());
    }

    public static function durationLabel(int $seconds): string
    {
        return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
    }
}
