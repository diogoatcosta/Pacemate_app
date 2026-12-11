<?php
declare(strict_types=1);

namespace PaceMate\Repositories;

use PDO;
use Throwable;

final class UserRepository
{
    public function __construct(private readonly PDO $db) {}

    /** @return array<string,mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, name, email, role, created_at FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** @return array<string,mixed>|null includes password_hash, only for login */
    public function findForLogin(string $email): ?array
    {
        $stmt = $this->db->prepare('SELECT id, name, email, role, password_hash FROM users WHERE lower(email) = lower(:email)');
        $stmt->execute(['email' => $email]);
        return $stmt->fetch() ?: null;
    }

    /** Creates a runner. Returns the new id, or null when the email is already taken. */
    public function createRunner(string $name, string $email, string $passwordHash): ?int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO users (name, email, password_hash, role) VALUES (:name, :email, :hash, 'runner')
             ON CONFLICT (lower(email)) DO NOTHING RETURNING id"
        );
        $stmt->execute(['name' => $name, 'email' => $email, 'hash' => $passwordHash]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    /** Creates an organizer and its club atomically. Returns null when the email is already taken. */
    public function createOrganizer(string $name, string $email, string $passwordHash, string $clubName): ?int
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                "INSERT INTO users (name, email, password_hash, role) VALUES (:name, :email, :hash, 'organizer')
                 ON CONFLICT (lower(email)) DO NOTHING RETURNING id"
            );
            $stmt->execute(['name' => $name, 'email' => $email, 'hash' => $passwordHash]);
            $id = $stmt->fetchColumn();
            if ($id === false) {
                $this->db->commit();
                return null;
            }

            $club = $this->db->prepare('INSERT INTO clubs (name, organizer_user_id) VALUES (:name, :organizer)');
            $club->execute(['name' => $clubName, 'organizer' => (int)$id]);
            $this->db->commit();
            return (int)$id;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** @return array<string,mixed>|null */
    public function clubOf(int $organizerUserId): ?array
    {
        $stmt = $this->db->prepare('SELECT id, name, description FROM clubs WHERE organizer_user_id = :id');
        $stmt->execute(['id' => $organizerUserId]);
        return $stmt->fetch() ?: null;
    }
}
