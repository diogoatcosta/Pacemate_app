<?php
declare(strict_types=1);

/**
 * Assignment 3 — end-to-end check of the integration with BOTH systems running (local or online).
 *   php tests/e2e/cross_system.php <PaceMate base URL> <TrailSense base URL>
 *   e.g. php tests/e2e/cross_system.php http://localhost:8001 http://localhost:8000
 * Uses the demo accounts of both apps. It CREATES data (one trail run, one trail report): run it on demo data only.
 * Each step prints ✓ or ✗; exit code 0 = the whole combined flow works.
 */
require __DIR__ . '/../support/HttpClient.php';

[$pm, $ts] = [rtrim($argv[1] ?? 'http://localhost:8001', '/'), rtrim($argv[2] ?? 'http://localhost:8000', '/')];
$fail = 0;
$step = function (string $name, bool $ok, string $detail = '') use (&$fail): void {
    echo ($ok ? "  \033[32m✓\033[0m " : "  \033[31m✗\033[0m ") . $name . ($detail !== '' ? "  — $detail" : '') . "\n";
    if (!$ok) $fail++;
};
$tsGet = function (string $path, ?string $jar = null) use ($ts): array {
    $ch = curl_init($ts . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HEADER => true]);
    if ($jar !== null) curl_setopt_array($ch, [CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar]);
    $raw = (string)curl_exec($ch);
    $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$st, substr($raw, $hs), substr($raw, 0, $hs)];
};
$tsLogin = function () use ($ts): string {
    $jar = tempnam(sys_get_temp_dir(), 'ts');
    $ch = curl_init("$ts/index.php?r=login");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 20]);
    $html = (string)curl_exec($ch);
    preg_match('/name="_csrf" value="([^"]+)"/', $html, $m);
    curl_setopt_array($ch, [CURLOPT_URL => "$ts/index.php?r=login.submit", CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['_csrf' => html_entity_decode($m[1] ?? ''), 'email' => 'joana@trailsense.pt', 'password' => 'trailsense123'])]);
    curl_exec($ch);
    curl_close($ch);
    return $jar;   // cookie jar file with the TrailSense session
};

echo "PaceMate:   $pm\nTrailSense: $ts\n\n1) Organizer publishes a trail run on a TrailSense trail (PaceMate → TrailSense: GET /trails/{id})\n";
// PaceMate may be served from its public/ folder (php -S -t public) or from the project root (FEUP).
$ch = curl_init("$pm/api.php?route=/auth/me");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
curl_exec($ch);
$pmApi = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 404 ? "$pm/public" : $pm;
$sofia = new Tests\HttpClient($pmApi);
$step('organizer logged in to PaceMate', $sofia->login('sofia.organizer@example.com', 'pacemate123')['status'] === 200);
$title = 'E2E Trail Run ' . date('His');
$r = $sofia->post('/activities', ['title' => $title, 'scheduledAt' => (new DateTimeImmutable('+3 days 09:00'))->format(DATE_ATOM),
    'city' => 'Valongo', 'location' => 'Trilho dos Romanos start', 'distanceKm' => 4.1, 'paceMin' => '6:00', 'paceMax' => '7:00',
    'level' => 'intermediate', 'capacity' => 12, 'trailId' => 2]);
$run = $r['body']['activity'] ?? [];
$step('run created (201)', $r['status'] === 201, 'status ' . $r['status'] . ' ' . ($r['body']['message'] ?? ''));
$step('trail name came from TrailSense', ($run['trail']['name'] ?? '') === 'Trilho dos Romanos', (string)($run['trail']['name'] ?? '-'));

echo "\n2) Runner sees TrailSense's risk verdict for the run window (PaceMate → TrailSense: GET /trails/{id}/conditions)\n";
$ana = new Tests\HttpClient($pmApi);
$step('runner logged in to PaceMate', $ana->login('ana.runner@example.com', 'pacemate123')['status'] === 200);
$c = $ana->get('/activities/' . ($run['id'] ?? 0) . '/conditions')['body']['conditions'] ?? [];
$step('conditions state ok', ($c['state'] ?? '') === 'ok', ($c['state'] ?? '-') . ' ' . ($c['message'] ?? ''));
$step('verdict has a level and a title', in_array($c['level'] ?? '', ['ok', 'caution', 'warning', 'unknown'], true) && ($c['verdict']['title'] ?? '') !== '',
    ($c['level'] ?? '-') . ' · ' . ($c['verdict']['title'] ?? '-'));

echo "\n3) Hikers see the club run on the TrailSense trail page (TrailSense → PaceMate: GET /partner/v1/trail-runs)\n";
$cookie = $tsLogin();
[$st, $html] = $tsGet('/index.php?r=trail&id=2', $cookie);
$step('trail page loads', $st === 200, "HTTP $st");
$step('PaceMate section is on the page', str_contains($html, 'Club trail runs here · PaceMate'));
$step('the new run is listed (TrailSense caches 5 min: an older answer may hide it)', str_contains($html, htmlspecialchars($title)));

echo "\n4) After a trail run, a runner reports the trail condition (PaceMate → TrailSense: POST /trails/{id}/reports, API key)\n";
$past = null;
foreach ($ana->get('/me/running')['body']['past'] ?? [] as $p) {
    if (($p['trail']['id'] ?? null) === 3) { $past = $p; break; }
}
$step('runner has a past trail run on trail 3', $past !== null);
$note = 'E2E check ' . date('H:i:s') . ': slippery after the rain';
$rep = $past ? $ana->post('/activities/' . $past['id'] . '/trail-report', ['condition' => 'muddy', 'note' => $note]) : ['status' => 0, 'body' => []];
$status = $rep['body']['report']['status'] ?? '-';
$step('report delivered to TrailSense (or already sent before)', $rep['status'] === 200 && $status === 'sent', ($rep['body']['message'] ?? '') . " [$status]");
[$st, $body] = $tsGet('/api/v1/trails/3');
$reports = json_decode($body, true)['data']['recent_reports'] ?? [];
$step('TrailSense API lists a PaceMate report on trail 3', in_array('pacemate', array_column($reports, 'source'), true));
[$st, $html] = $tsGet('/index.php?r=trail&id=3', $cookie);
$step('hikers see it on the trail page, marked "via PaceMate"', str_contains($html, 'via PaceMate'));

echo "\n5) Security between systems\n";
$ch = curl_init("$ts/api/v1/trails/3/reports");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}', CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_TIMEOUT => 10]);
curl_exec($ch);
$step('TrailSense refuses a report without a key (401)', curl_getinfo($ch, CURLINFO_HTTP_CODE) === 401);
$ch = curl_init("$pmApi/api.php?route=/partner/v1/trail-runs");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$step('PaceMate refuses the partner API without a key (401)', $code === 401, "HTTP $code");

echo $fail === 0 ? "\nAll cross-system checks passed.\n" : "\n$fail check(s) failed.\n";
exit($fail === 0 ? 0 : 1);
