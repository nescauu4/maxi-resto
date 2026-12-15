<?php

namespace App\Support;

/**
 * The restaurant's calendar day. The application clock is UTC; between 00:00 and 02:00 in Maputo the UTC date is
 * still the previous day, so business dates (payment, due, validity) are compared as Y-m-d strings in Africa/Maputo.
 */
final class LocalDate
{
    public const ZONE = 'Africa/Maputo';

    public static function today(): string
    {
        return now(self::ZONE)->toDateString();
    }

    public static function addDays(int $days): string
    {
        return now(self::ZONE)->startOfDay()->addDays($days)->toDateString();
    }

    /** True when the date (Y-m-d or a date cast) is before the restaurant's today. */
    public static function past(mixed $date): bool
    {
        return $date !== null && (is_string($date) ? substr($date, 0, 10) : $date->toDateString()) < self::today();
    }
}
