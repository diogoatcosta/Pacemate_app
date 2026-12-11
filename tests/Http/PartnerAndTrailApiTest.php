<?php
declare(strict_types=1);

namespace Tests\Http;

use Tests\Fixtures;
use Tests\HttpClient;
use Tests\TestCase;

/**
 * Assignment 3 — over real HTTP: (a) the Partner API v1 that TrailSense calls (API key, no session, no personal data),
 * (b) the screens' TrailSense endpoints, with TrailSense replaced by a stub server that can be switched off.
 */
final class PartnerAndTrailApiTest extends TestCase
{
    private const KEY = 'test-partner-key-0123456789';
    private static $server;
    private static $stub;
    private static string $base = '';
    private static string $modeFile = '';

    private function server(): string
    {
        if (self::$base !== '') return self::$base;
        $root = dirname(__DIR__, 2);
        $stubPort = random_int(40001, 45000);
        $port = random_int(45001, 50000);
        self::$modeFile = sys_get_temp_dir() . '/pm-trailsense-stub-mode';
        @unlink(sys_get_temp_dir() . '/pm-trailsense-stub-reports.json');
        file_put_contents(self::$modeFile, 'up');
        $null = [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']];
        self::$stub = proc_open([PHP_BINARY, '-S', "127.0.0.1:$stubPort", "$root/tests/fixtures/trailsense-stub/index.php"], $null, $p1, $root);
        $env = array_merge(getenv(), ['DB_NAME' => getenv('DB_NAME') ?: 'pacemate_test', 'PHP_CLI_SERVER_WORKERS' => '4',
            'TRAILSENSE_API_URL' => "http://127.0.0.1:$stubPort/api/v1", 'TRAILSENSE_API_KEY' => 'stub-ts-key-0123456789',
            'PARTNER_KEY_TRAILSENSE' => self::KEY, 'APP_PUBLIC_URL' => 'https://pacemate.example']);
        self::$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$root/public"], $null, $p2, $root, $env);
        register_shutdown_function(static function () {
            foreach ([self::$server, self::$stub] as $p) if (is_resource($p)) proc_terminate($p);
            @unlink(self::$modeFile);
        });
        for ($i = 0; $i < 50 && !(@fsockopen('127.0.0.1', $port) && @fsockopen('127.0.0.1', $stubPort)); $i++) usleep(100000);
        return self::$base = "http://127.0.0.1:$port";
    }

    private array $org;
    private int $club;
    private array $ana;

    public function setUp(): void
    {
        $this->server();
        file_put_contents(self::$modeFile, 'up');
        foreach (glob(sys_get_temp_dir() . '/pacemate-trailsense-cache/*.json') ?: [] as $f) @unlink($f);
        $this->org = Fixtures::user('Sofia Org', 'organizer', 'sofia@test.local');
        $this->club = Fixtures::club($this->org, 'Porto Running Community');
        $this->ana = Fixtures::user('Ana Runner', 'runner', 'ana@test.local');
    }

    /** GET with partner headers (raw stream, so we can send any header). */
    private function partner(string $query, array $headers): array
    {
        $ctx = stream_context_create(['http' => ['method' => 'GET', 'header' => implode("\r\n", $headers), 'ignore_errors' => true, 'timeout' => 10]]);
        $raw = (string)@file_get_contents(self::$base . '/api.php?route=/partner/v1/trail-runs' . $query, false, $ctx);
        preg_match('#HTTP/\S+ (\d+)#', $http_response_header[0] ?? '', $m);
        return [(int)($m[1] ?? 0), json_decode($raw, true) ?? [], implode("\n", $http_response_header ?? [])];
    }

    private function as(string $email): HttpClient
    {
        $c = new HttpClient($this->server());
        $this->assertSame(200, $c->login($email)['status']);
        return $c;
    }

    private function future(string $interval = '+2 days'): string
    {
        return (new \DateTimeImmutable($interval))->format('Y-m-d') . ' 09:00:00 Europe/Lisbon';
    }

    // ---------- Partner API v1 ----------

    public function testPartnerApiNeedsAValidKey(): void
    {
        [$st, $j] = $this->partner('&trail_id=3', []);
        $this->assertSame(401, $st);
        $this->assertSame(401, $j['error']['status']);
        $this->assertSame(403, $this->partner('&trail_id=3', ['Authorization: Bearer wrong-wrong-wrong-wrong'])[0]);
        $this->assertSame(200, $this->partner('&trail_id=3', ['Authorization: Bearer ' . self::KEY])[0]);
        $this->assertSame(200, $this->partner('&trail_id=3', ['X-API-Key: ' . self::KEY])[0], 'header fallback');
    }

    public function testPartnerApiListsOnlyUpcomingPublishedTrailRunsWithoutPersonalData(): void
    {
        $run = Fixtures::activity($this->club, ['title' => 'Castelo Trail Run', 'at' => $this->future(), 'trail_id' => 3, 'trail_name' => 'Trilho do Castelo', 'cap' => 10]);
        Fixtures::register($run, $this->ana);
        Fixtures::activity($this->club, ['title' => 'Other trail', 'at' => $this->future(), 'trail_id' => 2, 'trail_name' => 'Trilho dos Romanos']);
        Fixtures::activity($this->club, ['title' => 'Road run', 'at' => $this->future()]);
        Fixtures::activity($this->club, ['title' => 'Cancelled', 'at' => $this->future(), 'trail_id' => 3, 'trail_name' => 'Trilho do Castelo', 'status' => 'cancelled']);
        Fixtures::activity($this->club, ['title' => 'Past', 'at' => $this->future('-2 days'), 'trail_id' => 3, 'trail_name' => 'Trilho do Castelo']);

        [$st, $j, $headers] = $this->partner('&trail_id=3', ['Authorization: Bearer ' . self::KEY]);
        $this->assertSame(200, $st);
        $this->assertSame(['Castelo Trail Run'], array_column($j['data'], 'title'));
        $r = $j['data'][0];
        $this->assertSame(9, $r['spots_left']);
        $this->assertSame(['id' => 3, 'name' => 'Trilho do Castelo'], $r['trail']);
        $this->assertSame("https://pacemate.example/index.php?run=$run", $r['link']);
        $this->assertSame('1', $j['api_version']);
        $raw = json_encode($j);
        $this->assertFalse(str_contains($raw, 'Ana Runner') || str_contains($raw, '@test.local'), 'no names or e-mails');
        $this->assertFalse(stripos($headers, 'Set-Cookie') !== false, 'no session for partners');
        $this->assertSame(2, $this->partner('', ['Authorization: Bearer ' . self::KEY])[1]['count'], 'all trails when trail_id is omitted');
    }

    public function testPartnerApiValidatesParameters(): void
    {
        foreach (['&trail_id=abc', '&trail_id=-1', '&limit=0', '&limit=51'] as $q) {
            [$st, $j] = $this->partner($q, ['Authorization: Bearer ' . self::KEY]);
            $this->assertSame(400, $st, $q);
            $this->assertTrue(is_string($j['error']['message']), $q);
        }
    }

    // ---------- the screens' TrailSense endpoints ----------

    public function testTrailPickerIsForOrganizersAndShowsTrailSenseTrails(): void
    {
        $this->assertSame(403, $this->as('ana@test.local')->get('/trailsense/trails&q=castelo')['status']);
        $r = $this->as('sofia@test.local')->get('/trailsense/trails&q=castelo');
        $this->assertSame(200, $r['status']);
        $this->assertTrue($r['body']['available']);
        $this->assertTrue(in_array('Trilho do Castelo', array_column($r['body']['items'], 'name'), true));
    }

    public function testOrganizerPublishesATrailRunAndRunnersSeeTheTrailSenseVerdict(): void
    {
        $sofia = $this->as('sofia@test.local');
        $r = $sofia->post('/activities', ['title' => 'Castelo Trail Run', 'scheduledAt' => (new \DateTimeImmutable('+2 days 09:00'))->format(DATE_ATOM),
            'city' => 'Valongo', 'location' => 'Trail start', 'distanceKm' => 5.8, 'paceMin' => '6:30', 'paceMax' => '7:30',
            'level' => 'intermediate', 'capacity' => 15, 'trailId' => 3]);
        $this->assertSame(201, $r['status']);
        $this->assertSame('Trilho do Castelo', $r['body']['activity']['trail']['name']);
        $id = $r['body']['activity']['id'];
        $c = $this->as('ana@test.local')->get("/activities/$id/conditions");
        $this->assertSame(200, $c['status']);
        $this->assertSame('ok', $c['body']['conditions']['state']);
        $this->assertSame('Go prepared', $c['body']['conditions']['verdict']['title']);
    }

    public function testWhenTrailSenseIsDownTheRunStillOpensAndConditionsSaySo(): void
    {
        $id = Fixtures::activity($this->club, ['at' => $this->future(), 'trail_id' => 3, 'trail_name' => 'Trilho do Castelo']);
        file_put_contents(self::$modeFile, 'down');
        $ana = $this->as('ana@test.local');
        $this->assertSame(200, $ana->get("/activities/$id")['status'], 'details do not depend on TrailSense');
        $c = $ana->get("/activities/$id/conditions");
        $this->assertSame(200, $c['status']);
        $this->assertSame('unavailable', $c['body']['conditions']['state']);
        $this->assertSame(503, $this->as('sofia@test.local')->post('/activities', ['title' => 'X', 'scheduledAt' => (new \DateTimeImmutable('+3 days'))->format(DATE_ATOM),
            'city' => 'Valongo', 'location' => 'Start', 'distanceKm' => 5, 'paceMin' => '6:00', 'paceMax' => '7:00', 'level' => 'beginner',
            'capacity' => 5, 'trailId' => 2])['status']);
    }

    public function testRunnerReportsAfterTheRunEndToEndThroughTheStub(): void
    {
        $id = Fixtures::activity($this->club, ['at' => $this->future('-1 day'), 'trail_id' => 3, 'trail_name' => 'Trilho do Castelo']);
        Fixtures::register($id, $this->ana);
        $ana = $this->as('ana@test.local');
        $this->assertTrue($ana->get("/activities/$id")['body']['activity']['canReportTrail']);
        $r = $ana->post("/activities/$id/trail-report", ['condition' => 'muddy', 'note' => 'Slippery']);
        $this->assertSame(200, $r['status']);
        $this->assertSame('sent', $r['body']['report']['status']);
        $stored = json_decode((string)file_get_contents(sys_get_temp_dir() . '/pm-trailsense-stub-reports.json'), true);
        $this->assertSame('Ana R. · Porto Running Community', $stored["pm-a$id-u{$this->ana['id']}"]['reporter_name']);
        // CSRF rule still applies to the new POST (regression): a form post is refused
        $this->assertSame(415, $ana->request('POST', "/activities/$id/trail-report", null, 'condition=good', 'application/x-www-form-urlencoded')['status']);
    }
}
