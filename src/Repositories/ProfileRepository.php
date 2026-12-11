<?php
declare(strict_types=1);

namespace PaceMate\Repositories;

use PDO;

final class ProfileRepository
{
    public function __construct(private readonly PDO $db) {}

    /** @return array<string,mixed>|null */
    public function find(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT pace_sec_per_km, level, preferred_km::float AS preferred_km FROM runner_profiles WHERE user_id = :id'
        );
        $stmt->execute(['id' => $userId]);
        return $stmt->fetch() ?: null;
    }

    public function save(int $userId, int $paceSec, string $level, float $preferredKm): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO runner_profiles (user_id, pace_sec_per_km, level, preferred_km)
             VALUES (:id, :pace, :level, :km)
             ON CONFLICT (user_id) DO UPDATE SET
                pace_sec_per_km = EXCLUDED.pace_sec_per_km, level = EXCLUDED.level,
                preferred_km = EXCLUDED.preferred_km, updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute(['id' => $userId, 'pace' => $paceSec, 'level' => $level, 'km' => $preferredKm]);
    }
}
