<?php
declare(strict_types=1);

namespace Tests\Integration;

use Tests\Env;
use Tests\Fixtures;
use Tests\TestCase;

/** US04: register and cancel, capacity and duplicates. */
final class RegistrationTest extends TestCase
{
    private Env $env;
    private array $runner;
    private array $org;
    private int $club;

    public function setUp(): void
    {
        $this->env = new Env();
        $this->runner = Fixtures::user('Ana Runner');
        $this->org = Fixtures::user('Sofia Org', 'organizer');
        $this->club = Fixtures::club($this->org);
    }

    private function active(int $activityId): int
    {
        return (int)Fixtures::scalar("SELECT COUNT(*) FROM registrations WHERE activity_id = :a AND status = 'registered'", ['a' => $activityId]);
    }

    public function testRegisteringSavesTheRegistrationAndUpdatesPlaces(): void
    {
        $id = Fixtures::activity($this->club, ['cap' => 5]);
        $this->env->registrations->register($this->runner, $id, Fixtures::now());
        $this->assertSame(1, $this->active($id), 'saved in the database');
        $view = $this->env->activities->details($this->runner, $id, Fixtures::now());
        $this->assertSame(4, $view['spotsLeft']);
        $this->assertTrue($view['isRegistered']);
        $this->assertFalse($view['canRegister'], 'cannot register twice');
    }

    public function testFullRunRejectsRegistration(): void
    {
        $id = Fixtures::activity($this->club, ['cap' => 1]);
        Fixtures::register($id, Fixtures::user('First'));
        $e = $this->assertAppError(409, fn() => $this->env->registrations->register($this->runner, $id, Fixtures::now()));
        $this->assertSame('This run is full.', $e->getMessage());
        $this->assertSame(1, $this->active($id), 'capacity not exceeded');
    }

    public function testLastPlaceCanBeTaken(): void
    {
        $id = Fixtures::activity($this->club, ['cap' => 2]);
        Fixtures::register($id, Fixtures::user('First'));
        $this->env->registrations->register($this->runner, $id, Fixtures::now());
        $this->assertSame(2, $this->active($id));
    }

    public function testDuplicateRegistrationIsRejected(): void
    {
        $id = Fixtures::activity($this->club);
        $this->env->registrations->register($this->runner, $id, Fixtures::now());
        $e = $this->assertAppError(409, fn() => $this->env->registrations->register($this->runner, $id, Fixtures::now()));
        $this->assertSame('You are already registered.', $e->getMessage());
        $this->assertSame(1, $this->active($id));
    }

    public function testCancellingFreesThePlaceAndKeepsHistory(): void
    {
        $id = Fixtures::activity($this->club, ['cap' => 3]);
        $this->env->registrations->register($this->runner, $id, Fixtures::now());
        $this->env->registrations->cancel($this->runner, $id, Fixtures::now());
        $this->assertSame(0, $this->active($id));
        $this->assertSame(1, (int)Fixtures::scalar("SELECT COUNT(*) FROM registrations WHERE status = 'cancelled' AND cancelled_at IS NOT NULL"), 'the row stays as history');
        $this->assertSame(3, $this->env->activities->details($this->runner, $id, Fixtures::now())['spotsLeft']);
    }

    public function testRunnerCanJoinAgainAfterCancelling(): void
    {
        $id = Fixtures::activity($this->club);
        $this->env->registrations->register($this->runner, $id, Fixtures::now());
        $this->env->registrations->cancel($this->runner, $id, Fixtures::now());
        $this->env->registrations->register($this->runner, $id, Fixtures::now());
        $this->assertSame(1, $this->active($id));
        $this->assertSame(2, (int)Fixtures::scalar('SELECT COUNT(*) FROM registrations'), 'old cancelled row + new active row');
    }

    public function testCancellingWithoutARegistrationIsAClearError(): void
    {
        $id = Fixtures::activity($this->club);
        $e = $this->assertAppError(409, fn() => $this->env->registrations->cancel($this->runner, $id, Fixtures::now()));
        $this->assertSame('You are not registered for this run.', $e->getMessage());
    }

    public function testCannotRegisterForCancelledOrStartedRuns(): void
    {
        $cancelled = Fixtures::activity($this->club, ['status' => 'cancelled']);
        $started = Fixtures::activity($this->club, ['at' => '2026-11-10 11:00 Europe/Lisbon']);
        $this->assertAppError(409, fn() => $this->env->registrations->register($this->runner, $cancelled, Fixtures::now()));
        $this->assertAppError(409, fn() => $this->env->registrations->register($this->runner, $started, Fixtures::now()));
        $this->assertSame(0, (int)Fixtures::scalar('SELECT COUNT(*) FROM registrations'));
    }

    public function testCannotCancelAfterTheRunStarted(): void
    {
        $id = Fixtures::activity($this->club, ['at' => '2026-11-10 11:00 Europe/Lisbon']);
        Fixtures::register($id, $this->runner);
        $this->assertAppError(409, fn() => $this->env->registrations->cancel($this->runner, $id, Fixtures::now()));
        $this->assertSame(1, $this->active($id), 'history is not rewritten');
    }

    public function testUnknownRunIsNotFound(): void
    {
        $this->assertAppError(404, fn() => $this->env->registrations->register($this->runner, 424242, Fixtures::now()));
    }

    public function testOrganizersCannotRegister(): void
    {
        $id = Fixtures::activity($this->club);
        $this->assertAppError(403, fn() => $this->env->registrations->register($this->org, $id, Fixtures::now()));
    }

    public function testRunnersAreTheOnlyOnesWhoCanCancelRegistrations(): void
    {
        $id = Fixtures::activity($this->club);
        $this->assertAppError(403, fn() => $this->env->registrations->cancel($this->org, $id, Fixtures::now()));
    }

    public function testOneRunnerCannotCancelAnotherRunnersRegistration(): void
    {
        $id = Fixtures::activity($this->club);
        $other = Fixtures::user('Other Runner');
        Fixtures::register($id, $other);
        $this->assertAppError(409, fn() => $this->env->registrations->cancel($this->runner, $id, Fixtures::now()));
        $this->assertSame(1, $this->active($id), "Other Runner's place is untouched");
    }
}
