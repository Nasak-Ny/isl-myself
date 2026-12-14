<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\HabitCompletionFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonImmutable $local_date */
class HabitCompletion extends Model
{
    /** @use HasFactory<HabitCompletionFactory> */
    use HasFactory;

    protected $attributes = ['revision' => 0];

    protected $hidden = ['revision'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['local_date' => 'immutable_date:Y-m-d', 'completed_at' => 'immutable_datetime', 'revision' => 'integer'];
    }

    /** @return Attribute<never, DateTimeInterface|string> */
    protected function localDate(): Attribute
    {
        return Attribute::set(fn (DateTimeInterface|string $date): string => $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date);
    }

    /** @return BelongsTo<Habit, $this> */
    public function habit(): BelongsTo
    {
        return $this->belongsTo(Habit::class);
    }
}
