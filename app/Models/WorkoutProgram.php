<?php

namespace App\Models;

use Database\Factories\WorkoutProgramFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['name', 'description'])]
class WorkoutProgram extends Model
{
    /** @use HasFactory<WorkoutProgramFactory> */
    use HasFactory;

    public const MAX_DAYS = 14;

    protected $attributes = ['revision' => 0];

    protected $hidden = ['creation_token'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'revision' => 'integer', 'archived_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<WorkoutProgramDay, $this> */
    public function days(): HasMany
    {
        return $this->hasMany(WorkoutProgramDay::class)->orderBy('position');
    }

    /** @return HasManyThrough<WorkoutProgramExercise, WorkoutProgramDay, $this> */
    public function exerciseEntries(): HasManyThrough
    {
        return $this->hasManyThrough(WorkoutProgramExercise::class, WorkoutProgramDay::class);
    }
}
