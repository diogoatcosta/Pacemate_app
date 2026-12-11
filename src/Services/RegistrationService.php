<?php
declare(strict_types=1);

namespace PaceMate\Services;

use DateTimeImmutable;
use PaceMate\Core\AppException;
use PaceMate\Domain\RegistrationRules;
use PaceMate\Repositories\ActivityRepository;
use PaceMate\Repositories\RegistrationRepository;
use PDO;
use Throwable;

/** Register for and cancel a run (US04). */
final class RegistrationService
{
    public function __construct(
        private readonly PDO $db,
        private readonly ActivityRepository $activities,
        private readonly RegistrationRepository $registrations,
    ) {}

    /**
     * The activity row is locked first, so two people clicking "Join" for the last place at the same
     * moment are served one after the other and the capacity can never be exceeded.
     */
    public function register(array $user, int $activityId, DateTimeImmutable $now): void
    {
        $this->requireRunner($user);
        $this->db->beginTransaction();
        try {
            $activity = $this->activities->lock($activityId);
            if ($activity === null) {
                throw AppException::notFound('This run does not exist.');
            }
            $block = RegistrationRules::blockReason(
                $activity['status'],
                new DateTimeImmutable($activity['scheduled_at']),
                (int)$activity['capacity'],
                $this->registrations->countActive($activityId),
                $this->registrations->isRegistered($activityId, (int)$user['id']),
                $now,
            );
            if ($block !== null) {
                throw new AppException($block[1], $block[0]);
            }
            if (!$this->registrations->addActive($activityId, (int)$user['id'])) {
                throw AppException::conflict('You are already registered.');
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** A runner can only cancel their own registration, and only before the run starts. */
    public function cancel(array $user, int $activityId, DateTimeImmutable $now): void
    {
        $this->requireRunner($user);
        $activity = $this->activities->find($activityId, (int)$user['id']);
        if ($activity === null) {
            throw AppException::notFound('This run does not exist.');
        }
        if (new DateTimeImmutable($activity['scheduled_at']) <= $now) {
            throw AppException::conflict('This run has already started, so the registration can no longer be cancelled.');
        }
        if (!$this->registrations->cancelActive($activityId, (int)$user['id'])) {
            throw AppException::conflict('You are not registered for this run.');
        }
    }

    private function requireRunner(array $user): void
    {
        if ($user['role'] !== 'runner') {
            throw AppException::forbidden('Only runners can register for runs.');
        }
    }
}
