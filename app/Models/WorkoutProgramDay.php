<?php

namespace App\Models;

use Database\Factories\WorkoutProgramDayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'weekday', 'notes'])]
class WorkoutProgramDay extends Model
{
    /** @use HasFactory<WorkoutProgramDayFactory> */
    use HasFactory;

    public const MAX_EXERCISES = 30;

    public const WEEKDAYS = [
        1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday',
        5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['workout_program_id' => 'integer', 'weekday' => 'integer', 'position' => 'integer'];
    }

    /** @return BelongsTo<WorkoutProgram, $this> */
    public function workoutProgram(): BelongsTo
    {
        return $this->belongsTo(WorkoutProgram::class);
    }

    /** @return HasMany<WorkoutProgramExercise, $this> */
    public function exercises(): HasMany
    {
        return $this->hasMany(WorkoutProgramExercise::class)->orderBy('position');
    }
}
