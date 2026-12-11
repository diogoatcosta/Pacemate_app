<?php
declare(strict_types=1);

namespace PaceMate\Domain;

use DateTimeImmutable;

/** The rules that decide if a runner can join an activity. Pure logic, easy to test. */
final class RegistrationRules
{
    /**
     * @return array{int,string}|null  [httpStatus, reason] when joining is NOT possible, null when it is.
     */
    public static function blockReason(
        string $status,
        DateTimeImmutable $startsAt,
        int $capacity,
        int $registered,
        bool $alreadyRegistered,
        DateTimeImmutable $now,
    ): ?array {
        if ($status !== 'published') {
            return [409, $status === 'cancelled' ? 'This run was cancelled.' : 'This run is not open yet.'];
        }
        if ($startsAt <= $now) {
            return [409, 'This run has already started.'];
        }
        if ($alreadyRegistered) {
            return [409, 'You are already registered.'];
        }
        if ($registered >= $capacity) {
            return [409, 'This run is full.'];
        }
        return null;
    }
}
