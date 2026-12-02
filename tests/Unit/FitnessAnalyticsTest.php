<?php

use App\Models\FitnessGoalTarget;
use App\Support\FitnessGoalProgress;
use App\Support\MeasurementAnalytics;
use App\Support\MeasurementChart;
use Brick\Math\RoundingMode;

test('statistics use saved chronological readings and retain an exact mean until display', function () {
    $dates = array_map(MeasurementAnalytics::civilDate(...), ['2026-06-02', '2026-06-05', '2026-06-14']);
    $readings = array_map(fn ($date, $value) => ['date' => $date, 'value' => $value], $dates, ['65.20', '61.75', '64.90']);
    $stats = MeasurementAnalytics::statistics($readings, 'weight_kg');
    expect($stats['count'])->toBe(3)->and($stats['first']['date'])->toBe($dates[0])->and($stats['latest']['date'])->toBe($dates[2])
        ->and($stats['min'])->toBe('61.75')->and($stats['max'])->toBe('65.20')
        ->and((string) $stats['mean']->toScale(4, RoundingMode::HalfUp))->toBe('63.9500')
        ->and((string) $stats['change'])->toBe('-0.30')->and((string) $stats['relative'])->toBe('-0.46');
});

test('empty, single and constant series have distinct statistics and finite chart bounds', function () {
    $date = MeasurementAnalytics::civilDate('2026-06-01');
    $one = ['date' => $date, 'value' => '70.05'];
    $last = ['date' => $date->addDays(10), 'value' => '70.05'];
    expect(MeasurementAnalytics::statistics([], 'weight_kg'))->toBeNull()
        ->and(MeasurementAnalytics::statistics([$one], 'weight_kg')['change'])->toBeNull()
        ->and(MeasurementAnalytics::statistics([$one, $last], 'weight_kg')['change']->isZero())->toBeTrue();
    $single = MeasurementChart::layout(['start' => $date, 'end' => $date], [$one], 'weight_kg', 'metric');
    $spaced = MeasurementChart::layout(['start' => $date, 'end' => $last['date']], [$one, [...$one, 'date' => $date->addDays(2)], $last], 'weight_kg', 'metric');
    expect($single['points'][0]['x'])->toBe(290.0)->and($single['dates'])->toHaveCount(1)
        ->and(array_column($spaced['points'], 'x'))->toBe([78.0, 162.8, 502.0])
        ->and(array_unique(array_column($spaced['points'], 'y')))->toHaveCount(1);
});

test('body fat change is a difference in reported percentage points', function () {
    $stats = MeasurementAnalytics::statistics([
        ['date' => MeasurementAnalytics::civilDate('2026-06-01'), 'value' => '25.50'],
        ['date' => MeasurementAnalytics::civilDate('2026-06-03'), 'value' => '23.25'],
    ], 'body_fat_percentage');
    expect((string) $stats['change'])->toBe('-2.25')->and($stats['relative'])->toBeNull();
});

test('numeric goals use inclusive comparisons and clamp progress without inventing a baseline', function (string $comparison, string $target, ?string $upper, string $value, ?string $baseline, string $state, string $remaining, ?string $progress) {
    $result = FitnessGoalProgress::evaluate(new FitnessGoalTarget([
        'comparison' => $comparison, 'target_value' => $target, 'target_upper_value' => $upper,
    ]), $value, $baseline);
    expect($result['state'])->toBe($state)
        ->and($result['satisfied'])->toBe(in_array($state, ['reached', 'within'], true))
        ->and((string) $result['remaining']->strippedOfTrailingZeros())->toBe($remaining)
        ->and($result['progress'] === null ? null : (string) $result['progress'])->toBe($progress);
})->with([
    ['at_least', '70', null, '65', '60', 'unreached', '5', '50.0'],
    ['at_least', '70', null, '59', '60', 'unreached', '11', '0.0'],
    ['at_least', '70', null, '70', '60', 'reached', '0', '100.0'],
    ['at_least', '70', null, '72', '60', 'reached', '0', '100.0'],
    ['at_most', '80', null, '83', '86', 'unreached', '3', '50.0'],
    ['at_most', '80', null, '80', '86', 'reached', '0', '100.0'],
    ['at_most', '80', null, '78', '86', 'reached', '0', '100.0'],
    ['at_most', '80', null, '88', '86', 'unreached', '8', '0.0'],
    ['at_least', '70', null, '70', '70', 'reached', '0', null],
    ['at_least', '70', null, '68', '73', 'unreached', '2', null],
    ['at_most', '80', null, '81', '79', 'unreached', '1', null],
    ['at_least', '70', null, '70', null, 'reached', '0', null],
    ['range', '63', '68', '61', '65', 'below', '2', null],
    ['range', '63', '68', '63', '60', 'within', '0', null],
    ['range', '63', '68', '68', '70', 'within', '0', null],
    ['range', '63', '68', '70', null, 'above', '2', null],
]);
