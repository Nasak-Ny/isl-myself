<?php

namespace App\Models;

use Database\Factories\WorkoutProgramExerciseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property string|null $planned_load_kg */
#[Fillable(['planned_sets', 'planned_reps_min', 'planned_reps_max', 'planned_duration_seconds', 'planned_load_kg', 'rest_seconds', 'notes'])]
class WorkoutProgramExercise extends Model
{
    /** @use HasFactory<WorkoutProgramExerciseFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'workout_program_day_id' => 'integer', 'exercise_id' => 'integer', 'position' => 'integer',
            'planned_sets' => 'integer', 'planned_reps_min' => 'integer', 'planned_reps_max' => 'integer',
            'planned_duration_seconds' => 'integer', 'planned_load_kg' => 'decimal:2', 'rest_seconds' => 'integer',
        ];
    }

    /** @return BelongsTo<WorkoutProgramDay, $this> */
    public function workoutProgramDay(): BelongsTo
    {
        return $this->belongsTo(WorkoutProgramDay::class);
    }

    /** @return BelongsTo<Exercise, $this> */
    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    /** @return array{tracking_mode: string, load_convention: ?string, equipment_type: string} */
    public function recordingConfiguration(): array
    {
        return [
            'tracking_mode' => $this->tracking_mode,
            'load_convention' => $this->load_convention,
            'equipment_type' => $this->equipment_type,
        ];
    }
}
