<?php
declare(strict_types=1);

namespace PaceMate\Services;

use DateTimeImmutable;
use PaceMate\Core\AppException;
use PaceMate\Domain\TrailRunWindow;
use PaceMate\Integrations\TrailSenseClient;
use PaceMate\Repositories\RegistrationRepository;
use PaceMate\Repositories\TrailReportRepository;

/**
 * Assignment 3 — everything PaceMate does with TrailSense (docs/INTEGRATION.md):
 *  1. organizers attach a TrailSense trail to a run (checked against TrailSense, name stored as a snapshot);
 *  2. anyone looking at an upcoming trail run sees TrailSense's risk verdict for the run window;
 *  3. after the run, participants and the organizer send a trail condition report to TrailSense.
 * TrailSense being slow or down never breaks PaceMate: (1) asks to try again, (2) shows a message, (3) keeps the report and retries.
 */
final class TrailService
{
    public const CONDITIONS = ['good', 'muddy', 'obstacle', 'overgrown', 'closed'];

    public function __construct(
        private readonly TrailSenseClient $trailsense,
        private readonly RegistrationRepository $registrations,
        private readonly TrailReportRepository $reports,
    ) {}

    public function webUrl(int $trailId): string
    {
        return $this->trailsense->trailWebUrl($trailId);
    }

    /**
     * Organizer's trail picker.
     * @return array{available:bool,items:list<array<string,mixed>>,message:string}
     */
    public function search(string $q): array
    {
        $r = $this->trailsense->searchTrails(trim($q));
        if (!$r->ok || !is_array($r->data['data'] ?? null)) {
            return ['available' => false, 'items' => [], 'message' => 'TrailSense is not answering right now. You can publish the run without a trail.'];
        }
        $items = [];
        foreach ($r->data['data'] as $t) {
            if (!is_int($t['id'] ?? null) || !is_string($t['name'] ?? null)) {
                continue;                                    // contract: skip items we cannot use
            }
            $items[] = ['id' => $t['id'], 'name' => $t['name'], 'region' => (string)($t['region'] ?? ''),
                'distanceKm' => (float)($t['distance_km'] ?? 0), 'ascentM' => (int)($t['elevation_gain_m'] ?? 0),
                'difficulty' => (string)($t['difficulty'] ?? '')];
        }
        return ['available' => true, 'items' => array_slice($items, 0, 20), 'message' => ''];
    }

    /**
     * Turns the trail id sent by the browser into [trailId, trailName] checked with TrailSense.
     * Unchanged trail on edit = no call (TrailSense may be down and the organizer only fixes a typo).
     * @param array<string,mixed>|null $current the activity row when editing
     * @return array{trailId:?int,trailName:?string}
     */
    public function resolve(?int $trailId, ?array $current = null): array
    {
        if ($trailId === null) {
            return ['trailId' => null, 'trailName' => null];
        }
        if ($current !== null && (int)($current['trail_id'] ?? 0) === $trailId) {
            return ['trailId' => $trailId, 'trailName' => (string)$current['trail_name']];
        }
        $r = $this->trailsense->trail($trailId);
        if ($r->ok && is_string($r->data['data']['name'] ?? null)) {
            return ['trailId' => $trailId, 'trailName' => mb_substr($r->data['data']['name'], 0, 150)];
        }
        if ($r->status === 404) {
            throw AppException::validation(['trailId' => 'This trail does not exist on TrailSense. Pick another one.']);
        }
        throw new AppException('TrailSense is not answering, so the trail cannot be checked. Try again in a minute or publish without a trail.', 503);
    }

    /**
     * Risk verdict for an upcoming trail run, from TrailSense.
     * @param array<string,mixed> $activity as ActivityService::present() returns it
     * @return array<string,mixed>
     */
    public function conditions(array $activity, DateTimeImmutable $now): array
    {
        $trail = $activity['trail'] ?? null;
        if ($trail === null) {
            return ['state' => 'no-trail', 'message' => 'This run is not on a TrailSense trail.'];
        }
        $startsAt = new DateTimeImmutable($activity['startsAt']);
        $base = ['trail' => $trail, 'source' => 'TrailSense'];
        if ($activity['status'] === 'cancelled') {
            return $base + ['state' => 'not-needed', 'message' => 'This run was cancelled.'];
        }
        if ($startsAt <= $now) {
            return $base + ['state' => 'not-needed', 'message' => 'Conditions are shown before the run starts.'];
        }
        $w = TrailRunWindow::for($startsAt, (float)$activity['distanceKm'], (int)$activity['paceMax']);
        $r = $this->trailsense->conditions($trail['id'], $w['date'], $w['start'], $w['duration']);
        if (!$r->ok) {
            return $base + ['state' => $r->status === 404 ? 'trail-missing' : 'unavailable', 'window' => $w,
                'message' => $r->status === 404 ? 'This trail is no longer on TrailSense.'
                    : 'TrailSense is not answering right now. Check the weather before you go.'];
        }
        $d = $r->data['data'] ?? [];
        $level = in_array($d['overall'] ?? null, ['ok', 'caution', 'warning', 'unknown'], true) ? $d['overall'] : 'unknown';
        $factors = [];
        foreach (is_array($d['factors'] ?? null) ? $d['factors'] : [] as $f) {
            if (!is_array($f) || !is_string($f['label'] ?? null)) {
                continue;
            }
            $factors[] = ['label' => $f['label'], 'status' => (string)($f['status'] ?? 'unknown'),
                'observed' => (string)($f['observed'] ?? ''), 'precaution' => (string)($f['precaution'] ?? ''),
                'rule' => is_string($f['rule']['name'] ?? null) ? $f['rule']['name'] : ''];
        }
        // Most important first: warning, caution, then the rest.
        $rank = ['warning' => 0, 'caution' => 1, 'unknown' => 2, 'pending' => 3, 'ok' => 4];
        usort($factors, fn($a, $b) => ($rank[$a['status']] ?? 5) <=> ($rank[$b['status']] ?? 5));
        return $base + [
            'state' => 'ok', 'window' => $w, 'level' => $level, 'complete' => (bool)($d['complete'] ?? false),
            'verdict' => ['title' => (string)($d['verdict']['title'] ?? ucfirst($level)), 'reason' => (string)($d['verdict']['reason'] ?? '')],
            'sunset' => is_string($d['sunset'] ?? null) ? $d['sunset'] : null,
            'factors' => array_slice($factors, 0, 6),
            'link' => is_string($d['trail']['link'] ?? null) ? $d['trail']['link'] : $trail['url'],
        ];
    }

    /** The viewer's report for this run, for the details sheet. @return array<string,mixed>|null */
    public function myReport(int $activityId, int $userId): ?array
    {
        $r = $this->reports->find($activityId, $userId);
        return $r === null ? null : ['condition' => $r['condition'], 'note' => $r['note'], 'status' => $r['status']];
    }

    /** Who may report: the club organizer, or a runner still registered (not marked absent) — from start to +7 days. */
    public function canReport(array $activity, array $user, DateTimeImmutable $now): bool
    {
        if (($activity['trail'] ?? null) === null || $activity['status'] === 'cancelled'
            || !TrailRunWindow::canReport(new DateTimeImmutable($activity['startsAt']), $now)) {
            return false;
        }
        return $activity['isOwner'] || ($user['role'] === 'runner' && $this->registrations->isRegistered($activity['id'], (int)$user['id']));
    }

    /**
     * Saves the report here, then sends it to TrailSense. If TrailSense is down the report stays "pending"
     * and the same request later retries it; the stable external_id means TrailSense never stores it twice.
     * @param array<string,mixed> $activity presented activity (with club name)
     * @return array{report:array<string,mixed>,message:string}
     */
    public function report(array $activity, array $user, array $input, DateTimeImmutable $now): array
    {
        if (($activity['trail'] ?? null) === null) {
            throw AppException::conflict('This run is not on a TrailSense trail.');
        }
        if (!$this->canReport($activity, $user, $now)) {
            throw AppException::forbidden('Only runners who took part (or the organizer) can report, from the start of the run until 7 days after.');
        }
        $condition = (string)($input['condition'] ?? '');
        $note = trim((string)($input['note'] ?? ''));
        $errors = [];
        if (!in_array($condition, self::CONDITIONS, true)) {
            $errors['condition'] = 'Choose how the trail was.';
        }
        if (mb_strlen($note) > 300) {
            $errors['note'] = 'The note can have at most 300 characters.';
        }
        if ($errors) {
            throw AppException::validation($errors);
        }
        $activityId = (int)$activity['id'];
        $userId = (int)$user['id'];
        $saved = $this->reports->savePending($activityId, $userId, (int)$activity['trail']['id'], $condition, $note,
            "pm-a{$activityId}-u{$userId}");
        if ($saved['status'] === 'sent') {
            return ['report' => $this->myReport($activityId, $userId), 'message' => 'You already sent a report for this run.'];
        }
        $r = $this->trailsense->sendReport((int)$saved['trail_id'], [
            'condition' => $saved['condition'], 'note' => $saved['note'], 'external_id' => $saved['external_id'],
            'reporter_name' => TrailRunWindow::reporterName((string)$user['name'], (string)$activity['club']['name']),
        ]);
        if ($r->ok) {
            $this->reports->markSent((int)$saved['id'], is_int($r->data['data']['id'] ?? null) ? $r->data['data']['id'] : null);
            return ['report' => $this->myReport($activityId, $userId), 'message' => 'Thanks! Hikers on TrailSense can now see your report.'];
        }
        error_log("[PaceMate] trail report {$saved['external_id']} not delivered: {$r->status} {$r->message}");
        return ['report' => $this->myReport($activityId, $userId), 'message' => $r->unreachable()
            ? 'Saved. TrailSense is not reachable right now, tap "Send again" later.'
            : 'Saved here, but TrailSense refused it (' . $r->message . ').'];
    }
}
