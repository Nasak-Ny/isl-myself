<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RecoveryEntryFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonImmutable $recovery_date */
class RecoveryEntry extends Model
{
    /** @use HasFactory<RecoveryEntryFactory> */
    use HasFactory;

    public const EARLIEST_DATE = '1000-01-01';

    public const NOTES_LIMIT = 2000;

    public const RATINGS = [
        'sleep_quality' => ['label' => 'Sleep quality', 'levels' => [
            1 => 'Very poor', 2 => 'Poor', 3 => 'Fair', 4 => 'Good', 5 => 'Very good',
        ]],
        'energy' => ['label' => 'Energy', 'levels' => [
            1 => 'Very low', 2 => 'Low', 3 => 'Moderate', 4 => 'High', 5 => 'Very high',
        ]],
        'muscle_soreness' => ['label' => 'Muscle soreness', 'levels' => [
            1 => 'None', 2 => 'Mild', 3 => 'Moderate', 4 => 'High', 5 => 'Very high',
        ]],
    ];

    protected $attributes = ['revision' => 0];

    protected $hidden = ['revision'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'recovery_date' => 'immutable_date:Y-m-d', 'sleep_duration_seconds' => 'integer',
            'sleep_quality' => 'integer', 'energy' => 'integer', 'muscle_soreness' => 'integer', 'revision' => 'integer',
        ];
    }

    /** @return Attribute<never, DateTimeInterface|string> */
    protected function recoveryDate(): Attribute
    {
        return Attribute::set(fn (DateTimeInterface|string $date): string => $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
