<?php
declare(strict_types=1);

namespace PaceMate\Services;

use DateTimeImmutable;
use PaceMate\Core\AppException;
use PaceMate\Domain\Catalog;
use PaceMate\Domain\Pace;
use Throwable;

/** Server-side validation of the create/edit activity form (US07, US08, US11). */
final class ActivityValidator
{
    /**
     * @param array<string,mixed> $in raw JSON body
     * @return array<string,mixed> clean values ready for the repository
     * @throws AppException 422 with one message per invalid field
     */
    public static function validate(array $in, DateTimeImmutable $now, bool $requireFuture, int $minCapacity = 0): array
    {
        $errors = [];

        $title = trim((string)($in['title'] ?? ''));
        if ($title === '') {
            $errors['title'] = 'Give the run a title.';
        } elseif (mb_strlen($title) > 150) {
            $errors['title'] = 'The title is too long (150 characters at most).';
        }

        $description = trim((string)($in['description'] ?? ''));
        if (mb_strlen($description) > 1000) {
            $errors['description'] = 'The description is too long (1000 characters at most).';
        }

        $scheduledAt = null;
        $rawDate = $in['scheduledAt'] ?? null;
        if (is_string($rawDate) && trim($rawDate) !== '') {
            try {
                $scheduledAt = (new DateTimeImmutable($rawDate))->setTimezone($now->getTimezone());
            } catch (Throwable) {
                $scheduledAt = null;
            }
        }
        if ($scheduledAt === null) {
            $errors['scheduledAt'] = 'Pick a valid date and time.';
        } elseif ($requireFuture && $scheduledAt <= $now) {
            $errors['scheduledAt'] = 'Pick a date and time in the future.';
        }

        $city = (string)($in['city'] ?? '');
        if (!in_array($city, Catalog::CITIES, true)) {
            $errors['city'] = 'Choose a city.';
        }

        $location = trim((string)($in['location'] ?? ''));
        if ($location === '') {
            $errors['location'] = 'Add the meeting point.';
        } elseif (mb_strlen($location) > 255) {
            $errors['location'] = 'The meeting point is too long (255 characters at most).';
        }

        $km = $in['distanceKm'] ?? null;
        if (!is_numeric($km) || (float)$km <= 0 || (float)$km > 100) {
            $errors['distanceKm'] = 'Distance must be more than 0 and at most 100 km.';
        }

        $paceMin = Pace::parse($in['paceMin'] ?? null);
        $paceMax = Pace::parse($in['paceMax'] ?? null);
        if ($paceMin === null) {
            $errors['paceMin'] = 'Use the m:ss format, for example 5:45.';
        }
        if ($paceMax === null) {
            $errors['paceMax'] = 'Use the m:ss format, for example 6:15.';
        }
        if ($paceMin !== null && $paceMax !== null && $paceMin > $paceMax) {
            $errors['paceMin'] = 'The fastest pace cannot be slower than the slowest pace.';
        }

        $level = (string)($in['level'] ?? '');
        if (!in_array($level, Catalog::LEVELS, true)) {
            $errors['level'] = 'Choose a level.';
        }

        $capacity = $in['capacity'] ?? null;
        $capacityInt = match (true) {
            is_int($capacity) => $capacity,
            is_string($capacity) && ctype_digit($capacity) => (int)$capacity,
            is_float($capacity) && floor($capacity) === $capacity => (int)$capacity,
            default => null,
        };
        if ($capacityInt === null || $capacityInt < 1 || $capacityInt > 1000) {
            $errors['capacity'] = 'Capacity must be a whole number from 1 to 1000.';
        } elseif ($capacityInt < $minCapacity) {
            $errors['capacity'] = "Capacity cannot be lower than the $minCapacity runners already registered.";
        }

        // Assignment 3: optional TrailSense trail. Only the id is taken from the browser; the name comes from TrailSense.
        $trailRaw = $in['trailId'] ?? null;
        $trailId = null;
        if ($trailRaw !== null && $trailRaw !== '' && $trailRaw !== 0) {
            $trailId = match (true) {
                is_int($trailRaw) => $trailRaw,
                is_string($trailRaw) && ctype_digit($trailRaw) => (int)$trailRaw,
                default => -1,
            };
            if ($trailId < 1 || $trailId > 2147483647) {
                $errors['trailId'] = 'Pick the trail from the TrailSense list.';
            }
        }

        if ($errors) {
            throw AppException::validation($errors);
        }

        return [
            'title' => $title, 'description' => $description, 'scheduledAt' => $scheduledAt, 'city' => $city,
            'location' => $location, 'distanceKm' => round((float)$km, 2), 'paceMin' => $paceMin,
            'paceMax' => $paceMax, 'level' => $level, 'capacity' => $capacityInt, 'trailId' => $trailId,
        ];
    }
}
