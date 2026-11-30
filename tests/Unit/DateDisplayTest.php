<?php

use App\Support\DateDisplay;
use Carbon\CarbonImmutable;

test('general dates are displayed day first and birth dates use the localized month', function () {
    $date = CarbonImmutable::parse('2001-03-03', 'UTC');

    expect(DateDisplay::general($date))->toBe('03/03/2001');
    expect(DateDisplay::dateOfBirth($date, 'en'))->toBe('03 Mar, 2001');
    expect(DateDisplay::dateOfBirth($date, 'km'))->toBe('03 មីនា, 2001');
    expect($date->toDateString())->toBe('2001-03-03');
});
