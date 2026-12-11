<?php
declare(strict_types=1);

namespace PaceMate\Domain;

use DateTimeImmutable;

/** Turns the Date filter (today / week / weekend) into a concrete time window. */
final class DateRange
{
    /**
     * @return array{DateTimeImmutable, DateTimeImmutable, bool}|null  [from, to, onlySaturdayAndSunday]
     *
     *  today    from now until midnight
     *  week     the next 7 days
     *  weekend  the next Saturday and Sunday. The window is 8 days long and only Saturdays and Sundays
     *           count, so on a Sunday you see the next weekend instead of an empty list.
     */
    public static function for(string $filter, DateTimeImmutable $now): ?array
    {
        return match ($filter) {
            'today' => [$now, $now->setTime(0, 0)->modify('+1 day'), false],
            'week' => [$now, $now->modify('+7 days'), false],
            'weekend' => [$now, $now->modify('+8 days'), true],
            default => null,
        };
    }
}
