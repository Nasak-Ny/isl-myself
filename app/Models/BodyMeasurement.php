<?php

namespace App\Models;

use App\Support\FitnessMeasurementUnits;
use Carbon\CarbonImmutable;
use Database\Factories\BodyMeasurementFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * @property CarbonImmutable $measurement_date
 * @property string|null $weight_kg
 */
#[Fillable([
    'weight_kg', 'waist_cm', 'body_fat_percentage', 'neck_cm', 'chest_cm', 'hip_cm',
    'left_upper_arm_cm', 'right_upper_arm_cm', 'left_thigh_cm', 'right_thigh_cm',
    'left_calf_cm', 'right_calf_cm', 'notes',
])]
class BodyMeasurement extends Model
{
    /** @use HasFactory<BodyMeasurementFactory> */
    use HasFactory;

    public const EARLIEST_DATE = '1000-01-01';

    public const SUMMARY_FIELDS = ['weight_kg', 'waist_cm', 'body_fat_percentage'];

    public const GROUPS = [
        'primary' => ['weight_kg' => 'Body weight', 'waist_cm' => 'Waist circumference'],
        'composition' => ['body_fat_percentage' => 'Reported body fat'],
        'upper' => [
            'neck_cm' => 'Neck circumference',
            'chest_cm' => 'Chest circumference',
            'left_upper_arm_cm' => 'Left upper arm circumference',
            'right_upper_arm_cm' => 'Right upper arm circumference',
        ],
        'lower' => [
            'hip_cm' => 'Hip circumference',
            'left_thigh_cm' => 'Left thigh circumference',
            'right_thigh_cm' => 'Right thigh circumference',
            'left_calf_cm' => 'Left calf circumference',
            'right_calf_cm' => 'Right calf circumference',
        ],
    ];

    /** @return list<string> */
    public static function dateRules(string $presence = 'required'): array
    {
        return ['bail', $presence, 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST_DATE];
    }

    /** @return list<string> */
    public static function valueRules(string $field, string $system): array
    {
        $precision = $system === 'imperial' && $field !== 'body_fat_percentage' ? 3 : 2;

        return ['bail', 'nullable', 'numeric', 'decimal:0,'.$precision];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'measurement_date' => 'immutable_date:Y-m-d']
            + array_fill_keys(array_keys(self::labels()), 'decimal:2');
    }

    protected function setMeasurementDateAttribute(DateTimeInterface|string $date): void
    {
        $this->attributes['measurement_date'] = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<BodyMeasurement> $query */
    #[Scope]
    protected function onDate(Builder $query, string $date): void
    {
        $query->where('measurement_date', $date);
    }

    /** @param Builder<BodyMeasurement> $query */
    #[Scope]
    protected function recent(Builder $query): void
    {
        $query->latest('measurement_date');
    }

    /**
     * @param  non-empty-list<string>  $fields
     * @return array<string, array{value: string, date: CarbonImmutable}|null>
     */
    public static function latestValuesFor(User $user, array $fields): array
    {
        $scoped = $user->bodyMeasurements()->getQuery();
        $dateQueries = [];
        foreach ($fields as $field) {
            if (! isset(self::labels()[$field])) {
                throw new InvalidArgumentException('Unsupported measurement field.');
            }

            $dateQueries[$field] = (clone $scoped)->select('measurement_date')->whereNotNull($field)->recent()->limit(1);
        }

        $dates = (array) DB::query()->select($dateQueries)->first();
        $records = $user->bodyMeasurements()->whereIn('measurement_date', array_filter($dates))
            ->get(['measurement_date', ...$fields])->keyBy(fn (self $record): string => $record->measurement_date->toDateString());

        $readings = [];
        foreach ($fields as $field) {
            $date = $dates[$field] ?? null;
            $record = is_string($date) ? $records->get($date) : null;
            $value = $record?->getAttribute($field);
            $readings[$field] = $record !== null && is_string($value) ? ['value' => $value, 'date' => $record->measurement_date] : null;
        }

        return $readings;
    }

    public static function quantity(string $field): string
    {
        return match ($field) {
            'weight_kg' => 'weight',
            'body_fat_percentage' => 'percentage',
            default => 'circumference',
        };
    }

    /** @return array{string, string} */
    public static function bounds(string $field): array
    {
        return match ($field) {
            'weight_kg' => FitnessMeasurementUnits::WEIGHT_BOUNDS,
            'waist_cm' => FitnessMeasurementUnits::WAIST_BOUNDS,
            'body_fat_percentage' => ['0.01', '100'],
            default => ['1', '300'],
        };
    }

    public function snapshot(): string
    {
        return hash('sha256', serialize($this->getRawOriginal()));
    }
}
