<?php

namespace App\Support;

use App\Models\BodyMeasurement;
use App\Models\FitnessPhase;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * @phpstan-type Period array{start: CarbonImmutable, end: CarbonImmutable}
 * @phpstan-type Reading array{date: CarbonImmutable, value: string}
 * @phpstan-type Statistics array{count: int, first: Reading, latest: Reading, change: ?BigDecimal, relative: ?BigDecimal, min: string, max: string, mean: BigRational}
 */
final class MeasurementAnalytics
{
    public const MAX_DAYS = 366;

    public const PRESETS = [
        '7' => 'Last 7 days', '14' => 'Last 14 days', '30' => 'Last 30 days',
        '90' => 'Last 90 days', '365' => 'Last 365 days', 'custom' => 'Custom date range',
    ];

    public static function civilDate(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, 'UTC')->startOfDay();
    }

    /** @return Period */
    public static function preset(CarbonImmutable $today, int $days): array
    {
        $end = self::civilDate($today->toDateString());

        return ['start' => $end->subDays($days - 1), 'end' => $end];
    }

    /** @param Period $period */
    public static function days(array $period): int
    {
        return (int) $period['start']->diffInDays($period['end']) + 1;
    }

    /** @return Period|null */
    public static function phaseBounds(FitnessPhase $phase, CarbonImmutable $today): ?array
    {
        $start = self::civilDate($phase->start_date->toDateString());
        $end = $phase->end_date === null
            ? self::civilDate($today->toDateString())
            : self::civilDate($phase->end_date->toDateString())->subDay();

        return $end < $start ? null : ['start' => $start, 'end' => $end];
    }

    /**
     * @param  Period  $period
     * @param  Period|null  $bounds
     * @return Period|null
     */
    public static function intersect(array $period, ?array $bounds): ?array
    {
        if ($bounds === null) {
            return null;
        }

        $start = max($period['start'], $bounds['start']);
        $end = min($period['end'], $bounds['end']);

        return $start <= $end ? ['start' => $start, 'end' => $end] : null;
    }

    /**
     * @param  Period|null  $period
     * @return list<Reading>
     */
    public static function readings(User $user, string $field, ?array $period): array
    {
        return $period === null ? [] : self::readingsForFields($user, [$field], $period)[$field];
    }

    /**
     * @param  non-empty-list<string>  $fields
     * @param  Period  $period
     * @return array<string, list<Reading>>
     */
    public static function readingsForFields(User $user, array $fields, array $period): array
    {
        if (array_diff($fields, array_keys(BodyMeasurement::labels())) !== [] || self::days($period) < 1 || self::days($period) > self::MAX_DAYS) {
            throw new InvalidArgumentException('Expected a supported measurement and a bounded period.');
        }

        $records = $user->bodyMeasurements()
            ->whereBetween('measurement_date', [$period['start']->toDateString(), $period['end']->toDateString()])
            ->where(function (Builder $query) use ($fields): void {
                foreach ($fields as $field) {
                    $query->orWhereNotNull($field);
                }
            })
            ->orderBy('measurement_date')->get(['measurement_date', ...$fields]);

        $readings = array_fill_keys($fields, []);
        foreach ($records as $record) {
            $date = self::civilDate($record->measurement_date->toDateString());
            foreach ($fields as $field) {
                $value = $record->getAttribute($field);
                if (is_string($value)) {
                    $readings[$field][] = ['date' => $date, 'value' => $value];
                }
            }
        }

        return $readings;
    }

    /**
     * @param  list<Reading>  $readings  Chronological, non-null readings.
     * @return Statistics|null
     */
    public static function statistics(array $readings, string $field): ?array
    {
        $count = count($readings);
        if ($count === 0) {
            return null;
        }

        $first = $readings[0];
        $latest = $readings[$count - 1];
        $values = array_map(fn (array $reading): BigDecimal => BigDecimal::of($reading['value']), $readings);
        $sum = array_reduce($values, fn (BigDecimal $total, BigDecimal $value): BigDecimal => $total->plus($value), BigDecimal::zero());
        $change = $count > 1 ? $values[$count - 1]->minus($values[0]) : null;
        $relative = $change !== null && $field !== 'body_fat_percentage' && $values[0]->isPositive()
            ? $change->multipliedBy(100)->dividedBy($values[0], 2, RoundingMode::HalfUp)
            : null;

        return [
            'count' => $count, 'first' => $first, 'latest' => $latest, 'change' => $change, 'relative' => $relative,
            'min' => (string) BigDecimal::min(...$values), 'max' => (string) BigDecimal::max(...$values),
            'mean' => $sum->toBigRational()->dividedBy($count),
        ];
    }

    public static function display(string $value, string $field, string $units): string
    {
        return FitnessMeasurementUnits::forDisplay($value, BodyMeasurement::quantity($field), $units, BodyMeasurement::bounds($field));
    }

    public static function labelValue(string $value, string $field, string $units): string
    {
        return __(':value :unit', ['value' => self::display($value, $field, $units), 'unit' => __(self::unit($field, $units))]);
    }

    public static function unit(string $field, string $units): string
    {
        return FitnessMeasurementUnits::unit(BodyMeasurement::quantity($field), $units);
    }

    public static function labelCalculated(BigDecimal|BigRational $value, string $field, string $units, bool $difference = false): string
    {
        return __(':value :unit', [
            'value' => self::signed(FitnessMeasurementUnits::displayCalculated($value, BodyMeasurement::quantity($field), $units), $difference),
            'unit' => $field === 'body_fat_percentage' && $difference ? __('percentage points') : __(self::unit($field, $units)),
        ]);
    }

    public static function signed(string $value, bool $showSign = true): string
    {
        return $showSign && BigDecimal::of($value)->isPositive() ? '+'.$value : $value;
    }
}
