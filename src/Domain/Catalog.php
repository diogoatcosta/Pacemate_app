<?php
declare(strict_types=1);

namespace PaceMate\Domain;

/** The fixed vocabularies of the MVP. One place, used by validation, filters and the UI. */
final class Catalog
{
    public const LEVELS = ['beginner', 'intermediate', 'advanced'];
    /** MVP: the cities where PaceMATE clubs operate. */
    public const CITIES = ['Porto', 'Gaia', 'Matosinhos', 'Valongo'];   // Valongo: trail runs in the Serras do Porto (A3)
    public const DISTANCE_FILTERS = ['short', 'mid', 'long'];
    public const PACE_FILTERS = ['fast', 'steady', 'easy'];
    public const DATE_FILTERS = ['today', 'week', 'weekend'];

    public static function levelIndex(string $level): int
    {
        $i = array_search($level, self::LEVELS, true);
        return $i === false ? 1 : (int)$i;
    }
}
