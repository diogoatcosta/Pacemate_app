<?php
declare(strict_types=1);

/**
 * Loaded by every entry point (public/*.php and the tests).
 * Tiny PSR-4 style autoloader: PaceMate\Core\Database -> src/Core/Database.php
 * No Composer needed, which keeps deployment on the FEUP server trivial.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'PaceMate\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

date_default_timezone_set(PaceMate\Core\Config::get('APP_TZ', 'Europe/Lisbon'));
