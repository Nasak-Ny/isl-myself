<?php

namespace App\Models;

use Database\Factories\FitnessProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string|null $height_cm
 * @property string|null $training_experience
 * @property string|null $activity_level
 * @property string|null $training_environment
 */
#[Fillable(['height_cm', 'training_experience', 'activity_level', 'training_environment'])]
class FitnessProfile extends Model
{
    /** @use HasFactory<FitnessProfileFactory> */
    use HasFactory;

    public const TRAINING_EXPERIENCES = [
        'beginner' => 'Beginner (learning the basics)',
        'intermediate' => 'Intermediate (training independently)',
        'advanced' => 'Advanced (experienced with structured training)',
    ];

    public const ACTIVITY_LEVELS = [
        'sedentary' => 'Sedentary',
        'lightly_active' => 'Lightly active',
        'moderately_active' => 'Moderately active',
        'very_active' => 'Very active',
        'extremely_active' => 'Extremely active',
    ];

    public const TRAINING_ENVIRONMENTS = [
        'gym' => 'Gym',
        'home' => 'At home',
        'outdoor' => 'Outdoors',
        'mixed' => 'Multiple settings',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'height_cm' => 'decimal:2',
            'training_experience' => 'string',
            'activity_level' => 'string',
            'training_environment' => 'string',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasDetails(): bool
    {
        return $this->height_cm !== null
            || $this->training_experience !== null
            || $this->activity_level !== null
            || $this->training_environment !== null;
    }
}
