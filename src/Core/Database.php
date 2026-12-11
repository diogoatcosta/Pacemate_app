<?php
declare(strict_types=1);

namespace PaceMate\Core;

use PDO;
use PDOException;
use RuntimeException;

/** Single PDO connection per request. Always parameterised queries, exceptions on error. */
final class Database
{
    private static ?PDO $connection = null;

    public static function connect(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $host = Config::get('DB_HOST', 'localhost');
        $port = Config::get('DB_PORT', '5432');
        $name = Config::get('DB_NAME', 'pacemate');
        $user = Config::get('DB_USER', '');
        $pass = Config::get('DB_PASSWORD', '');
        $schema = Config::get('DB_SCHEMA', 'public');

        if (preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,62}\z/', $schema) !== 1) {
            throw new RuntimeException('Invalid DB_SCHEMA setting.');
        }

        try {
            // Empty user = PostgreSQL uses the operating-system user (the Homebrew default on a Mac).
            $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$name", $user === '' ? null : $user, $pass === '' ? null : $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $schemaExists = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = :schema)');
            $schemaExists->execute(['schema' => $schema]);
            if (!$schemaExists->fetchColumn()) {
                throw new RuntimeException('Configured DB_SCHEMA does not exist. Create it before using the app.');
            }
            $quotedSchema = '"' . $schema . '"';
            // Quote the one schema identifier so mixed-case names stay exact and cannot add search-path entries.
            $searchPath = $pdo->prepare("SELECT set_config('search_path', :schema, false)");
            $searchPath->execute(['schema' => $quotedSchema]);
            // Same time zone in PHP and PostgreSQL, so "today" and "this month" mean the same thing.
            $pdo->exec("SET TIME ZONE '" . str_replace("'", '', date_default_timezone_get()) . "'");
        } catch (PDOException $e) {
            error_log((string)$e);                       // details only in the server log
            throw new RuntimeException('Database connection failed.', 0, $e);
        }

        return self::$connection = $pdo;
    }

    /** Used by the tests to force a fresh connection after changing database settings. */
    public static function reset(): void
    {
        self::$connection = null;
    }
}
