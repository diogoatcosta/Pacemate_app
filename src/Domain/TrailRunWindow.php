<?php
declare(strict_types=1);

namespace PaceMate\Domain;

use DateTimeImmutable;

/**
 * Assignment 3: the time window of a trail run, as TrailSense's risk check needs it (date, start HH:MM, minutes).
 * Duration = distance × slowest pace of the group × 1.15 (trails are slower than roads), rounded up to 5 min,
 * kept inside TrailSense's accepted range 30–720 min. Pure: unit-tested.
 */
final class TrailRunWindow
{
    public const TRAIL_FACTOR = 1.15;

    public static function durationMin(float $distanceKm, int $slowestPaceSecPerKm): int
    {
        $min = (int)(ceil($distanceKm * $slowestPaceSecPerKm * self::TRAIL_FACTOR / 60 / 5) * 5);
        return max(30, min(720, $min));
    }

    /** @return array{date:string,start:string,duration:int} in the run's local time zone */
    public static function for(DateTimeImmutable $startsAt, float $distanceKm, int $slowestPace): array
    {
        return ['date' => $startsAt->format('Y-m-d'), 'start' => $startsAt->format('H:i'),
            'duration' => self::durationMin($distanceKm, $slowestPace)];
    }

    /** Reports are useful only shortly after the run: from its start until 7 days later. */
    public static function canReport(DateTimeImmutable $startsAt, DateTimeImmutable $now): bool
    {
        return $startsAt <= $now && $now <= $startsAt->modify('+7 days');
    }

    /** "Ana Silva" + "Porto Running Community" → "Ana S. · Porto Running Community" (no full names leave PaceMate). */
    public static function reporterName(string $fullName, string $club): string
    {
        $parts = preg_split('/\s+/', trim($fullName)) ?: [''];
        $short = $parts[0] . (count($parts) > 1 ? ' ' . mb_substr((string)end($parts), 0, 1) . '.' : '');
        return mb_substr($short . ' · ' . $club, 0, 100);
    }
}
