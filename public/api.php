<?php
declare(strict_types=1);

/** JSON API front controller. Example: api.php?route=/activities/5 */
require __DIR__ . '/../src/bootstrap.php';

use PaceMate\App;
use PaceMate\Core\Database;
use PaceMate\Core\Http;
use PaceMate\Core\Request;
use PaceMate\Core\Session;

Http::securityHeaders();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    $request = Request::fromGlobals();
    // Partner API (Assignment 3): other systems authenticate with a key, so no session cookie is created.
    if (!str_starts_with($request->path, '/partner/')) {
        Session::start();
    }
    $router = App::router(Database::connect());
    [$status, $body] = $router->dispatch($request);
} catch (Throwable $e) {
    error_log((string)$e);
    $status = 500;
    $body = ['message' => 'Cannot connect to the database. Check config/config.local.php.'];
}

http_response_code($status);
echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
