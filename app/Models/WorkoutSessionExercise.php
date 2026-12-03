<?php

namespace App\Models;

use Database\Factories\WorkoutSessionExerciseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property string|null $planned_load_kg */
#[Fillable(['notes', 'rest_seconds'])]
class WorkoutSessionExercise extends Model
{
    /** @use HasFactory<WorkoutSessionExerciseFactory> */
    use HasFactory;

    public const MAX_SETS = 30;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'workout_session_id' => 'integer', 'exercise_id' => 'integer', 'workout_program_exercise_id' => 'integer',
            'position' => 'integer', 'planned_sets' => 'integer', 'planned_reps_min' => 'integer', 'planned_reps_max' => 'integer',
            'planned_duration_seconds' => 'integer', 'planned_load_kg' => 'decimal:2', 'rest_seconds' => 'integer',
        ];
    }

    /** @return BelongsTo<WorkoutSession, $this> */
    public function workoutSession(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class);
    }

    /** @return BelongsTo<Exercise, $this> */
    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    /** @return BelongsTo<WorkoutProgramExercise, $this> */
    public function workoutProgramExercise(): BelongsTo
    {
        return $this->belongsTo(WorkoutProgramExercise::class);
    }

    /** @return HasMany<WorkoutSet, $this> */
    public function sets(): HasMany
    {
        return $this->hasMany(WorkoutSet::class)->orderBy('position');
    }

    public function displayName(string $locale): string
    {
        return $locale === 'km' && filled($this->exercise_name_km) ? $this->exercise_name_km : $this->exercise_name;
    }
}
