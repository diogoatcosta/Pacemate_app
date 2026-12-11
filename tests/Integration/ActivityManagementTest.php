<?php
declare(strict_types=1);

namespace Tests\Integration;

use PaceMate\Core\AppException;
use Tests\Env;
use Tests\Fixtures;
use Tests\TestCase;

/** US07, US08, US11: organizers create, edit and cancel runs. */
final class ActivityManagementTest extends TestCase
{
    private Env $env;
    private array $org;
    private array $runner;
    private int $club;

    public function setUp(): void
    {
        $this->env = new Env();
        $this->org = Fixtures::user('Sofia Org', 'organizer');
        $this->club = Fixtures::club($this->org);
        $this->runner = Fixtures::user('Ana Runner');
    }

    private function form(array $o = []): array
    {
        return $o + ['title' => 'Sunset Run', 'description' => 'Easy', 'scheduledAt' => '2026-11-13T18:30:00+00:00', 'city' => 'Porto',
            'location' => 'Park gate', 'distanceKm' => 7.5, 'paceMin' => '5:45', 'paceMax' => '6:15', 'level' => 'beginner', 'capacity' => 12];
    }

    public function testCreatedRunIsSavedAndVisibleToRunners(): void
    {
        $view = $this->env->activities->create($this->org, $this->form(), Fixtures::now());
        $this->assertSame('Sunset Run', $view['title']);
        $this->assertSame('5:45–6:15', $view['paceLabel']);
        $this->assertSame($this->club, $view['club']['id'], 'belongs to the organizer club');
        $titles = array_column($this->env->activities->discover($this->runner, [], Fixtures::now())['items'], 'title');
        $this->assertSame(['Sunset Run'], $titles);
    }

    public function testInvalidFormCreatesNothing(): void
    {
        $e = $this->assertAppError(422, fn() => $this->env->activities->create($this->org, $this->form(['capacity' => 0, 'distanceKm' => -2]), Fixtures::now()));
        $this->assertTrue(isset($e->fields()['capacity'], $e->fields()['distanceKm']));
        $this->assertSame(0, (int)Fixtures::scalar('SELECT COUNT(*) FROM activities'));
    }

    public function testRunnersCannotCreateRuns(): void
    {
        $this->assertAppError(403, fn() => $this->env->activities->create($this->runner, $this->form(), Fixtures::now()));
        $this->assertSame(0, (int)Fixtures::scalar('SELECT COUNT(*) FROM activities'));
    }

    public function testEditingUpdatesTheRun(): void
    {
        $id = $this->env->activities->create($this->org, $this->form(), Fixtures::now())['id'];
        $view = $this->env->activities->update($this->org, $id, $this->form(['title' => 'Renamed', 'capacity' => 30]), Fixtures::now());
        $this->assertSame('Renamed', $view['title']);
        $this->assertSame(30, $view['capacity']);
    }

    public function testCapacityCannotGoBelowRegisteredRunners(): void
    {
        $id = $this->env->activities->create($this->org, $this->form(['capacity' => 10]), Fixtures::now())['id'];
        foreach (['A', 'B', 'C'] as $n) Fixtures::register($id, Fixtures::user("Runner $n"));
        $e = $this->assertAppError(422, fn() => $this->env->activities->update($this->org, $id, $this->form(['capacity' => 2]), Fixtures::now()));
        $this->assertTrue(isset($e->fields()['capacity']));
        $this->assertSame(10, (int)Fixtures::scalar('SELECT capacity FROM activities WHERE id = :i', ['i' => $id]));
        $this->env->activities->update($this->org, $id, $this->form(['capacity' => 3]), Fixtures::now()); // exactly the registered number is fine
    }

    public function testAnOrganizerCannotEditAnotherClubsRun(): void
    {
        $id = $this->env->activities->create($this->org, $this->form(), Fixtures::now())['id'];
        $rival = Fixtures::user('Rui Rival', 'organizer');
        Fixtures::club($rival, 'Rival Club');
        $this->assertAppError(403, fn() => $this->env->activities->update($rival, $id, $this->form(['title' => 'Hacked']), Fixtures::now()));
        $this->assertAppError(403, fn() => $this->env->activities->cancel($rival, $id, Fixtures::now()));
        $this->assertSame('Sunset Run', Fixtures::scalar('SELECT title FROM activities WHERE id = :i', ['i' => $id]));
    }

    public function testCancellingHidesTheRunFromDiscoverButKeepsRegistrations(): void
    {
        $id = $this->env->activities->create($this->org, $this->form(), Fixtures::now())['id'];
        $this->env->registrations->register($this->runner, $id, Fixtures::now());
        $view = $this->env->activities->cancel($this->org, $id, Fixtures::now());
        $this->assertSame('cancelled', $view['status']);
        $this->assertSame([], $this->env->activities->discover($this->runner, [], Fixtures::now())['items']);
        $this->assertSame(1, (int)Fixtures::scalar("SELECT COUNT(*) FROM registrations WHERE status = 'registered'"), 'registration kept as history');
    }

    public function testCancelledRunsCannotBeEditedOrJoined(): void
    {
        $id = $this->env->activities->create($this->org, $this->form(), Fixtures::now())['id'];
        $this->env->activities->cancel($this->org, $id, Fixtures::now());
        $this->assertAppError(409, fn() => $this->env->activities->update($this->org, $id, $this->form(), Fixtures::now()));
        $this->assertAppError(409, fn() => $this->env->registrations->register($this->runner, $id, Fixtures::now()));
    }

    public function testCancellingTwiceIsHarmless(): void
    {
        $id = $this->env->activities->create($this->org, $this->form(), Fixtures::now())['id'];
        $this->env->activities->cancel($this->org, $id, Fixtures::now());
        $this->assertSame('cancelled', $this->env->activities->cancel($this->org, $id, Fixtures::now())['status']);
    }

    public function testClubOverviewCountsAndFillRate(): void
    {
        $a = Fixtures::activity($this->club, ['cap' => 10, 'title' => 'A']);
        $b = Fixtures::activity($this->club, ['cap' => 10, 'title' => 'B']);
        Fixtures::activity($this->club, ['status' => 'cancelled', 'title' => 'C']);
        $past = Fixtures::activity($this->club, ['at' => '2026-11-08 10:00 Europe/Lisbon', 'title' => 'Past']);
        foreach (['x', 'y', 'z', 'w', 'v'] as $n) Fixtures::register($a, Fixtures::user("R $n"));
        $r1 = Fixtures::register($past, $this->runner);
        Fixtures::attend($r1, true, $this->org);

        $overview = $this->env->activities->clubOverview($this->org, Fixtures::now());
        $this->assertSame(2, $overview['stats']['upcomingRuns'], 'cancelled and past runs do not count');
        $this->assertSame(5, $overview['stats']['registrations']);
        $this->assertSame(25, $overview['stats']['fillRate'], '5 of 20 places');
        $this->assertSame(1, $overview['stats']['attended']);
        $this->assertCount(4, $overview['activities']);
    }

    public function testRunnerCannotOpenTheOrganizerOverview(): void
    {
        $this->assertAppError(403, fn() => $this->env->activities->clubOverview($this->runner, Fixtures::now()));
    }
}
