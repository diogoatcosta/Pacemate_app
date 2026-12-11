<?php
declare(strict_types=1);

namespace Tests;

use DateTimeImmutable;
use DateTimeZone;
use PaceMate\Core\Database;
use PDO;

/** Builds small, explicit data sets for each test (no dependency on seed.sql). */
final class Fixtures
{
    /** Tuesday 10 Nov 2026, 12:00 in Lisbon. Every service test uses this "now". */
    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-11-10 12:00:00', new DateTimeZone('Europe/Lisbon'));
    }

    public static function pdo(): PDO { return Database::connect(); }

    /** Drops and recreates all tables from db/schema.sql: the tests really exercise the real schema. */
    public static function buildSchema(): void
    {
        $db = self::pdo();
        $db->exec('DROP SCHEMA public CASCADE; CREATE SCHEMA public;');
        $db->exec((string)file_get_contents(__DIR__ . '/../../db/schema.sql'));
    }

    public static function clean(): void
    {
        self::pdo()->exec('TRUNCATE trail_reports, attendance, registrations, activities, clubs, runner_profiles, users RESTART IDENTITY CASCADE');
    }

    /** @return array{id:int,name:string,email:string,role:string} the shape services expect as "the logged-in user" */
    public static function user(string $name, string $role = 'runner', ?string $email = null): array
    {
        $email ??= strtolower(str_replace(' ', '.', $name)) . '@test.local';
        $stmt = self::pdo()->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (:n, :e, :h, :r) RETURNING id');
        $stmt->execute(['n' => $name, 'e' => $email, 'h' => password_hash('secret123', PASSWORD_BCRYPT, ['cost' => 4]), 'r' => $role]);
        return ['id' => (int)$stmt->fetchColumn(), 'name' => $name, 'email' => $email, 'role' => $role];
    }

    public static function club(array $organizer, string $name = 'Test Club'): int
    {
        $stmt = self::pdo()->prepare('INSERT INTO clubs (name, organizer_user_id) VALUES (:n, :o) RETURNING id');
        $stmt->execute(['n' => $name, 'o' => $organizer['id']]);
        return (int)$stmt->fetchColumn();
    }

    /** @param array<string,mixed> $o overrides: title, at (string relative to now()), city, km, pmin, pmax, level, cap, status */
    public static function activity(int $clubId, array $o = []): int
    {
        $o += ['title' => 'Test Run', 'at' => '2026-11-12 19:00:00 Europe/Lisbon', 'city' => 'Porto', 'location' => 'Park gate',
               'km' => 8.0, 'pmin' => 330, 'pmax' => 390, 'level' => 'intermediate', 'cap' => 10, 'status' => 'published',
               'trail_id' => null, 'trail_name' => null];
        $stmt = self::pdo()->prepare(
            'INSERT INTO activities (club_id, title, scheduled_at, city, location, distance_km, pace_min_sec_per_km,
                pace_max_sec_per_km, level, capacity, status, trail_id, trail_name)
             VALUES (:c, :t, :at, :city, :loc, :km, :pmin, :pmax, :level, :cap, :status, :trail, :trail_name) RETURNING id'
        );
        $stmt->execute(['c' => $clubId, 't' => $o['title'], 'at' => $o['at'], 'city' => $o['city'], 'loc' => $o['location'],
            'km' => $o['km'], 'pmin' => $o['pmin'], 'pmax' => $o['pmax'], 'level' => $o['level'], 'cap' => $o['cap'], 'status' => $o['status'],
            'trail' => $o['trail_id'], 'trail_name' => $o['trail_name']]);
        return (int)$stmt->fetchColumn();
    }

    public static function register(int $activityId, array $runner, string $status = 'registered'): int
    {
        $stmt = self::pdo()->prepare(
            'INSERT INTO registrations (activity_id, runner_user_id, status, cancelled_at)
             VALUES (:a, :u, :s, CASE WHEN :s2 = \'cancelled\' THEN CURRENT_TIMESTAMP END) RETURNING id'
        );
        $stmt->execute(['a' => $activityId, 'u' => $runner['id'], 's' => $status, 's2' => $status]);
        return (int)$stmt->fetchColumn();
    }

    public static function attend(int $registrationId, bool $attended, array $organizer): void
    {
        $stmt = self::pdo()->prepare('INSERT INTO attendance (registration_id, attended, recorded_by_user_id) VALUES (:r, :a, :o)');
        $stmt->bindValue('r', $registrationId, PDO::PARAM_INT);
        $stmt->bindValue('a', $attended, PDO::PARAM_BOOL);
        $stmt->bindValue('o', $organizer['id'], PDO::PARAM_INT);
        $stmt->execute();
    }

    public static function scalar(string $sql, array $args = []): mixed
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchColumn();
    }
}
