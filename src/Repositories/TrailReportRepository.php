<?php
declare(strict_types=1);

namespace PaceMate\Repositories;

use PDO;

/** Assignment 3: trail reports sent (or waiting to be sent) to TrailSense. */
final class TrailReportRepository
{
    public function __construct(private readonly PDO $db) {}

    /** @return array<string,mixed>|null */
    public function find(int $activityId, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, activity_id, user_id, trail_id, condition, note, external_id, status, remote_id, created_at, sent_at
             FROM trail_reports WHERE activity_id = :a AND user_id = :u'
        );
        $stmt->execute(['a' => $activityId, 'u' => $userId]);
        return $stmt->fetch() ?: null;
    }

    /** Insert once per person and run; a second call keeps the first report (returns it). */
    public function savePending(int $activityId, int $userId, int $trailId, string $condition, string $note, string $externalId): array
    {
        $stmt = $this->db->prepare(
            "INSERT INTO trail_reports (activity_id, user_id, trail_id, condition, note, external_id, status)
             VALUES (:a, :u, :t, :c, :n, :e, 'pending')
             ON CONFLICT (activity_id, user_id) DO NOTHING"
        );
        $stmt->execute(['a' => $activityId, 'u' => $userId, 't' => $trailId, 'c' => $condition, 'n' => $note, 'e' => $externalId]);
        return (array)$this->find($activityId, $userId);
    }

    public function markSent(int $id, ?int $remoteId): void
    {
        $stmt = $this->db->prepare(
            "UPDATE trail_reports SET status = 'sent', sent_at = CURRENT_TIMESTAMP, remote_id = :r WHERE id = :id"
        );
        $stmt->execute(['r' => $remoteId, 'id' => $id]);
    }
}
