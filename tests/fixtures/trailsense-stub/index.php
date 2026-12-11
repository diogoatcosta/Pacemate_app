<?php
// Test double of the TrailSense API v1 for tests/Http/PartnerAndTrailApiTest.php (never deployed: tests/ is blocked).
// Serves the answers recorded from the real TrailSense. Mode file: up | down (HTTP 503). Stores POSTed reports in a temp file.
$mode = trim((string)@file_get_contents(sys_get_temp_dir() . '/pm-trailsense-stub-mode')) ?: 'up';
$log = sys_get_temp_dir() . '/pm-trailsense-stub-reports.json';
header('Content-Type: application/json');
$path = preg_replace('#^/index\.php#', '', (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($mode === 'down') { http_response_code(503); exit('{"error":{"status":503,"message":"Maintenance"}}'); }
$fx = fn(string $n) => (string)file_get_contents(__DIR__ . "/../trailsense-$n.json");
if ($_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('#^/api/v1/trails/(\d+)/reports$#', $path)) {
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer stub-ts-key-0123456789') { http_response_code(401); exit('{"error":{"status":401,"message":"Missing API key."}}'); }
    $in = json_decode((string)file_get_contents('php://input'), true);
    $all = json_decode((string)@file_get_contents($log), true) ?: [];
    $replay = isset($all[$in['external_id']]);
    $all[$in['external_id']] ??= ['id' => count($all) + 1] + $in;
    file_put_contents($log, json_encode($all));
    http_response_code($replay ? 200 : 201);
    exit(json_encode(['data' => $all[$in['external_id']] + ['source' => 'pacemate', 'replayed' => $replay]]));
}
echo match (true) {
    (bool)preg_match('#^/api/v1/trails/\d+/conditions$#', $path) => $fx('conditions'),
    (bool)preg_match('#^/api/v1/trails/\d+$#', $path) => $fx('trail'),
    $path === '/api/v1/trails' => $fx('trails'),
    default => (function () { http_response_code(404); return '{"error":{"status":404,"message":"Unknown endpoint."}}'; })(),
};
