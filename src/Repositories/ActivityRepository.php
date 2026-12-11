<?php
declare(strict_types=1);

namespace PaceMate\Repositories;

use DateTimeImmutable;
use PaceMate\Domain\DateRange;
use PDO;

/** All SQL about activities. Every query is parameterised. */
final class ActivityRepository
{
    /** Columns shared by every activity query, plus the viewer's own registration flag. */
    private const SELECT = "
        SELECT a.id, a.club_id, a.title, a.description, a.scheduled_at, a.city, a.location,
               a.distance_km::float AS distance_km, a.pace_min_sec_per_km, a.pace_max_sec_per_km,
               a.level, a.capacity, a.status, a.trail_id, a.trail_name,
               c.name AS club_name, c.organizer_user_id,
               (SELECT COUNT(*) FROM registrations r
                 WHERE r.activity_id = a.id AND r.status = 'registered')::int AS registered_count,
               EXISTS (SELECT 1 FROM registrations r
                 WHERE r.activity_id = a.id AND r.runner_user_id = :viewer AND r.status = 'registered') AS is_registered
        FROM activities a
        JOIN clubs c ON c.id = a.club_id";

    public function __construct(private readonly PDO $db) {}

    /**
     * Published activities that have not started, narrowed by the (already validated) filters.
     * @param array<string,string> $filters city, distance, pace, level, date
     * @return list<array<string,mixed>>
     */
    public function search(array $filters, int $viewerId, DateTimeImmutable $now): array
    {
        $where = ["a.status = 'published'", 'a.scheduled_at > :now'];
        $args = ['viewer' => $viewerId, 'now' => $now->format('c')];

        if (isset($filters['city'])) {
            $where[] = 'a.city = :city';
            $args['city'] = $filters['city'];
        }
        if (isset($filters['level'])) {
            $where[] = 'a.level = :level';
            $args['level'] = $filters['level'];
        }
        if (isset($filters['distance'])) {
            $where[] = match ($filters['distance']) {
                'short' => 'a.distance_km <= 5',
                'mid' => 'a.distance_km > 5 AND a.distance_km <= 10',
                default => 'a.distance_km > 10',
            };
        }
        if (isset($filters['pace'])) {
            // Judged by the middle of the activity's pace range, in seconds per km.
            $mid = '(a.pace_min_sec_per_km + a.pace_max_sec_per_km) / 2.0';
            $where[] = match ($filters['pace']) {
                'fast' => "$mid < 330",
                'steady' => "$mid BETWEEN 330 AND 390",
                default => "$mid > 390",
            };
        }
        if (isset($filters['date']) && ($range = DateRange::for($filters['date'], $now)) !== null) {
            $where[] = 'a.scheduled_at >= :date_from AND a.scheduled_at < :date_to';
            $args['date_from'] = $range[0]->format('c');
            $args['date_to'] = $range[1]->format('c');
            if ($range[2]) {
                $where[] = 'EXTRACT(ISODOW FROM a.scheduled_at) IN (6, 7)';   // Saturday, Sunday (session time zone)
            }
        }

        $stmt = $this->db->prepare(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY a.scheduled_at, a.id');
        $stmt->execute($args);
        return $stmt->fetchAll();
    }

    /** @return list<string> */
    public function upcomingCities(DateTimeImmutable $now): array
    {
        $stmt = $this->db->prepare(
            "SELECT DISTINCT city FROM activities WHERE status = 'published' AND scheduled_at > :now ORDER BY city"
        );
        $stmt->execute(['now' => $now->format('c')]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return array<string,mixed>|null */
    public function find(int $id, int $viewerId): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE a.id = :id');
        $stmt->execute(['id' => $id, 'viewer' => $viewerId]);
        return $stmt->fetch() ?: null;
    }

    /** Row lock: serialises concurrent registrations so capacity can never be exceeded. */
    public function lock(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, status, scheduled_at, capacity FROM activities WHERE id = :id FOR UPDATE'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function ownerOf(int $activityId): ?int
    {
        $stmt = $this->db->prepare(
            'SELECT c.organizer_user_id FROM activities a JOIN clubs c ON c.id = a.club_id WHERE a.id = :id'
        );
        $stmt->execute(['id' => $activityId]);
        $owner = $stmt->fetchColumn();
        return $owner === false ? null : (int)$owner;
    }

    /**
     * Everything one club organises (any status), with attendance counters for the organizer dashboard.
     * @return list<array<string,mixed>>
     */
    public function forClub(int $clubId): array
    {
        $sql = str_replace(
            'FROM activities a',
            ",(SELECT COUNT(*) FROM attendance t JOIN registrations r ON r.id = t.registration_id
                WHERE r.activity_id = a.id AND r.status = 'registered' AND t.attended)::int AS present_count,
               (SELECT COUNT(*) FROM attendance t JOIN registrations r ON r.id = t.registration_id
                WHERE r.activity_id = a.id AND r.status = 'registered' AND NOT t.attended)::int AS absent_count
        FROM activities a",
            self::SELECT
        );
        $stmt = $this->db->prepare($sql . ' WHERE a.club_id = :club ORDER BY a.scheduled_at DESC, a.id');
        $stmt->execute(['club' => $clubId, 'viewer' => 0]);
        return $stmt->fetchAll();
    }

    /**
     * Assignment 3 — partner API: upcoming published trail runs (optionally on one TrailSense trail).
     * Only public facts: no participant names or e-mails.
     * @return list<array<string,mixed>>
     */
    public function upcomingTrailRuns(?int $trailId, DateTimeImmutable $now, int $limit): array
    {
        $sql = self::SELECT . " WHERE a.status = 'published' AND a.scheduled_at > :now AND a.trail_id IS NOT NULL"
            . ($trailId !== null ? ' AND a.trail_id = :trail' : '') . ' ORDER BY a.scheduled_at, a.id LIMIT :lim';
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue('viewer', 0, PDO::PARAM_INT);
        $stmt->bindValue('now', $now->format('c'));
        if ($trailId !== null) {
            $stmt->bindValue('trail', $trailId, PDO::PARAM_INT);
        }
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @param array<string,mixed> $d */
    public function insert(int $clubId, array $d): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO activities (club_id, title, description, scheduled_at, city, location,
                 distance_km, pace_min_sec_per_km, pace_max_sec_per_km, level, capacity, status, trail_id, trail_name)
             VALUES (:club, :title, :description, :at, :city, :location, :km, :pmin, :pmax, :level, :cap, 'published',
                 :trail_id, :trail_name)
             RETURNING id"
        );
        $stmt->execute($this->bind($d) + ['club' => $clubId]);
        return (int)$stmt->fetchColumn();
    }

    /** @param array<string,mixed> $d */
    public function update(int $id, array $d): void
    {
        $stmt = $this->db->prepare(
            'UPDATE activities SET title = :title, description = :description, scheduled_at = :at, city = :city,
                 location = :location, distance_km = :km, pace_min_sec_per_km = :pmin, pace_max_sec_per_km = :pmax,
                 level = :level, capacity = :cap, trail_id = :trail_id, trail_name = :trail_name,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        $stmt->execute($this->bind($d) + ['id' => $id]);
    }

    public function setStatus(int $id, string $status): void
    {
        $stmt = $this->db->prepare('UPDATE activities SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute(['status' => $status, 'id' => $id]);
    }

    /** @param array<string,mixed> $d @return array<string,mixed> */
    private function bind(array $d): array
    {
        return [
            'title' => $d['title'], 'description' => $d['description'], 'at' => $d['scheduledAt']->format('c'),
            'city' => $d['city'], 'location' => $d['location'], 'km' => $d['distanceKm'],
            'pmin' => $d['paceMin'], 'pmax' => $d['paceMax'], 'level' => $d['level'], 'cap' => $d['capacity'],
            'trail_id' => $d['trailId'] ?? null, 'trail_name' => $d['trailName'] ?? null,
        ];
    }
}
