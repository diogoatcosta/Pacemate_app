<?php
declare(strict_types=1);

namespace PaceMate\Services;

use PaceMate\Core\AppException;
use PaceMate\Repositories\ActivityRepository;
use PaceMate\Repositories\AttendanceRepository;
use PaceMate\Repositories\RegistrationRepository;
use PDO;
use Throwable;

/** Participants and attendance for the organizer (US09, US10). */
final class AttendanceService
{
    public function __construct(
        private readonly PDO $db,
        private readonly ActivityRepository $activities,
        private readonly RegistrationRepository $registrations,
        private readonly AttendanceRepository $attendance,
    ) {}

    /** @return list<array<string,mixed>> */
    public function participants(array $organizer, int $activityId): array
    {
        $this->requireOwner($organizer, $activityId);
        return array_map(static fn(array $p) => [
            'userId' => (int)$p['user_id'],
            'name' => $p['name'],
            'registeredAt' => (new \DateTimeImmutable($p['registered_at']))->format(DATE_ATOM),
            // true = present, false = absent, null = not recorded yet
            'attended' => $p['attended'] === null ? null : (bool)$p['attended'],
        ], $this->registrations->participants($activityId));
    }

    /**
     * Saves a batch of marks. All or nothing: one unknown runner rejects the whole request.
     * @param list<array{userId:mixed,attended:mixed}> $records attended: true | false | null (clear)
     */
    public function record(array $organizer, int $activityId, array $records): void
    {
        $this->requireOwner($organizer, $activityId);
        $activity = $this->activities->find($activityId, (int)$organizer['id']);
        if ($activity['status'] === 'cancelled') {
            throw AppException::conflict('This run was cancelled, so attendance cannot be recorded.');
        }

        $this->db->beginTransaction();
        try {
            foreach ($records as $record) {
                $userId = $record['userId'] ?? null;
                $attended = $record['attended'] ?? null;
                if (!is_numeric($userId) || ($attended !== null && !is_bool($attended))) {
                    throw new AppException('Invalid attendance data.', 422);
                }
                // Attendance can only be recorded for someone who is registered.
                $registrationId = $this->registrations->findActiveId($activityId, (int)$userId);
                if ($registrationId === null) {
                    throw new AppException('That runner is not registered for this run.', 422);
                }
                if ($attended === null) {
                    $this->attendance->clear($registrationId);
                } else {
                    $this->attendance->upsert($registrationId, $attended, (int)$organizer['id']);
                }
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** The organizer frees a place by cancelling someone's registration. */
    public function removeParticipant(array $organizer, int $activityId, int $runnerId): void
    {
        $this->requireOwner($organizer, $activityId);
        if (!$this->registrations->cancelActive($activityId, $runnerId)) {
            throw AppException::notFound('That runner is not registered for this run.');
        }
    }

    private function requireOwner(array $organizer, int $activityId): void
    {
        if ($organizer['role'] !== 'organizer') {
            throw AppException::forbidden('Only organizers can manage runs.');
        }
        $owner = $this->activities->ownerOf($activityId);
        if ($owner === null) {
            throw AppException::notFound('This run does not exist.');
        }
        if ($owner !== (int)$organizer['id']) {
            throw AppException::forbidden('You can only manage runs organised by your own club.');
        }
    }
}
