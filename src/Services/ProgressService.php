<?php
declare(strict_types=1);

namespace PaceMate\Services;

use DateTimeImmutable;
use PaceMate\Core\AppException;
use PaceMate\Domain\Pace;
use PaceMate\Repositories\RegistrationRepository;

/** "My Running": upcoming and past runs plus the basic participation summary (US05, US06). */
final class ProgressService
{
    public const MONTHS_SHOWN = 6;

    public function __construct(private readonly RegistrationRepository $registrations) {}

    /** @return array<string,mixed> */
    public function forRunner(array $user, DateTimeImmutable $now): array
    {
        if ($user['role'] !== 'runner') {
            throw AppException::forbidden('Only runners have a running history.');
        }
        $rows = $this->registrations->historyOf((int)$user['id']);

        $upcoming = $past = [];
        $joined = $attended = $missed = 0;
        foreach ($rows as $r) {
            $startsAt = new DateTimeImmutable($r['scheduled_at']);
            $cancelled = $r['activity_status'] === 'cancelled';
            $base = [
                'id' => (int)$r['id'], 'title' => $r['title'], 'clubName' => $r['club_name'],
                'city' => $r['city'], 'location' => $r['location'],
                'startsAt' => $startsAt->setTimezone($now->getTimezone())->format(DATE_ATOM),
                'distanceKm' => (float)$r['distance_km'],
                'paceLabel' => Pace::format((int)$r['pace_min_sec_per_km']) . '–' . Pace::format((int)$r['pace_max_sec_per_km']),
                'level' => $r['level'],
                // Assignment 3: TrailSense trail of a trail run
                'trail' => $r['trail_id'] === null ? null : ['id' => (int)$r['trail_id'], 'name' => (string)$r['trail_name']],
            ];
            if (!$cancelled) {
                $joined++;
            }
            if ($startsAt > $now) {
                // Cancelled runs stay visible, clearly marked, so the runner is told. They never count as active.
                $upcoming[] = $base + ['status' => $cancelled ? 'cancelled' : 'registered',
                                       'registered' => (int)$r['registered_count'], 'capacity' => (int)$r['capacity']];
            } elseif (!$cancelled) {
                $state = $r['attended'] === null ? 'pending' : ((bool)$r['attended'] ? 'attended' : 'missed');
                $attended += $state === 'attended' ? 1 : 0;
                $missed += $state === 'missed' ? 1 : 0;
                $past[] = $base + ['attendance' => $state];
            }
        }
        usort($upcoming, fn($a, $b) => strcmp($a['startsAt'], $b['startsAt']));

        $monthly = $this->monthlyKm((int)$user['id'], $now);
        return [
            'upcoming' => $upcoming,
            'past' => $past,
            'summary' => [
                'joined' => $joined,
                'attended' => $attended,
                'attendanceRate' => ($attended + $missed) > 0 ? (int)round($attended / ($attended + $missed) * 100) : null,
                'kmThisMonth' => $monthly[count($monthly) - 1]['km'],
                'monthly' => $monthly,
            ],
        ];
    }

    /**
     * Kilometres from runs the runner really attended, per calendar month, oldest first.
     * Derived from saved activity + attendance data, never typed in by hand.
     * @return list<array{month:string,km:float}>
     */
    public function monthlyKm(int $userId, DateTimeImmutable $now): array
    {
        $firstOfThisMonth = $now->modify('first day of this month')->setTime(0, 0);
        $from = $firstOfThisMonth->modify('-' . (self::MONTHS_SHOWN - 1) . ' months');

        $totals = [];
        for ($i = 0; $i < self::MONTHS_SHOWN; $i++) {
            $totals[$from->modify("+$i months")->format('Y-m')] = 0.0;
        }
        foreach ($this->registrations->attendedSince($userId, $from, $now) as $r) {
            $key = (new DateTimeImmutable($r['scheduled_at']))->setTimezone($now->getTimezone())->format('Y-m');
            if (isset($totals[$key])) {
                $totals[$key] += (float)$r['distance_km'];
            }
        }
        $out = [];
        foreach ($totals as $month => $km) {
            $out[] = ['month' => $month, 'km' => round($km, 1)];
        }
        return $out;
    }
}
