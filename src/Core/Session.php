<?php
declare(strict_types=1);

namespace PaceMate\Core;

/** Secure PHP session: HttpOnly + SameSite cookie, id regenerated on login. */
final class Session
{
    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }
        session_cache_limiter('');          // keep our own Cache-Control header (PHP would overwrite it)
        session_name('pacemate');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS']),
        ]);
        session_start();
    }

    public static function userId(): ?int
    {
        $id = $_SESSION['user_id'] ?? null;
        return $id ? (int)$id : null;
    }

    public static function login(int $userId): void
    {
        session_regenerate_id(true);
        $_SESSION = ['user_id' => $userId];
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function get(string $key, mixed $default = null): mixed { return $_SESSION[$key] ?? $default; }
    public static function set(string $key, mixed $value): void { $_SESSION[$key] = $value; }
}
