<?php
declare(strict_types=1);

namespace Tests\Integration;

use Tests\Env;
use Tests\Fixtures;
use Tests\TestCase;

/** US05 + US06: My Running and the participation summary. "Now" is Tue 10 Nov 2026. */
final class ProgressTest extends TestCase
{
    private Env $env;
    private array $ana;
    private array $org;
    private int $club;

    public function setUp(): void
    {
        $this->env = new Env();
        $this->ana = Fixtures::user('Ana Runner');
        $this->org = Fixtures::user('Sofia Org', 'organizer');
        $this->club = Fixtures::club($this->org);
    }

    private function past(string $title, string $at, float $km, ?bool $attended, string $status = 'published'): int
    {
        $id = Fixtures::activity($this->club, ['title' => $title, 'at' => $at, 'km' => $km, 'status' => $status]);
        $reg = Fixtures::register($id, $this->ana);
        if ($attended !== null) Fixtures::attend($reg, $attended, $this->org);
        return $id;
    }

    private function running(): array { return $this->env->progress->forRunner($this->ana, Fixtures::now()); }

    public function testEmptyHistoryHasZeroedSummary(): void
    {
        $r = $this->running();
        $this->assertSame([], $r['upcoming']);
        $this->assertSame([], $r['past']);
        $this->assertSame(0, $r['summary']['joined']);
        $this->assertNull($r['summary']['attendanceRate'], 'no checked runs yet: no percentage to show');
        $this->assertSame(0.0, $r['summary']['kmThisMonth']);
        $this->assertCount(6, $r['summary']['monthly']);
    }

    public function testUpcomingAndPastAreSplitByTime(): void
    {
        $this->past('Future', '2026-11-12 19:00 Europe/Lisbon', 5, null);
        $this->past('Old', '2026-11-02 19:00 Europe/Lisbon', 6, true);
        $r = $this->running();
        $this->assertSame(['Future'], array_column($r['upcoming'], 'title'));
        $this->assertSame(['Old'], array_column($r['past'], 'title'));
    }

    public function testAttendanceStatesAreAttendedMissedAndPending(): void
    {
        $this->past('Went', '2026-11-02 19:00 Europe/Lisbon', 5, true);
        $this->past('Skipped', '2026-11-03 19:00 Europe/Lisbon', 5, false);
        $this->past('Not checked', '2026-11-04 19:00 Europe/Lisbon', 5, null);
        $past = $this->running()['past'];
        $this->assertSame(['Not checked', 'Skipped', 'Went'], array_column($past, 'title'), 'most recent first');
        $states = array_column($past, 'attendance', 'title');
        ksort($states);
        $this->assertSame(['Not checked' => 'pending', 'Skipped' => 'missed', 'Went' => 'attended'], $states);
    }

    public function testSummaryNumbers(): void
    {
        $this->past('Went 1', '2026-11-02 19:00 Europe/Lisbon', 5, true);
        $this->past('Went 2', '2026-11-04 19:00 Europe/Lisbon', 7.5, true);
        $this->past('Skipped', '2026-11-05 19:00 Europe/Lisbon', 5, false);
        $this->past('Not checked', '2026-11-06 19:00 Europe/Lisbon', 5, null);
        $this->past('Upcoming', '2026-11-14 09:00 Europe/Lisbon', 10, null);
        $s = $this->running()['summary'];
        $this->assertSame(5, $s['joined'], 'every active registration');
        $this->assertSame(2, $s['attended']);
        $this->assertSame(67, $s['attendanceRate'], '2 of 3 checked runs; the unchecked one is not held against the runner');
        $this->assertSame(12.5, $s['kmThisMonth'], 'only attended runs count');
    }

    public function testKilometresAreGroupedByMonthAndOnlyAttendedRunsCount(): void
    {
        $this->past('Nov', '2026-11-02 19:00 Europe/Lisbon', 6, true);
        $this->past('Oct A', '2026-10-20 19:00 Europe/Lisbon', 8, true);
        $this->past('Oct B', '2026-10-05 19:00 Europe/Lisbon', 4, true);
        $this->past('Oct missed', '2026-10-06 19:00 Europe/Lisbon', 30, false);
        $this->past('Aug', '2026-08-15 19:00 Europe/Lisbon', 10, true);
        $this->past('Too old', '2026-04-15 19:00 Europe/Lisbon', 21, true);
        $by = array_column($this->running()['summary']['monthly'], 'km', 'month');
        $this->assertSame(['2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'], array_keys($by));
        $this->assertSame(['2026-06' => 0.0, '2026-07' => 0.0, '2026-08' => 10.0, '2026-09' => 0.0, '2026-10' => 12.0, '2026-11' => 6.0], $by);
    }

    public function testCancelledRunsAreFlaggedAndNeverCounted(): void
    {
        $this->past('Cancelled soon', '2026-11-13 19:00 Europe/Lisbon', 5, null, 'cancelled');
        $this->past('Cancelled earlier', '2026-11-03 19:00 Europe/Lisbon', 9, true, 'cancelled');
        $r = $this->running();
        $this->assertSame(['cancelled'], array_column($r['upcoming'], 'status'), 'the runner is told it was cancelled');
        $this->assertSame([], $r['past'], 'cancelled runs are not part of history');
        $this->assertSame(0, $r['summary']['joined']);
        $this->assertSame(0.0, $r['summary']['kmThisMonth']);
    }

    public function testCancelledRegistrationsAreIgnored(): void
    {
        $id = Fixtures::activity($this->club, ['at' => '2026-11-13 19:00 Europe/Lisbon']);
        Fixtures::register($id, $this->ana, 'cancelled');
        $this->assertSame([], $this->running()['upcoming']);
        $this->assertSame(0, $this->running()['summary']['joined']);
    }

    public function testRunsWithoutAttendanceNeverCountAsKilometres(): void
    {
        $this->past('Unchecked', '2026-11-03 19:00 Europe/Lisbon', 12, null);
        $this->assertSame(0.0, $this->running()['summary']['kmThisMonth']);
    }

    public function testOtherRunnersDataIsNotMixedIn(): void
    {
        $bruno = Fixtures::user('Bruno Runner');
        $id = Fixtures::activity($this->club, ['at' => '2026-11-03 19:00 Europe/Lisbon', 'km' => 9.0]);
        Fixtures::attend(Fixtures::register($id, $bruno), true, $this->org);
        $this->assertSame(0, $this->running()['summary']['attended']);
    }

    public function testOrganizersHaveNoRunningHistory(): void
    {
        $this->assertAppError(403, fn() => $this->env->progress->forRunner($this->org, Fixtures::now()));
    }
}
