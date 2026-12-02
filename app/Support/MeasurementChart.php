<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * @phpstan-import-type Period from MeasurementAnalytics
 * @phpstan-import-type Reading from MeasurementAnalytics
 * @phpstan-import-type Segment from FitnessGoalProgress
 */
final class MeasurementChart
{
    /**
     * @param  Period  $period
     * @param  list<Reading>  $readings
     * @param  list<Segment>  $segments
     * @return array{
     *     points: list<array{x: float, y: float, date: CarbonImmutable, value: string}>,
     *     thresholds: list<array{x: float, until: float, lower: float, upper: ?float, revision: bool, label: string}>,
     *     values: list<array{y: float, label: string}>,
     *     dates: list<array{x: float, date: CarbonImmutable, anchor: string}>
     * }
     */
    public static function layout(array $period, array $readings, string $field, string $units, array $segments = []): array
    {
        $display = fn (string $value): string => MeasurementAnalytics::display($value, $field, $units);
        $values = array_map(fn (array $reading): float => (float) $display($reading['value']), $readings);
        foreach ($segments as $segment) {
            $target = $segment['target'];
            $values[] = (float) $display($target->target_value);
            if ($target->target_upper_value !== null) {
                $values[] = (float) $display($target->target_upper_value);
            }
        }

        $smallest = $values === [] ? 0 : min($values);
        $largest = $values === [] ? 1 : max($values);
        $padding = $smallest === $largest ? max(0.1, $largest * 0.04) : ($largest - $smallest) * 0.1;
        $minimum = max(0, $smallest - $padding);
        $maximum = $largest + $padding;
        $step = self::step(($maximum - $minimum) / 4);
        $floor = floor($minimum / $step) * $step;
        $ceil = ceil($maximum / $step) * $step;
        $y = fn (float $value): float => round(222 - 190 * ($value - $floor) / ($ceil - $floor), 2);

        $days = MeasurementAnalytics::days($period) - 1;
        $x = fn (CarbonImmutable $date): float => $days === 0
            ? 290.0
            : round(78 + 424 * $period['start']->diffInDays($date) / $days, 2);

        $ticks = [];
        for ($i = 0; $i <= (int) round(($ceil - $floor) / $step); $i++) {
            $value = $floor + $step * $i;
            $ticks[] = ['y' => $y($value), 'label' => rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.')];
        }

        $labels = [$period['start']];
        if ($days >= 4) {
            $labels[] = $period['start']->addDays(intdiv($days, 2));
        }
        if ($days > 0) {
            $labels[] = $period['end'];
        }

        $points = [];
        foreach ($readings as $reading) {
            $value = $display($reading['value']);
            $points[] = ['x' => $x($reading['date']), 'y' => $y((float) $value), 'date' => $reading['date'], 'value' => $value];
        }

        $thresholds = [];
        foreach ($segments as $segment) {
            $target = $segment['target'];
            $kind = $field === 'weight_kg' ? 'body_weight' : 'waist_circumference';
            $start = $days === 0 ? 78.0 : $x($segment['start']);
            $end = $days === 0 ? 502.0 : $x(min($period['end'], $segment['end']->addDay()));
            $thresholds[] = [
                'x' => $start, 'until' => max($start + 3, $end), 'lower' => $y((float) $display($target->target_value)),
                'upper' => $target->target_upper_value === null ? null : $y((float) $display($target->target_upper_value)),
                'revision' => $segment['start'] > $period['start'],
                'label' => FitnessGoalMeasurement::describe($target, $kind, $units),
            ];
        }

        return [
            'points' => $points, 'thresholds' => $thresholds, 'values' => $ticks,
            'dates' => array_map(fn (CarbonImmutable $date): array => [
                'x' => $x($date), 'date' => $date,
                'anchor' => match (true) {
                    $days === 0 => 'middle',
                    $date->eq($period['start']) => 'start',
                    $date->eq($period['end']) => 'end',
                    default => 'middle',
                },
            ], $labels),
        ];
    }

    private static function step(float $span): float
    {
        $magnitude = 10 ** floor(log10($span));
        $fraction = $span / $magnitude;

        return $magnitude * match (true) {
            $fraction <= 1 => 1,
            $fraction <= 2 => 2,
            $fraction <= 2.5 => 2.5,
            $fraction <= 5 => 5,
            default => 10,
        };
    }
}
