<?php
declare(strict_types=1);

namespace PaceMate\Services;

use DateTimeImmutable;
use PaceMate\Core\AppException;
use PaceMate\Domain\Catalog;
use PaceMate\Domain\MatchScore;
use PaceMate\Domain\Pace;
use PaceMate\Domain\RegistrationRules;
use PaceMate\Repositories\ActivityRepository;
use PaceMate\Repositories\RegistrationRepository;
use PaceMate\Repositories\UserRepository;

/** Browsing, filtering and managing activities (US01, US02, US03, US07, US08, US11). */
final class ActivityService
{
    public function __construct(
        private readonly ActivityRepository $activities,
        private readonly RegistrationRepository $registrations,
        private readonly UserRepository $users,
        private readonly ProfileService $profiles,
        private readonly ?TrailService $trails = null,   // Assignment 3: TrailSense integration
    ) {}

    /**
     * Discover list. Unknown filter values are ignored, never trusted.
     * @param array<string,mixed> $query raw query string values
     * @return array{items:list<array<string,mixed>>,cities:list<string>,profile:array<string,mixed>|null}
     */
    public function discover(array $user, array $query, DateTimeImmutable $now): array
    {
        $filters = $this->cleanFilters($query);
        $rows = $this->activities->search($filters, (int)$user['id'], $now);
        $profile = $user['role'] === 'runner' ? $this->profiles->get((int)$user['id']) : null;

        $items = array_map(fn(array $r) => $this->present($r, $user, $now, $profile), $rows);
        if (($query['sort'] ?? '') === 'match' && $profile !== null) {
            usort($items, fn($a, $b) => [$b['match']['score'], $a['startsAt']] <=> [$a['match']['score'], $b['startsAt']]);
        }
        return ['items' => $items, 'cities' => $this->activities->upcomingCities($now), 'profile' => $profile];
    }

    /** @return array<string,mixed> */
    public function details(array $user, int $id, DateTimeImmutable $now): array
    {
        $row = $this->activities->find($id, (int)$user['id']);
        $isOwner = $row !== null && (int)$row['organizer_user_id'] === (int)$user['id'];
        if ($row === null || ($row['status'] === 'draft' && !$isOwner)) {
            throw AppException::notFound('This run does not exist or is no longer available.');
        }
        $profile = $user['role'] === 'runner' ? $this->profiles->get((int)$user['id']) : null;
        $view = $this->present($row, $user, $now, $profile);
        $view['going'] = $this->registrations->goingNames($id);
        // Assignment 3: after a trail run, participants can tell TrailSense how the trail was.
        $view['canReportTrail'] = $this->trails !== null && $this->trails->canReport($view, $user, $now);
        $view['trailReport'] = $this->trails !== null && $view['trail'] !== null
            ? $this->trails->myReport($id, (int)$user['id']) : null;
        return $view;
    }

    /** @return array<string,mixed> */
    public function create(array $organizer, array $input, DateTimeImmutable $now): array
    {
        $club = $this->clubOf($organizer);
        $clean = ActivityValidator::validate($input, $now, true);
        $clean += $this->trail($clean['trailId']);
        $id = $this->activities->insert((int)$club['id'], $clean);
        return $this->details($organizer, $id, $now);
    }

    /** @return array<string,mixed> */
    public function update(array $organizer, int $id, array $input, DateTimeImmutable $now): array
    {
        $current = $this->ownedActivity($organizer, $id);
        if ($current['status'] === 'cancelled') {
            throw AppException::conflict('Cancelled runs cannot be edited.');
        }
        $dateChanged = true;   // an unparsable date is reported by the validator
        try {
            $dateChanged = isset($input['scheduledAt'])
                && (new DateTimeImmutable((string)$input['scheduledAt']))->getTimestamp()
                    !== (new DateTimeImmutable($current['scheduled_at']))->getTimestamp();
        } catch (\Throwable) {
        }
        // The capacity can never drop below the people already registered.
        $clean = ActivityValidator::validate($input, $now, $dateChanged, (int)$current['registered_count']);
        $clean = $this->trail($clean['trailId'], $current) + $clean;
        $this->activities->update($id, $clean);
        return $this->details($organizer, $id, $now);
    }

    /** Registrations and attendance stay in the database as history; the run just stops accepting people. */
    public function cancel(array $organizer, int $id, DateTimeImmutable $now): array
    {
        $current = $this->ownedActivity($organizer, $id);
        if ($current['status'] !== 'cancelled') {
            $this->activities->setStatus($id, 'cancelled');
        }
        return $this->details($organizer, $id, $now);
    }

    /**
     * Organizer dashboard: the club, headline numbers and every run it organises.
     * @return array<string,mixed>
     */
    public function clubOverview(array $organizer, DateTimeImmutable $now): array
    {
        $club = $this->clubOf($organizer);
        $rows = $this->activities->forClub((int)$club['id']);

        $items = [];
        $upcomingRegistrations = $upcomingCapacity = $upcomingRuns = $attended = 0;
        foreach ($rows as $r) {
            $view = $this->present($r, $organizer, $now, null);
            $registered = (int)$r['registered_count'];
            $view['attendance'] = [
                'present' => (int)$r['present_count'],
                'absent' => (int)$r['absent_count'],
                'pending' => max(0, $registered - (int)$r['present_count'] - (int)$r['absent_count']),
            ];
            $items[] = $view;

            $attended += (int)$r['present_count'];
            if ($r['status'] === 'published' && !$view['hasStarted']) {
                $upcomingRuns++;
                $upcomingRegistrations += $registered;
                $upcomingCapacity += (int)$r['capacity'];
            }
        }
        return [
            'club' => ['id' => (int)$club['id'], 'name' => $club['name'], 'description' => (string)$club['description']],
            'stats' => [
                'upcomingRuns' => $upcomingRuns,
                'registrations' => $upcomingRegistrations,
                'attended' => $attended,
                'fillRate' => $upcomingCapacity > 0 ? (int)round($upcomingRegistrations / $upcomingCapacity * 100) : 0,
            ],
            'activities' => $items,
        ];
    }

    /**
     * One activity as the API shows it.
     * @param array<string,mixed> $r row from ActivityRepository
     * @param array<string,mixed>|null $profile runner preferences (null for organizers)
     * @return array<string,mixed>
     */
    public function present(array $r, array $viewer, DateTimeImmutable $now, ?array $profile): array
    {
        $startsAt = new DateTimeImmutable($r['scheduled_at']);
        $registered = (int)$r['registered_count'];
        $capacity = (int)$r['capacity'];
        $isRunner = $viewer['role'] === 'runner';

        $block = RegistrationRules::blockReason(
            $r['status'], $startsAt, $capacity, $registered, (bool)$r['is_registered'], $now
        );
        if (!$isRunner) {
            $block = [403, 'Only runners can register for runs.'];
        }

        $view = [
            'id' => (int)$r['id'],
            'title' => $r['title'],
            'description' => (string)$r['description'],
            'club' => ['id' => (int)$r['club_id'], 'name' => $r['club_name']],
            'startsAt' => $startsAt->setTimezone($now->getTimezone())->format(DATE_ATOM),
            'hasStarted' => $startsAt <= $now,
            'city' => $r['city'],
            'location' => $r['location'],
            'distanceKm' => (float)$r['distance_km'],
            'paceMin' => (int)$r['pace_min_sec_per_km'],
            'paceMax' => (int)$r['pace_max_sec_per_km'],
            'paceLabel' => Pace::format((int)$r['pace_min_sec_per_km']) . '–' . Pace::format((int)$r['pace_max_sec_per_km']),
            'level' => $r['level'],
            'capacity' => $capacity,
            'registered' => $registered,
            'spotsLeft' => max(0, $capacity - $registered),
            'status' => $r['status'],
            'isOwner' => (int)$r['organizer_user_id'] === (int)$viewer['id'],
            'isRegistered' => (bool)$r['is_registered'],
            'canRegister' => $block === null,
            'blockReason' => $block[1] ?? null,
            'match' => null,
            // Assignment 3: TrailSense trail of a trail run (name is a snapshot, so it shows even if TrailSense is down)
            'trail' => $r['trail_id'] === null ? null : [
                'id' => (int)$r['trail_id'], 'name' => (string)$r['trail_name'],
                'url' => $this->trails?->webUrl((int)$r['trail_id']),
            ],
        ];
        if ($profile !== null) {
            $score = MatchScore::score(
                $profile['paceSec'], $profile['level'], $profile['preferredKm'],
                $view['paceMin'], $view['paceMax'], $view['level'], $view['distanceKm']
            );
            $view['match'] = ['score' => $score, 'label' => MatchScore::label($score)];
        }
        return $view;
    }

    /**
     * Assignment 3: checks the chosen TrailSense trail (or keeps the current one).
     * @return array{trailId:?int,trailName:?string}
     */
    private function trail(?int $trailId, ?array $current = null): array
    {
        if ($trailId === null) {
            return ['trailId' => null, 'trailName' => null];
        }
        if ($this->trails === null) {
            throw new AppException('Trail runs are not available on this server.', 503);
        }
        return $this->trails->resolve($trailId, $current);
    }

    /** Keeps only known filters with known values. @return array<string,string> */
    private function cleanFilters(array $q): array
    {
        $out = [];
        $city = $q['city'] ?? null;
        if (is_string($city) && in_array($city, Catalog::CITIES, true)) {
            $out['city'] = $city;
        }
        $allowed = ['level' => Catalog::LEVELS, 'distance' => Catalog::DISTANCE_FILTERS,
                    'pace' => Catalog::PACE_FILTERS, 'date' => Catalog::DATE_FILTERS];
        foreach ($allowed as $key => $values) {
            $v = $q[$key] ?? null;
            if (is_string($v) && in_array($v, $values, true)) {
                $out[$key] = $v;
            }
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private function clubOf(array $organizer): array
    {
        if ($organizer['role'] !== 'organizer') {
            throw AppException::forbidden('Only organizers can manage runs.');
        }
        $club = $this->users->clubOf((int)$organizer['id']);
        if ($club === null) {
            throw AppException::forbidden('Your organizer account has no club yet.');
        }
        return $club;
    }

    /** The activity row, only if it belongs to this organizer's club. @return array<string,mixed> */
    private function ownedActivity(array $organizer, int $id): array
    {
        if ($organizer['role'] !== 'organizer') {
            throw AppException::forbidden('Only organizers can manage runs.');
        }
        $row = $this->activities->find($id, (int)$organizer['id']);
        if ($row === null) {
            throw AppException::notFound('This run does not exist.');
        }
        if ((int)$row['organizer_user_id'] !== (int)$organizer['id']) {
            throw AppException::forbidden('You can only manage runs organised by your own club.');
        }
        return $row;
    }
}
