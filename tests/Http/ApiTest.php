<?php
declare(strict_types=1);

namespace Tests\Http;

use Tests\Fixtures;
use Tests\HttpClient;
use Tests\TestCase;

/**
 * End-to-end API tests: a real PHP web server + the real database, talking JSON like the browser does.
 * Real clock here, so the data is created relative to "now".
 */
final class ApiTest extends TestCase
{
    private static $server;
    private static string $base = '';

    /** Started once for the whole class (see the first test), stopped when PHP exits. */
    private function server(): string
    {
        if (self::$base !== '') return self::$base;
        $port = random_int(20000, 40000);
        $root = dirname(__DIR__, 2);
        $env = array_merge(getenv(), ['DB_NAME' => getenv('DB_NAME') ?: 'pacemate_test', 'PHP_CLI_SERVER_WORKERS' => '8']);
        self::$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$root/public"], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes, $root, $env);
        register_shutdown_function(static function () { if (is_resource(self::$server)) proc_terminate(self::$server); });
        for ($i = 0; $i < 50; $i++) {                       // wait until it answers
            if (@fsockopen('127.0.0.1', $port)) break;
            usleep(100000);
        }
        return self::$base = "http://127.0.0.1:$port";
    }

    private HttpClient $anon;
    private array $org;
    private int $club;

    public function setUp(): void
    {
        $this->anon = new HttpClient($this->server());
        $this->org = Fixtures::user('Sofia Org', 'organizer', 'sofia@test.local');
        $this->club = Fixtures::club($this->org, 'Porto Running Community');
        Fixtures::user('Ana Runner', 'runner', 'ana@test.local');
    }

    private function as(string $email): HttpClient
    {
        $c = new HttpClient($this->server());
        $r = $c->login($email);
        $this->assertSame(200, $r['status'], "login as $email");
        return $c;
    }

    public function testAnonymousVisitorsCannotUseTheApi(): void
    {
        foreach (['/activities', '/me/running', '/organizer/club'] as $route) {
            $this->assertSame(401, $this->anon->get($route)['status'], $route);
        }
        $this->assertSame(401, $this->anon->post('/activities/1/registrations')['status']);
    }

    public function testLoginSetsASessionAndMeReturnsTheUser(): void
    {
        $c = new HttpClient($this->server());
        $r = $c->login('ana@test.local');
        $this->assertSame('runner', $r['body']['user']['role']);
        $this->assertSame('Ana Runner', $c->get('/auth/me')['body']['user']['name']);
        $this->assertFalse(str_contains($r['raw'], 'password'), 'no password data in the answer');
        $c->post('/auth/logout');
        $this->assertNull($c->get('/auth/me')['body']['user'], 'logged out');
        $this->assertSame(401, $c->get('/activities')['status']);
    }

    public function testWrongCredentialsGiveTheSameMessageForUnknownEmailAndWrongPassword(): void
    {
        $a = $this->anon->login('ana@test.local', 'wrong');
        $b = (new HttpClient($this->server()))->login('ghost@test.local', 'wrong');
        $this->assertSame(401, $a['status']);
        $this->assertSame($a['body']['message'], $b['body']['message'], 'does not reveal which emails exist');
    }

    public function testTooManyFailedLoginsAreThrottled(): void
    {
        $c = new HttpClient($this->server());
        for ($i = 0; $i < 5; $i++) $c->login('ana@test.local', 'nope');
        $this->assertSame(429, $c->login('ana@test.local', 'secret123')['status'], 'even the right password waits');
    }

    public function testRegisteringCreatesARunnerAndLogsIn(): void
    {
        $c = new HttpClient($this->server());
        $r = $c->post('/auth/register', ['name' => 'New Runner', 'email' => 'new@test.local', 'password' => 'supersecret']);
        $this->assertSame(201, $r['status']);
        $this->assertSame('runner', $r['body']['user']['role']);
        $this->assertSame(200, $c->get('/activities')['status']);
        $dup = (new HttpClient($this->server()))->post('/auth/register', ['name' => 'X', 'email' => 'NEW@test.local', 'password' => 'supersecret']);
        $this->assertSame(409, $dup['status']);
    }

    public function testOrganizerSignupCreatesAClubAndCanOpenItsDashboard(): void
    {
        $c = new HttpClient($this->server());
        $r = $c->post('/auth/register', ['name' => 'New Organizer', 'email' => 'new-org@test.local', 'password' => 'supersecret',
            'role' => 'organizer', 'clubName' => 'River Runners']);
        $this->assertSame(201, $r['status']);
        $this->assertSame('organizer', $r['body']['user']['role']);
        $this->assertSame('River Runners', $r['body']['user']['club']['name']);
        $this->assertSame('River Runners', $c->get('/organizer/club')['body']['club']['name']);
    }

    public function testOrganizerSignupWithoutAClubNameIsRejected(): void
    {
        $r = $this->anon->post('/auth/register', ['name' => 'New Organizer', 'email' => 'new-org@test.local', 'password' => 'supersecret', 'role' => 'organizer']);
        $this->assertSame(422, $r['status']);
        $this->assertTrue(isset($r['body']['errors']['clubName']));
        $this->assertSame(0, (int)Fixtures::scalar('SELECT COUNT(*) FROM users WHERE email = :e', ['e' => 'new-org@test.local']));
    }

    public function testRegistrationValidationReturnsFieldMessages(): void
    {
        $r = $this->anon->post('/auth/register', ['name' => '', 'email' => 'bad', 'password' => '1']);
        $this->assertSame(422, $r['status']);
        $this->assertTrue(isset($r['body']['errors']['email'], $r['body']['errors']['password']));
    }

    public function testFormPostsAreRejectedAsCsrfProtection(): void
    {
        $r = $this->anon->request('POST', '/auth/login', null, 'email=ana@test.local&password=secret123', 'application/x-www-form-urlencoded');
        $this->assertSame(415, $r['status']);
    }

    public function testSecurityHeadersAreSent(): void
    {
        $r = $this->anon->get('/auth/me');
        $this->assertSame('nosniff', $r['headers']['x-content-type-options'] ?? '');
        $this->assertTrue(str_contains($r['headers']['content-security-policy'] ?? '', "script-src 'self'"));
        $this->assertSame('no-store', $r['headers']['cache-control'] ?? '');
    }

    public function testUnknownRoutesAndWrongMethods(): void
    {
        $c = $this->as('ana@test.local');
        $this->assertSame(404, $c->get('/does-not-exist')['status']);
        $this->assertSame(404, $c->get('/activities/999999')['status']);
        $this->assertSame(404, $c->get('/activities/abc')['status']);
        $this->assertSame(405, $c->request('PUT', '/auth/me', [])['status']);
    }

    public function testRolesAreEnforcedOnTheServer(): void
    {
        $runner = $this->as('ana@test.local');
        $org = $this->as('sofia@test.local');
        $run = Fixtures::activity($this->club);
        $this->assertSame(403, $runner->get('/organizer/club')['status']);
        $this->assertSame(403, $runner->post('/activities', ['title' => 'x'])['status']);
        $this->assertSame(403, $runner->patch("/activities/$run", ['title' => 'x'])['status']);
        $this->assertSame(403, $runner->get("/activities/$run/participants")['status']);
        $this->assertSame(403, $runner->post("/activities/$run/cancel")['status']);
        $this->assertSame(403, $org->post("/activities/$run/registrations")['status'], 'organizers cannot register');
        $this->assertSame(403, $org->get('/me/running')['status']);
    }

    public function testAnOrganizerCannotTouchAnotherClubsRun(): void
    {
        $rival = Fixtures::user('Rui Rival', 'organizer', 'rui@test.local');
        $rivalClub = Fixtures::club($rival, 'Rival Club');
        $mine = Fixtures::activity($this->club, ['title' => 'Mine']);
        $theirs = Fixtures::activity($rivalClub, ['title' => 'Theirs']);
        $sofia = $this->as('sofia@test.local');
        $this->assertSame(403, $sofia->patch("/activities/$theirs", ['title' => 'Hacked'])['status']);
        $this->assertSame(403, $sofia->post("/activities/$theirs/cancel")['status']);
        $this->assertSame(403, $sofia->get("/activities/$theirs/participants")['status']);
        $this->assertSame(403, $sofia->put("/activities/$theirs/attendance", ['records' => []])['status']);
        $this->assertSame('Theirs', Fixtures::scalar('SELECT title FROM activities WHERE id = :i', ['i' => $theirs]));
        $this->assertSame(200, $sofia->get("/activities/$mine/participants")['status']);
    }

    public function testCriticalRunnerFlowFromBrowsingToMyRunning(): void
    {
        $ana = $this->as('ana@test.local');
        $run = Fixtures::activity($this->club, ['title' => 'Evening 8K', 'at' => date('c', time() + 2 * 86400), 'cap' => 5]);

        $list = $ana->get('/activities')['body'];
        $this->assertSame(['Evening 8K'], array_column($list['items'], 'title'));
        $this->assertTrue($list['items'][0]['canRegister']);

        $joined = $ana->post("/activities/$run/registrations");
        $this->assertSame(200, $joined['status']);
        $this->assertTrue($joined['body']['activity']['isRegistered']);
        $this->assertSame(4, $joined['body']['activity']['spotsLeft']);

        $this->assertSame(409, $ana->post("/activities/$run/registrations")['status'], 'duplicate');
        $mine = $ana->get('/me/running')['body'];
        $this->assertSame(['Evening 8K'], array_column($mine['upcoming'], 'title'));
        $this->assertSame(1, $mine['summary']['joined']);

        $left = $ana->delete("/activities/$run/registrations/me");
        $this->assertSame(5, $left['body']['activity']['spotsLeft']);
        $this->assertSame([], $ana->get('/me/running')['body']['upcoming']);
    }

    public function testCriticalOrganizerFlowFromCreatingToRecordingAttendance(): void
    {
        $sofia = $this->as('sofia@test.local');
        $ana = $this->as('ana@test.local');

        $bad = $sofia->post('/activities', ['title' => '']);
        $this->assertSame(422, $bad['status']);
        $this->assertTrue(isset($bad['body']['errors']['title']));

        $created = $sofia->post('/activities', ['title' => 'Riverside 6K', 'description' => '', 'scheduledAt' => date('c', time() + 3 * 86400),
            'city' => 'Porto', 'location' => 'Ribeira', 'distanceKm' => 6, 'paceMin' => '5:45', 'paceMax' => '6:15', 'level' => 'beginner', 'capacity' => 10]);
        $this->assertSame(201, $created['status']);
        $id = $created['body']['activity']['id'];

        $this->assertSame(200, $ana->post("/activities/$id/registrations")['status']);
        $people = $sofia->get("/activities/$id/participants")['body']['participants'];
        $this->assertSame(['Ana Runner'], array_column($people, 'name'));

        $saved = $sofia->put("/activities/$id/attendance", ['records' => [['userId' => $people[0]['userId'], 'attended' => true]]]);
        $this->assertSame(true, $saved['body']['participants'][0]['attended']);
        $this->assertSame(1, $sofia->get('/organizer/club')['body']['stats']['attended']);

        $edited = $sofia->patch("/activities/$id", ['title' => 'Riverside 6K+', 'scheduledAt' => $created['body']['activity']['startsAt'], 'city' => 'Porto', 'location' => 'Ribeira',
            'distanceKm' => 6, 'paceMin' => '5:45', 'paceMax' => '6:15', 'level' => 'beginner', 'capacity' => 10]);
        $this->assertSame('Riverside 6K+', $edited['body']['activity']['title']);

        $sofia->post("/activities/$id/cancel");
        $this->assertSame([], $ana->get('/activities')['body']['items'], 'cancelled runs leave Discover');
        $this->assertSame('cancelled', $ana->get('/me/running')['body']['upcoming'][0]['status'], 'but the runner is told');
    }

    public function testFiltersWorkThroughTheApi(): void
    {
        $ana = $this->as('ana@test.local');
        Fixtures::activity($this->club, ['title' => 'Porto easy', 'city' => 'Porto', 'level' => 'beginner', 'at' => date('c', time() + 86400)]);
        Fixtures::activity($this->club, ['title' => 'Gaia hard', 'city' => 'Gaia', 'level' => 'advanced', 'at' => date('c', time() + 86400)]);
        $this->assertSame(['Gaia hard'], array_column($ana->get('/activities&city=Gaia')['body']['items'], 'title'));
        $this->assertSame(['Porto easy'], array_column($ana->get('/activities&level=beginner')['body']['items'], 'title'));
        $this->assertSame([], $ana->get('/activities&city=Porto&level=advanced')['body']['items']);
        $this->assertSame(2, count($ana->get('/activities&city=%27%3BDROP')['body']['items']), 'garbage filter is ignored');
    }

    public function testTextIsStoredAsTypedAndEscapedByTheBrowserLayer(): void
    {
        $xss = '<img src=x onerror=alert(1)>';
        $sofia = $this->as('sofia@test.local');
        $r = $sofia->post('/activities', ['title' => $xss, 'description' => '', 'scheduledAt' => date('c', time() + 86400), 'city' => 'Porto', 'location' => 'x',
            'distanceKm' => 5, 'paceMin' => '5:00', 'paceMax' => '6:00', 'level' => 'beginner', 'capacity' => 5]);
        $this->assertSame($xss, $r['body']['activity']['title'], 'JSON keeps the text; assets/js/ui.js esc() makes it harmless in HTML (tested in tests/js)');
    }

    public function testTheLastPlaceGoesToExactlyOneRunnerEvenWhenManyClickAtOnce(): void
    {
        $base = $this->server();
        $run = Fixtures::activity($this->club, ['title' => 'Race for the place', 'cap' => 3, 'at' => date('c', time() + 86400)]);
        $emails = [];
        for ($i = 1; $i <= 10; $i++) $emails[] = Fixtures::user("Racer $i", 'runner', "racer$i@test.local")['email'];

        $startAt = microtime(true) + 1.5;
        $procs = [];
        foreach ($emails as $email) {
            $procs[] = proc_open([PHP_BINARY, __DIR__ . '/../support/client.php', $base, $email, (string)$run, (string)$startAt],
                [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes, null, array_merge(getenv(), []));
            $outs[] = $pipes[1];
        }
        $codes = array_map(fn($o) => trim((string)stream_get_contents($o)), $outs);
        foreach ($procs as $p) proc_close($p);

        $counts = array_count_values($codes);
        $this->assertSame(3, $counts['200'] ?? 0, 'exactly 3 succeed: ' . json_encode($counts));
        $this->assertSame(7, $counts['409'] ?? 0, 'the others are told the run is full: ' . json_encode($counts));
        $this->assertSame(3, (int)Fixtures::scalar("SELECT COUNT(*) FROM registrations WHERE activity_id = :a AND status = 'registered'", ['a' => $run]), 'capacity never exceeded');
    }
}
