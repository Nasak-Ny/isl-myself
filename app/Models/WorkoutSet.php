<?php

namespace App\Models;

use Database\Factories\WorkoutSetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property string|null $load_kg */
#[Fillable(['notes'])]
class WorkoutSet extends Model
{
    /** @use HasFactory<WorkoutSetFactory> */
    use HasFactory;

    protected $attributes = ['status' => 'pending', 'set_type' => 'working'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'workout_session_exercise_id' => 'integer', 'position' => 'integer',
            'load_kg' => 'decimal:2', 'reps' => 'integer', 'duration_seconds' => 'integer',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<WorkoutSessionExercise, $this> */
    public function workoutSessionExercise(): BelongsTo
    {
        return $this->belongsTo(WorkoutSessionExercise::class);
    }
}
