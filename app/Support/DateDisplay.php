<?php

namespace App\Support;

use App\Models\UserPreference;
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

    public static function accountTimestamp(DateTimeInterface $date, UserPreference $preferences): string
    {
        $local = CarbonImmutable::instance($date)->setTimezone($preferences->timezone);

        return self::general($local).' '.$local->format($preferences->time_format === '24h' ? 'H:i:s' : 'g:i:s A');
    }
}
