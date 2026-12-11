<?php
declare(strict_types=1);

namespace PaceMate\Domain;

/** Pace is stored as seconds per kilometre. People read and type it as m:ss. */
final class Pace
{
    public const MIN = 120;   // 2:00 /km
    public const MAX = 900;   // 15:00 /km

    /** 345 -> "5:45" */
    public static function format(int $seconds): string
    {
        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    /** Accepts 345 (seconds) or "5:45". Returns null when it is not a valid pace. */
    public static function parse(mixed $value): ?int
    {
        if (is_int($value)) {
            $seconds = $value;
        } elseif (is_string($value) && preg_match('/^\s*(\d{1,2}):([0-5]\d)\s*$/', $value, $m)) {
            $seconds = (int)$m[1] * 60 + (int)$m[2];
        } else {
            return null;
        }
        return ($seconds >= self::MIN && $seconds <= self::MAX) ? $seconds : null;
    }
}
