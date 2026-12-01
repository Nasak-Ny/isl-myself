<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserPreferenceFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['timezone', 'measurement_system', 'time_format'])]
class UserPreference extends Model
{
    /** @use HasFactory<UserPreferenceFactory> */
    use HasFactory;

    public const MEASUREMENT_SYSTEMS = ['metric', 'imperial'];

    public const TIME_FORMATS = ['12h', '24h'];

    protected $attributes = [
        'timezone' => 'Asia/Phnom_Penh',
        'measurement_system' => 'metric',
        'time_format' => '12h',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function localDate(?DateTimeInterface $instant = null): CarbonImmutable
    {
        return ($instant === null ? CarbonImmutable::now() : CarbonImmutable::instance($instant))
            ->setTimezone($this->timezone)
            ->startOfDay();
    }
}
