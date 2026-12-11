<?php
declare(strict_types=1);

namespace PaceMate\Controllers;

use Closure;
use DateTimeImmutable;
use PaceMate\Core\AppException;
use PaceMate\Core\Session;
use PaceMate\Services\AuthService;

/** Shared helpers: who is logged in, what time is it, which id was asked for. */
abstract class Controller
{
    /** @param Closure():DateTimeImmutable $clock injected so tests can fake "now" */
    public function __construct(protected readonly AuthService $auth, protected readonly Closure $clock) {}

    /**
     * Authentication + role check, always on the server (never trust the browser).
     * @return array<string,mixed>
     */
    protected function user(?string $role = null): array
    {
        $id = Session::userId();
        $user = $id === null ? null : $this->auth->userById($id);
        if ($user === null) {
            throw AppException::unauthorized();
        }
        if ($role !== null && $user['role'] !== $role) {
            throw AppException::forbidden($role === 'organizer'
                ? 'Only organizers can do this.' : 'Only runners can do this.');
        }
        return $user;
    }

    protected function now(): DateTimeImmutable
    {
        return ($this->clock)();
    }

    /** @param array<string,string> $params */
    protected function id(array $params, string $key = 'id'): int
    {
        return ctype_digit((string)($params[$key] ?? '')) ? (int)$params[$key] : 0;
    }
}
