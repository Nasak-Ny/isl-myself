<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Factories\SupplementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $schedule_status_on
 * @property string $default_amount
 */
class Supplement extends Model
{
    /** @use HasFactory<SupplementFactory> */
    use HasFactory;

    public const UNITS = [
        'g' => 'Gram (g)', 'mg' => 'Milligram (mg)', 'mcg' => 'Microgram (mcg)', 'ml' => 'Milliliter (ml)',
        'scoop' => 'Scoop', 'capsule' => 'Capsule', 'tablet' => 'Tablet',
    ];

    public const NAME_LIMIT = 120;

    public const AMOUNT_RULES = ['bail', 'required', 'decimal:0,3', 'between:0.001,9999999.999'];

    public const CORRECTION_DAYS = 30;

    protected $attributes = ['unit_locked' => false, 'schedule_paused' => false, 'revision' => 0];

    protected $hidden = ['creation_token', 'revision'];

    protected function casts(): array
    {
        return [
            'default_amount' => 'decimal:3', 'unit_locked' => 'boolean', 'schedule_paused' => 'boolean',
            'schedule_status_on' => 'immutable_date:Y-m-d', 'archived_at' => 'immutable_datetime', 'revision' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<SupplementScheduleWindow, $this> */
    public function scheduleWindows(): HasMany
    {
        return $this->hasMany(SupplementScheduleWindow::class);
    }

    /** @return HasMany<SupplementIntake, $this> */
    public function intakes(): HasMany
    {
        return $this->hasMany(SupplementIntake::class);
    }

    public static function formatAmount(string $amount): string
    {
        return (string) BigDecimal::of($amount)->strippedOfTrailingZeros();
    }

    public static function quantityLabel(string $amount, string $unit): string
    {
        return self::formatAmount($amount).' '.self::unitLabel($unit);
    }

    public static function unitLabel(string $unit): string
    {
        return match ($unit) {
            'scoop', 'capsule', 'tablet' => __($unit),
            default => $unit,
        };
    }

    public function localDate(?CarbonImmutable $instant = null): CarbonImmutable
    {
        return ($instant ?? CarbonImmutable::now())->setTimezone($this->timezone)->startOfDay();
    }

    public static function allowsCorrectionDate(string $date, CarbonImmutable $today): bool
    {
        return $date >= $today->subDays(self::CORRECTION_DAYS - 1)->toDateString() && $date <= $today->toDateString();
    }

    public function schedulePausedOn(CarbonImmutable $day): bool
    {
        return $this->schedule_status_on !== null && $this->schedule_status_on->toDateString() > $day->toDateString()
            ? ! $this->schedule_paused : $this->schedule_paused;
    }
}
