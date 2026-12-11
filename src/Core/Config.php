<?php
declare(strict_types=1);

namespace PaceMate\Core;

/**
 * Configuration lookup. Order of precedence:
 *   1. environment variables (DB_HOST, DB_NAME, ...)
 *   2. config/config.local.php   (git-ignored, copy from config.example.php)
 *   3. src/config.local.php      (legacy location, still honoured)
 *   4. the defaults passed by the caller
 * Credentials are never stored in the repository.
 */
final class Config
{
    /** @var array<string,string>|null */
    private static ?array $local = null;

    public static function get(string $key, string $default = ''): string
    {
        $env = getenv($key);
        if ($env !== false && $env !== '') {
            return $env;
        }
        return (string)(self::local()[$key] ?? $default);
    }

    /** @return array<string,string> */
    private static function local(): array
    {
        if (self::$local === null) {
            self::$local = [];
            foreach ([__DIR__ . '/../../config/config.local.php', __DIR__ . '/../config.local.php'] as $file) {
                if (is_file($file)) {
                    $values = require $file;
                    self::$local = is_array($values) ? $values : [];
                    break;
                }
            }
        }
        return self::$local;
    }
}
