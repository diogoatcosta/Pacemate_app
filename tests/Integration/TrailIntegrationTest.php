<?php
declare(strict_types=1);

namespace Tests\Integration;

use Tests\Env;
use Tests\Fixtures;
use Tests\TestCase;

/**
 * Assignment 3 — PaceMate ⇄ TrailSense, service level, against a fake TrailSense that answers with recorded data
 * and can fail on purpose. Covers: data that must exist on the other side, the other side down or slow,
 * inconsistent data, retries without duplicates, permissions, and that old behaviour did not change.
 */
final class TrailIntegrationTest extends TestCase
{
    private Env $env;
    private array $org;
    private array $ana;
    private int $club;

    public function setUp(): void
    {
        $this->env = new Env();
        $this->org = Fixtures::user('Sofia Org', 'organizer');
        $this->club = Fixtures::club($this->org, 'Porto Running Community');
        $this->ana = Fixtures::user('Ana Maria Silva');
    }

    private function form(array $o = []): array
    {
        return $o + ['title' => 'Castelo Trail Run', 'description' => '', 'scheduledAt' => '2026-11-14T09:00:00+00:00', 'city' => 'Valongo',
            'location' => 'Trail start', 'distanceKm' => 5.8, 'paceMin' => '6:30', 'paceMax' => '7:30', 'level' => 'intermediate',
            'capacity' => 15, 'trailId' => 3];
    }

    /** A trail run that already happened (yesterday), with Ana registered. */
    private function pastTrailRun(): int
    {
        $id = Fixtures::activity($this->club, ['at' => '2026-11-09 09:00:00 Europe/Lisbon', 'trail_id' => 3, 'trail_name' => 'Trilho do Castelo']);
        Fixtures::register($id, $this->ana);
        return $id;
    }

    // ---------- 1. attaching a trail ----------

    public function testTheTrailNameComesFromTrailSenseNotFromTheBrowser(): void
    {
        $view = $this->env->activities->create($this->org, $this->form(['trailName' => 'Fake name <script>']), Fixtures::now());
        $this->assertSame(['id' => 3, 'name' => 'Trilho do Castelo', 'url' => 'https://trailsense.test/index.php?r=trail&id=3'], $view['trail']);
        $this->assertSame('GET', $this->env->trailsense->calls[0]['method']);
        $this->assertStringContains('/trails/3', $this->env->trailsense->calls[0]['url']);
    }

    public function testATrailThatDoesNotExistOnTrailSenseIsRefusedAndNothingIsSaved(): void
    {
        $this->env->trailsense->trailStatus[3] = 404;
        $e = $this->assertAppError(422, fn() => $this->env->activities->create($this->org, $this->form(), Fixtures::now()));
        $this->assertSame(['trailId'], array_keys($e->fields()));
        $this->assertSame(0, (int)Fixtures::scalar('SELECT COUNT(*) FROM activities'));
    }

    public function testWhenTrailSenseIsDownATrailRunCannotBePublishedButANormalRunCan(): void
    {
        $this->env->trailsense->mode = 'down';
        $this->assertAppError(503, fn() => $this->env->activities->create($this->org, $this->form(), Fixtures::now()));
        $this->assertSame(0, (int)Fixtures::scalar('SELECT COUNT(*) FROM activities'), 'no half-saved run');
        $view = $this->env->activities->create($this->org, $this->form(['trailId' => null]), Fixtures::now());
        $this->assertNull($view['trail'], 'runs without a trail never call TrailSense');
    }

    public function testEditingARunWithoutChangingItsTrailWorksEvenIfTrailSenseIsDown(): void
    {
        $id = $this->env->activities->create($this->org, $this->form(), Fixtures::now())['id'];
        $this->env->trailsense->mode = 'down';
        $view = $this->env->activities->update($this->org, $id, $this->form(['title' => 'Castelo Loop']), Fixtures::now());
        $this->assertSame('Castelo Loop', $view['title']);
        $this->assertSame('Trilho do Castelo', $view['trail']['name'], 'snapshot kept');
        $view = $this->env->activities->update($this->org, $id, $this->form(['trailId' => null]), Fixtures::now());
        $this->assertNull($view['trail'], 'removing the trail needs no TrailSense either');
    }

    public function testInvalidTrailIdIsAValidationError(): void
    {
        foreach (['abc', -3, 2.5, true] as $bad) {
            $this->assertAppError(422, fn() => $this->env->activities->create($this->org, $this->form(['trailId' => $bad]), Fixtures::now()),
                'trailId ' . var_export($bad, true));
        }
    }

    // ---------- 2. conditions before the run ----------

    public function testUpcomingTrailRunShowsTheTrailSenseVerdictMostImportantFactorFirst(): void
    {
        $a = $this->env->activities->create($this->org, $this->form(), Fixtures::now());
        $c = $this->env->trails->conditions($a, Fixtures::now());
        $this->assertSame('ok', $c['state']);
        $this->assertSame('caution', $c['level']);
        $this->assertSame('Go prepared', $c['verdict']['title']);
        $this->assertSame('caution', $c['factors'][0]['status'], 'caution before ok');
        $this->assertSame(['date' => '2026-11-14', 'start' => '09:00', 'duration' => 55], $c['window']);
        $this->assertStringContains('date=2026-11-14&start=09%3A00&duration=55', end($this->env->trailsense->calls)['url']);
    }

    public function testConditionsDegradeGracefullyWhenTrailSenseFailsOrTheTrailIsGone(): void
    {
        $a = $this->env->activities->create($this->org, $this->form(), Fixtures::now());
        foreach (['down', 'error', 'garbage'] as $mode) {
            $this->env->trailsense->mode = $mode;
            $this->assertSame('unavailable', $this->env->trails->conditions($a, Fixtures::now())['state'], $mode);
        }
        $this->env->trailsense->mode = 'up';
        $this->env->trailsense->trailStatus[3] = 404;
        $this->assertSame('trail-missing', $this->env->trails->conditions($a, Fixtures::now())['state'], 'deleted on the other side');
    }

    public function testNoConditionsCallForPastCancelledOrNonTrailRuns(): void
    {
        $past = $this->env->activities->details($this->ana, $this->pastTrailRun(), Fixtures::now());
        $this->assertSame('not-needed', $this->env->trails->conditions($past, Fixtures::now())['state']);
        $road = $this->env->activities->create($this->org, $this->form(['trailId' => null]), Fixtures::now());
        $this->assertSame('no-trail', $this->env->trails->conditions($road, Fixtures::now())['state']);
        $this->assertCount(0, array_filter($this->env->trailsense->calls, fn($c) => str_contains($c['url'], 'conditions')));
    }

    // ---------- 3. trail report after the run ----------

    public function testParticipantSendsAReportItReachesTrailSenseWithoutTheFullName(): void
    {
        $id = $this->pastTrailRun();
        $a = $this->env->activities->details($this->ana, $id, Fixtures::now());
        $this->assertTrue($a['canReportTrail']);
        $r = $this->env->trails->report($a, $this->ana, ['condition' => 'muddy', 'note' => ' Slippery descent '], Fixtures::now());
        $this->assertSame(['condition' => 'muddy', 'note' => 'Slippery descent', 'status' => 'sent'], $r['report']);
        $sent = json_decode((string)end($this->env->trailsense->calls)['body'], true);
        $this->assertSame("pm-a$id-u{$this->ana['id']}", $sent['external_id']);
        $this->assertSame('Ana S. · Porto Running Community', $sent['reporter_name']);
        $this->assertSame(100, (int)Fixtures::scalar('SELECT remote_id FROM trail_reports'));
    }

    public function testWhenTrailSenseIsDownTheReportIsKeptAndTheRetrySendsItOnceWithTheSameId(): void
    {
        $id = $this->pastTrailRun();
        $a = $this->env->activities->details($this->ana, $id, Fixtures::now());
        $this->env->trailsense->mode = 'down';
        $r = $this->env->trails->report($a, $this->ana, ['condition' => 'closed', 'note' => 'Landslide'], Fixtures::now());
        $this->assertSame('pending', $r['report']['status']);
        $this->assertStringContains('Send again', $r['message']);
        $this->env->trailsense->mode = 'up';
        // the retry ignores a different condition: what was saved first is what is sent
        $r = $this->env->trails->report($a, $this->ana, ['condition' => 'good'], Fixtures::now());
        $this->assertSame(['condition' => 'closed', 'note' => 'Landslide', 'status' => 'sent'], $r['report']);
        $ids = array_map(fn($c) => json_decode((string)$c['body'], true)['external_id'], array_filter($this->env->trailsense->calls, fn($c) => $c['method'] === 'POST'));
        $this->assertSame(1, count(array_unique($ids)), 'same external id on every attempt → TrailSense stores it once');
        $this->assertSame(1, (int)Fixtures::scalar('SELECT COUNT(*) FROM trail_reports'));
    }

    public function testASecondReportIsNotSentAgain(): void
    {
        $a = $this->env->activities->details($this->ana, $this->pastTrailRun(), Fixtures::now());
        $this->env->trails->report($a, $this->ana, ['condition' => 'good'], Fixtures::now());
        $calls = count($this->env->trailsense->calls);
        $r = $this->env->trails->report($a, $this->ana, ['condition' => 'muddy'], Fixtures::now());
        $this->assertStringContains('already sent', $r['message']);
        $this->assertSame($calls, count($this->env->trailsense->calls));
    }

    public function testOnlyParticipantsOrTheOrganizerReportAndOnlyAfterTheRun(): void
    {
        $id = $this->pastTrailRun();
        $stranger = Fixtures::user('Rui Stranger');
        $a = $this->env->activities->details($stranger, $id, Fixtures::now());
        $this->assertFalse($a['canReportTrail']);
        $this->assertAppError(403, fn() => $this->env->trails->report($a, $stranger, ['condition' => 'good'], Fixtures::now()));
        $orgView = $this->env->activities->details($this->org, $id, Fixtures::now());
        $this->assertSame('sent', $this->env->trails->report($orgView, $this->org, ['condition' => 'good'], Fixtures::now())['report']['status']);
        $future = $this->env->activities->create($this->org, $this->form(), Fixtures::now());
        $this->assertAppError(403, fn() => $this->env->trails->report($future, $this->org, ['condition' => 'good'], Fixtures::now()), 'before the run');
        $late = $this->env->activities->details($this->ana, $id, Fixtures::now()->modify('+8 days'));
        $this->assertFalse($late['canReportTrail'], 'more than 7 days later');
    }

    public function testReportValidation(): void
    {
        $a = $this->env->activities->details($this->ana, $this->pastTrailRun(), Fixtures::now());
        $e = $this->assertAppError(422, fn() => $this->env->trails->report($a, $this->ana, ['condition' => 'flooded', 'note' => str_repeat('x', 301)], Fixtures::now()));
        $this->assertSame(['condition', 'note'], array_keys($e->fields()));
        $this->assertSame(0, (int)Fixtures::scalar('SELECT COUNT(*) FROM trail_reports'));
    }

    // ---------- regression ----------

    public function testRunsWithoutATrailBehaveExactlyAsBefore(): void
    {
        $view = $this->env->activities->create($this->org, $this->form(['trailId' => null, 'city' => 'Porto']), Fixtures::now());
        $this->assertNull($view['trail']);
        $this->assertFalse($view['canReportTrail']);
        $this->assertNull($view['trailReport']);
        $this->assertCount(0, $this->env->trailsense->calls, 'TrailSense is never called for normal runs');
    }
}
