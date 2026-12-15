<?php

namespace App\Models;

use App\Support\HabitCalendar;
use Carbon\CarbonImmutable;
use Database\Factories\HabitFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property CarbonImmutable|null $archived_at
 */
class Habit extends Model
{
    /** @use HasFactory<HabitFactory> */
    use HasFactory;

    public const STATUSES = ['active' => 'Active', 'paused' => 'Paused', 'archived' => 'Archived'];

    public const NAME_LIMIT = 120;

    public const CATEGORY_LIMIT = 60;

    public const DESCRIPTION_LIMIT = 2000;

    protected $attributes = ['status' => 'active', 'revision' => 0];

    protected $hidden = ['creation_token', 'revision'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['revision' => 'integer', 'archived_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<HabitScheduleWindow, $this> */
    public function scheduleWindows(): HasMany
    {
        return $this->hasMany(HabitScheduleWindow::class);
    }

    /** @return HasOne<HabitScheduleWindow, $this> */
    public function lastStartedSchedule(): HasOne
    {
        return $this->scheduleWindows()->one()->ofMany(
            ['starts_at' => 'max', 'id' => 'max'],
            fn (Builder $windows) => $windows->where('starts_at', '<=', HabitCalendar::now()),
        );
    }

    /** @return HasMany<HabitCompletion, $this> */
    public function completions(): HasMany
    {
        return $this->hasMany(HabitCompletion::class);
    }

    /** @return list<string> */
    public function transitions(): array
    {
        return match ($this->status) {
            'active' => ['paused', 'archived'],
            'paused' => ['active', 'archived'],
            'archived' => ['active'],
        };
    }
}
