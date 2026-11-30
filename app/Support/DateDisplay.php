<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

class DateDisplay
{
    public static function general(DateTimeInterface $date): string
    {
        return $date->format('d/m/Y');
    }

    public static function dateOfBirth(DateTimeInterface $date, string $locale): string
    {
        $localizedDate = CarbonImmutable::instance($date);
        $localizedDate->locale($locale);

        return $localizedDate->translatedFormat('d M, Y');
    }
}
