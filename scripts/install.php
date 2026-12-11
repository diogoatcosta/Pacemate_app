<?php
declare(strict_types=1);

/**
 * Installs or updates the database on a server where you cannot run psql or create databases
 * (alwaysdata, FEUP). Reads the same settings as the app: environment variables or config/config.local.php.
 *
 *   php scripts/install.php           create the tables if they are missing, apply migrations, load demo data if empty
 *   php scripts/install.php --seed    also reload the demo data (deletes the current data!)
 */
require __DIR__ . '/../src/bootstrap.php';

use PaceMate\Core\Database;

$root = dirname(__DIR__);
$pdo = Database::connect();
$hasTables = (bool)$pdo->query("SELECT to_regclass('users') IS NOT NULL")->fetchColumn();

if (!$hasTables) {
    echo "Creating tables ...\n";
    $pdo->exec((string)file_get_contents($root . '/db/schema.sql'));
} else {
    foreach (glob($root . '/db/migrations/*.sql') ?: [] as $file) {
        echo 'Applying migration ' . basename($file) . " (safe to repeat) ...\n";
        $pdo->exec((string)file_get_contents($file));
    }
}

$empty = (int)$pdo->query('SELECT count(*) FROM users')->fetchColumn() === 0;
if ($empty || in_array('--seed', $argv, true)) {
    echo "Loading demo data ...\n";
    $pdo->exec((string)file_get_contents($root . '/db/seed.sql'));
}

echo "Done. Demo logins (password pacemate123): ana.runner@example.com, sofia.organizer@example.com\n";
