<?php
declare(strict_types=1);

namespace PaceMate\Controllers;

use Closure;
use PaceMate\Core\Request;
use PaceMate\Core\Result;
use PaceMate\Services\ActivityService;
use PaceMate\Services\AttendanceService;
use PaceMate\Services\AuthService;

/** Everything an organizer does for their own club. Every method checks the role first. */
final class OrganizerController extends Controller
{
    public function __construct(
        AuthService $auth,
        Closure $clock,
        private readonly ActivityService $activities,
        private readonly AttendanceService $attendance,
    ) {
        parent::__construct($auth, $clock);
    }

    /** @return array<string,mixed> */
    public function club(): array
    {
        return $this->activities->clubOverview($this->user('organizer'), $this->now());
    }

    public function create(Request $req): Result
    {
        $activity = $this->activities->create($this->user('organizer'), $req->json, $this->now());
        return new Result(['activity' => $activity], 201);
    }

    /** @param array<string,string> $p @return array<string,mixed> */
    public function update(Request $req, array $p): array
    {
        return ['activity' => $this->activities->update($this->user('organizer'), $this->id($p), $req->json, $this->now())];
    }

    /** @param array<string,string> $p @return array<string,mixed> */
    public function cancel(Request $req, array $p): array
    {
        return ['activity' => $this->activities->cancel($this->user('organizer'), $this->id($p), $this->now())];
    }

    /** @param array<string,string> $p @return array<string,mixed> */
    public function participants(Request $req, array $p): array
    {
        $org = $this->user('organizer');
        return $this->participantsPayload($org, $this->id($p));
    }

    /** @param array<string,string> $p @return array<string,mixed> */
    public function recordAttendance(Request $req, array $p): array
    {
        $org = $this->user('organizer');
        $records = $req->input('records', []);
        $this->attendance->record($org, $this->id($p), is_array($records) ? $records : []);
        return $this->participantsPayload($org, $this->id($p));
    }

    /** @param array<string,string> $p @return array<string,mixed> */
    public function removeParticipant(Request $req, array $p): array
    {
        $org = $this->user('organizer');
        $this->attendance->removeParticipant($org, $this->id($p), $this->id($p, 'userId'));
        return $this->participantsPayload($org, $this->id($p));
    }

    /** @param array<string,mixed> $org @return array<string,mixed> */
    private function participantsPayload(array $org, int $activityId): array
    {
        return [
            'activity' => $this->activities->details($org, $activityId, $this->now()),
            'participants' => $this->attendance->participants($org, $activityId),
        ];
    }
}
