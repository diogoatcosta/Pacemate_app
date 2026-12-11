<?php
declare(strict_types=1);

namespace PaceMate\Services;

use PaceMate\Core\AppException;
use PaceMate\Repositories\UserRepository;

final class AuthService
{
    private const DUMMY_HASH = '$2y$10$ANvtC3d1x228PdcXZKjPhuwG9iMhcxrw/jRdglPNVTNFaKA80cDLS';

    public function __construct(private readonly UserRepository $users) {}

    /** @return array<string,mixed> */
    public function register(string $name, string $email, string $password, string $role = 'runner', string $clubName = ''): array
    {
        $name = trim($name);
        $email = strtolower(trim($email));
        $role = trim($role);
        $clubName = trim($clubName);
        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Please enter your name (100 characters at most).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'Use at least 8 characters for your password.';
        } elseif (strlen($password) > 72) {
            $errors['password'] = 'The password is too long (72 characters at most).';
        }
        if (!in_array($role, ['runner', 'organizer'], true)) {
            $errors['role'] = 'Choose a valid account type.';
        } elseif ($role === 'organizer' && ($clubName === '' || mb_strlen($clubName) > 120)) {
            $errors['clubName'] = 'Enter your club name (120 characters at most).';
        }
        if ($errors) {
            throw AppException::validation($errors);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $id = $role === 'organizer'
            ? $this->users->createOrganizer($name, $email, $hash, $clubName)
            : $this->users->createRunner($name, $email, $hash);
        if ($id === null) {
            throw AppException::conflict('This email is already registered. Try logging in.');
        }
        return $this->publicUser($this->users->findById($id));
    }

    /** @return array<string,mixed>|null null = wrong email or password (same answer for both) */
    public function login(string $email, string $password): ?array
    {
        $row = $this->users->findForLogin(trim($email));
        if ($row === null) {
            password_verify($password, self::DUMMY_HASH); // same work for unknown emails: no user enumeration by timing
            return null;
        }
        if (!password_verify($password, $row['password_hash'])) {
            return null;
        }
        return $this->publicUser($row);
    }

    /** @return array<string,mixed>|null */
    public function userById(int $id): ?array
    {
        $row = $this->users->findById($id);
        return $row === null ? null : $this->publicUser($row);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> never includes the password hash */
    private function publicUser(array $row): array
    {
        $club = $row['role'] === 'organizer' ? $this->users->clubOf((int)$row['id']) : null;
        return [
            'id' => (int)$row['id'], 'name' => $row['name'], 'email' => $row['email'], 'role' => $row['role'],
            'club' => $club ? ['id' => (int)$club['id'], 'name' => $club['name']] : null,
        ];
    }
}
