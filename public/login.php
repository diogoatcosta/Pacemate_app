<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use PaceMate\Core\Http;
use PaceMate\Core\Session;

Http::securityHeaders();
header('Cache-Control: no-store');
Session::start();
if (Session::userId() !== null) {
    $run = $_GET['run'] ?? '';
    header('Location: index.php' . (is_string($run) && ctype_digit($run) ? '?run=' . $run : ''));
    exit;
}

require __DIR__ . '/../src/Views/login.php';
