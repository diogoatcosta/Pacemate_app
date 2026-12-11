<?php
declare(strict_types=1);

namespace PaceMate\Domain;

/**
 * "Pace fit": how well an activity suits a runner, from 0 to 100.
 * Plain arithmetic on the runner's saved preferences, no AI involved.
 *
 *   pace      50 points  full marks inside the activity's pace range, fading to 0 at 90 s/km away
 *   level     30 points  same level 30, one step away 12, two steps away 0
 *   distance  20 points  full marks at the preferred distance, fading to 0 at 10 km away
 */
final class MatchScore
{
    public static function score(
        int $runnerPaceSec,
        string $runnerLevel,
        float $runnerPreferredKm,
        int $paceMinSec,
        int $paceMaxSec,
        string $level,
        float $distanceKm,
    ): int {
        $gap = 0;
        if ($runnerPaceSec < $paceMinSec) {
            $gap = $paceMinSec - $runnerPaceSec;
        } elseif ($runnerPaceSec > $paceMaxSec) {
            $gap = $runnerPaceSec - $paceMaxSec;
        }
        $pace = 50 * max(0.0, 1 - $gap / 90);

        $steps = abs(Catalog::levelIndex($level) - Catalog::levelIndex($runnerLevel));
        $levelPoints = [30, 12, 0][min($steps, 2)];

        $distance = 20 * max(0.0, 1 - abs($distanceKm - $runnerPreferredKm) / 10);

        return (int)round($pace + $levelPoints + $distance);
    }

    public static function label(int $score): string
    {
        return $score >= 80 ? 'Great fit' : ($score >= 55 ? 'Good stretch' : 'Challenging');
    }
}
