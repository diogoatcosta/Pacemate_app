<?php
declare(strict_types=1);

namespace Tests\Integration;

use Tests\Env;
use Tests\Fixtures;
use Tests\TestCase;

/** US09 + US10: participants and attendance. */
final class AttendanceTest extends TestCase
{
    private Env $env;
    private array $org;
    private array $ana;
    private array $bruno;
    private int $activity;

    public function setUp(): void
    {
        $this->env = new Env();
        $this->org = Fixtures::user('Sofia Org', 'organizer');
        $club = Fixtures::club($this->org);
        $this->ana = Fixtures::user('Ana Runner');
        $this->bruno = Fixtures::user('Bruno Runner');
        $this->activity = Fixtures::activity($club, ['at' => '2026-11-09 19:00 Europe/Lisbon']);
        Fixtures::register($this->activity, $this->ana);
        Fixtures::register($this->activity, $this->bruno);
    }

    private function rows(): int { return (int)Fixtures::scalar('SELECT COUNT(*) FROM attendance'); }

    public function testParticipantListShowsRegisteredRunnersWithAttendanceState(): void
    {
        $list = $this->env->attendance->participants($this->org, $this->activity);
        $this->assertSame(['Ana Runner', 'Bruno Runner'], array_column($list, 'name'));
        $this->assertSame([null, null], array_column($list, 'attended'), 'registered is not the same as attended');
    }

    public function testCancelledRegistrationsAreNotListed(): void
    {
        Fixtures::register($this->activity, Fixtures::user('Left Early'), 'cancelled');
        $this->assertCount(2, $this->env->attendance->participants($this->org, $this->activity));
    }

    public function testRecordingAttendancePersists(): void
    {
        $this->env->attendance->record($this->org, $this->activity, [
            ['userId' => $this->ana['id'], 'attended' => true], ['userId' => $this->bruno['id'], 'attended' => false],
        ]);
        $list = $this->env->attendance->participants($this->org, $this->activity);
        $this->assertSame([true, false], array_column($list, 'attended'));
        $this->assertSame($this->org['id'], (int)Fixtures::scalar('SELECT recorded_by_user_id FROM attendance LIMIT 1'), 'who recorded it is saved');
    }

    public function testSavingTwiceNeverCreatesDuplicates(): void
    {
        $marks = [['userId' => $this->ana['id'], 'attended' => true]];
        $this->env->attendance->record($this->org, $this->activity, $marks);
        $this->env->attendance->record($this->org, $this->activity, $marks);
        $this->env->attendance->record($this->org, $this->activity, [['userId' => $this->ana['id'], 'attended' => false]]);
        $this->assertSame(1, $this->rows(), 'one record per registration');
        $this->assertSame(false, $this->env->attendance->participants($this->org, $this->activity)[0]['attended'], 'last value wins');
    }

    public function testAMarkCanBeCleared(): void
    {
        $this->env->attendance->record($this->org, $this->activity, [['userId' => $this->ana['id'], 'attended' => true]]);
        $this->env->attendance->record($this->org, $this->activity, [['userId' => $this->ana['id'], 'attended' => null]]);
        $this->assertSame(0, $this->rows());
    }

    public function testAttendanceOnlyForRegisteredRunners(): void
    {
        $stranger = Fixtures::user('Stranger');
        $this->assertAppError(422, fn() => $this->env->attendance->record($this->org, $this->activity, [['userId' => $stranger['id'], 'attended' => true]]));
    }

    public function testOneBadRecordRejectsTheWholeBatch(): void
    {
        $stranger = Fixtures::user('Stranger');
        $this->assertAppError(422, fn() => $this->env->attendance->record($this->org, $this->activity, [
            ['userId' => $this->ana['id'], 'attended' => true], ['userId' => $stranger['id'], 'attended' => true],
        ]));
        $this->assertSame(0, $this->rows(), 'nothing half-saved');
    }

    public function testCancelledRegistrationCannotBeMarked(): void
    {
        $left = Fixtures::user('Left Early');
        Fixtures::register($this->activity, $left, 'cancelled');
        $this->assertAppError(422, fn() => $this->env->attendance->record($this->org, $this->activity, [['userId' => $left['id'], 'attended' => true]]));
    }

    public function testInvalidPayloadIsRejected(): void
    {
        $this->assertAppError(422, fn() => $this->env->attendance->record($this->org, $this->activity, [['userId' => $this->ana['id'], 'attended' => 'yes']]));
        $this->assertAppError(422, fn() => $this->env->attendance->record($this->org, $this->activity, [['attended' => true]]));
    }

    public function testOnlyTheOwnerClubCanSeeOrRecord(): void
    {
        $other = Fixtures::user('Rui Other', 'organizer');
        Fixtures::club($other, 'Other Club');
        $this->assertAppError(403, fn() => $this->env->attendance->participants($other, $this->activity));
        $this->assertAppError(403, fn() => $this->env->attendance->record($other, $this->activity, [['userId' => $this->ana['id'], 'attended' => true]]));
        $this->assertAppError(403, fn() => $this->env->attendance->participants($this->ana, $this->activity), 'a runner is not an organizer');
        $this->assertSame(0, $this->rows());
    }

    public function testCancelledRunsCannotHaveAttendance(): void
    {
        $this->env->activities->cancel($this->org, $this->activity, Fixtures::now());
        $this->assertAppError(409, fn() => $this->env->attendance->record($this->org, $this->activity, [['userId' => $this->ana['id'], 'attended' => true]]));
    }

    public function testOrganizerCanRemoveAParticipantToFreeAPlace(): void
    {
        $this->env->attendance->removeParticipant($this->org, $this->activity, $this->bruno['id']);
        $this->assertCount(1, $this->env->attendance->participants($this->org, $this->activity));
        $this->assertAppError(404, fn() => $this->env->attendance->removeParticipant($this->org, $this->activity, $this->bruno['id']));
    }

    public function testUnknownRunIsNotFound(): void
    {
        $this->assertAppError(404, fn() => $this->env->attendance->participants($this->org, 99999));
    }
}
