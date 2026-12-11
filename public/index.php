<?php
declare(strict_types=1);

/** The app shell. Needs a session: anonymous visitors are sent to the login page. */
require __DIR__ . '/../src/bootstrap.php';

use PaceMate\Core\Database;
use PaceMate\Core\Http;
use PaceMate\Core\Session;
use PaceMate\Repositories\UserRepository;
use PaceMate\Services\AuthService;

Http::securityHeaders();
header('Cache-Control: no-store');

try {
    Session::start();
    $db = Database::connect();
    $id = Session::userId();
    $user = $id === null ? null : (new AuthService(new UserRepository($db)))->userById($id);
} catch (Throwable $e) {
    http_response_code(500);
    require __DIR__ . '/../src/Views/error.php';
    exit;
}

if ($user === null) {
    // Assignment 3: keep a run link from TrailSense (index.php?run=12) through the login page.
    $run = $_GET['run'] ?? '';
    header('Location: login.php' . (is_string($run) && ctype_digit($run) ? '?run=' . $run : ''));
    exit;
}

require __DIR__ . '/../src/Views/app.php';
