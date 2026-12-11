<?php
declare(strict_types=1);

namespace PaceMate\Repositories;

use PDO;

final class AttendanceRepository
{
    public function __construct(private readonly PDO $db) {}

    /** One row per registration: the UNIQUE constraint makes repeated saves update instead of duplicate. */
    public function upsert(int $registrationId, bool $attended, int $recordedBy): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO attendance (registration_id, attended, recorded_by_user_id)
             VALUES (:r, :attended, :by)
             ON CONFLICT (registration_id) DO UPDATE SET
                attended = EXCLUDED.attended, recorded_by_user_id = EXCLUDED.recorded_by_user_id,
                recorded_at = CURRENT_TIMESTAMP'
        );
        $stmt->bindValue('r', $registrationId, PDO::PARAM_INT);
        $stmt->bindValue('attended', $attended, PDO::PARAM_BOOL);
        $stmt->bindValue('by', $recordedBy, PDO::PARAM_INT);
        $stmt->execute();
    }

    /** "Not recorded" again. */
    public function clear(int $registrationId): void
    {
        $stmt = $this->db->prepare('DELETE FROM attendance WHERE registration_id = :r');
        $stmt->execute(['r' => $registrationId]);
    }
}
