<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\CardioActivityFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonImmutable $activity_date */
class CardioActivity extends Model
{
    /** @use HasFactory<CardioActivityFactory> */
    use HasFactory;

    public const EARLIEST_DATE = '1000-01-01';

    public const TYPES = [
        'running' => 'Running',
        'walking' => 'Walking',
        'cycling' => 'Cycling',
        'skipping_rope' => 'Skipping rope',
        'boxing' => 'Boxing',
        'other' => 'Other',
    ];

    protected $attributes = ['revision' => 0];

    protected $hidden = ['creation_token', 'revision'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'activity_date' => 'immutable_date:Y-m-d', 'duration_seconds' => 'integer',
            'distance_metres' => 'integer', 'activity_count' => 'integer', 'intensity' => 'integer', 'revision' => 'integer',
        ];
    }

    protected function setActivityDateAttribute(DateTimeInterface|string $date): void
    {
        $this->attributes['activity_date'] = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function allowsDistance(string $type): bool
    {
        return in_array($type, ['running', 'walking', 'cycling', 'other'], true);
    }

    public static function countLabel(string $type): ?string
    {
        return match ($type) {
            'skipping_rope' => 'Jump count',
            'boxing' => 'Round count',
            default => null,
        };
    }
}
