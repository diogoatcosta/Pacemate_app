<?php
declare(strict_types=1);

namespace PaceMate\Repositories;

use DateTimeImmutable;
use PDO;

/** Registrations, the participant list, and the runner's own history. */
final class RegistrationRepository
{
    public function __construct(private readonly PDO $db) {}

    public function countActive(int $activityId): int
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM registrations WHERE activity_id = :a AND status = 'registered'");
        $stmt->execute(['a' => $activityId]);
        return (int)$stmt->fetchColumn();
    }

    public function isRegistered(int $activityId, int $userId): bool
    {
        return $this->findActiveId($activityId, $userId) !== null;
    }

    public function findActiveId(int $activityId, int $userId): ?int
    {
        $stmt = $this->db->prepare(
            "SELECT id FROM registrations WHERE activity_id = :a AND runner_user_id = :u AND status = 'registered'"
        );
        $stmt->execute(['a' => $activityId, 'u' => $userId]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    /** False when an active registration already exists (the unique index decides, even under a race). */
    public function addActive(int $activityId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            "INSERT INTO registrations (activity_id, runner_user_id, status) VALUES (:a, :u, 'registered')
             ON CONFLICT (activity_id, runner_user_id) WHERE status = 'registered' DO NOTHING"
        );
        $stmt->execute(['a' => $activityId, 'u' => $userId]);
        return $stmt->rowCount() === 1;
    }

    public function cancelActive(int $activityId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE registrations SET status = 'cancelled', cancelled_at = CURRENT_TIMESTAMP
             WHERE activity_id = :a AND runner_user_id = :u AND status = 'registered'"
        );
        $stmt->execute(['a' => $activityId, 'u' => $userId]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Registered runners with their attendance mark (null = not recorded yet).
     * @return list<array<string,mixed>>
     */
    public function participants(int $activityId): array
    {
        $stmt = $this->db->prepare(
            "SELECT u.id AS user_id, u.name, r.registered_at, t.attended
             FROM registrations r
             JOIN users u ON u.id = r.runner_user_id
             LEFT JOIN attendance t ON t.registration_id = r.id
             WHERE r.activity_id = :a AND r.status = 'registered'
             ORDER BY r.registered_at, r.id"
        );
        $stmt->execute(['a' => $activityId]);
        return $stmt->fetchAll();
    }

    /** Full names of active participants shown on authenticated activity details. @return list<string> */
    public function goingNames(int $activityId, int $limit = 8): array
    {
        $stmt = $this->db->prepare(
            "SELECT u.name FROM registrations r JOIN users u ON u.id = r.runner_user_id
             WHERE r.activity_id = :a AND r.status = 'registered' ORDER BY r.registered_at, r.id LIMIT :n"
        );
        $stmt->bindValue('a', $activityId, PDO::PARAM_INT);
        $stmt->bindValue('n', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Activities the runner is registered for, split in time by the caller.
     * attendance: true / false / null (not recorded).
     * @return list<array<string,mixed>>
     */
    public function historyOf(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT a.id, a.title, a.city, a.location, a.scheduled_at, a.status AS activity_status,
                    a.distance_km::float AS distance_km, a.pace_min_sec_per_km, a.pace_max_sec_per_km, a.level, a.capacity,
                    a.trail_id, a.trail_name, c.name AS club_name, t.attended,
                    (SELECT COUNT(*) FROM registrations x WHERE x.activity_id = a.id AND x.status = 'registered')::int AS registered_count
             FROM registrations r
             JOIN activities a ON a.id = r.activity_id
             JOIN clubs c ON c.id = a.club_id
             LEFT JOIN attendance t ON t.registration_id = r.id
             WHERE r.runner_user_id = :u AND r.status = 'registered'
             ORDER BY a.scheduled_at DESC"
        );
        $stmt->execute(['u' => $userId]);
        return $stmt->fetchAll();
    }

    /** Distance and date of every run the runner actually attended since $from. @return list<array<string,mixed>> */
    public function attendedSince(int $userId, DateTimeImmutable $from, DateTimeImmutable $now): array
    {
        $stmt = $this->db->prepare(
            "SELECT a.distance_km::float AS distance_km, a.scheduled_at
             FROM registrations r
             JOIN attendance t ON t.registration_id = r.id AND t.attended
             JOIN activities a ON a.id = r.activity_id
             WHERE r.runner_user_id = :u AND r.status = 'registered' AND a.status <> 'cancelled'
               AND a.scheduled_at >= :from AND a.scheduled_at <= :now"
        );
        $stmt->execute(['u' => $userId, 'from' => $from->format('c'), 'now' => $now->format('c')]);
        return $stmt->fetchAll();
    }
}
