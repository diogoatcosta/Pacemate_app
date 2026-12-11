<?php
declare(strict_types=1);

namespace PaceMate\Controllers;

use Closure;
use DateTimeImmutable;
use PaceMate\Core\Config;
use PaceMate\Core\Request;
use PaceMate\Core\Result;
use PaceMate\Domain\Pace;
use PaceMate\Repositories\ActivityRepository;

/**
 * Assignment 3 — PaceMate Partner API v1, for other systems (TrailSense). No session: a per-partner API key.
 *   GET api.php?route=/partner/v1/trail-runs[&trail_id=N][&limit=1..50]
 *   Header: Authorization: Bearer <key>   (or X-API-Key: <key>)
 * Errors: {"error": {"status": 4xx, "message": "..."}} — the same shape as the TrailSense API.
 * Only public facts about runs: never participant names or e-mails.
 */
final class PartnerController
{
    /** @param Closure():DateTimeImmutable $clock */
    public function __construct(private readonly ActivityRepository $activities, private readonly Closure $clock) {}

    /** @return array<string,string> partner => key, from PARTNER_KEY_TRAILSENSE (env or config.local.php) */
    public static function keys(): array
    {
        $keys = ['trailsense' => Config::get('PARTNER_KEY_TRAILSENSE', '')];
        return array_filter($keys, fn(string $k) => strlen($k) >= 16);
    }

    public function trailRuns(Request $req): Result
    {
        $partner = $this->partner($req);
        if ($partner instanceof Result) {
            return $partner;
        }
        $q = $req->query;
        $trailId = null;
        if (isset($q['trail_id']) && $q['trail_id'] !== '') {
            if (!is_string($q['trail_id']) || !ctype_digit($q['trail_id']) || (int)$q['trail_id'] < 1) {
                return self::error(400, 'trail_id must be a positive whole number.');
            }
            $trailId = (int)$q['trail_id'];
        }
        $limit = (string)($q['limit'] ?? '10');
        if (!ctype_digit($limit) || (int)$limit < 1 || (int)$limit > 50) {
            return self::error(400, 'limit must be 1–50.');
        }
        $now = ($this->clock)();
        $rows = $this->activities->upcomingTrailRuns($trailId, $now, (int)$limit);
        $data = array_map(fn(array $r) => [
            'id' => (int)$r['id'],
            'title' => $r['title'],
            'club' => ['name' => $r['club_name']],
            'starts_at' => (new DateTimeImmutable($r['scheduled_at']))->format(DATE_ATOM),
            'city' => $r['city'],
            'meeting_point' => $r['location'],
            'distance_km' => (float)$r['distance_km'],
            'pace' => ['min_sec_per_km' => (int)$r['pace_min_sec_per_km'], 'max_sec_per_km' => (int)$r['pace_max_sec_per_km'],
                'label' => Pace::format((int)$r['pace_min_sec_per_km']) . '–' . Pace::format((int)$r['pace_max_sec_per_km'])],
            'level' => $r['level'],
            'capacity' => (int)$r['capacity'],
            'spots_left' => max(0, (int)$r['capacity'] - (int)$r['registered_count']),
            'trail' => ['id' => (int)$r['trail_id'], 'name' => $r['trail_name']],
            'link' => self::publicUrl() . '/index.php?run=' . (int)$r['id'],
        ], $rows);
        return new Result(['api_version' => '1', 'partner' => $partner, 'count' => count($data), 'data' => $data]);
    }

    /** The partner's name, or the error to send back (401 no key, 403 wrong key). */
    private function partner(Request $req): string|Result
    {
        $sent = $req->apiKey();
        if ($sent === '') {
            return self::error(401, 'Missing API key. Send "Authorization: Bearer <key>".');
        }
        foreach (self::keys() as $name => $key) {
            if (hash_equals($key, $sent)) {
                return $name;
            }
        }
        return self::error(403, 'This API key is not valid.');
    }

    private static function error(int $status, string $message): Result
    {
        return new Result(['error' => ['status' => $status, 'message' => $message]], $status);
    }

    /** Public base URL of PaceMate (APP_PUBLIC_URL, else this request's host and folder). */
    public static function publicUrl(): string
    {
        $set = rtrim(Config::get('APP_PUBLIC_URL', ''), '/');
        if ($set !== '') {
            return $set;
        }
        $https = ($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off'
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/api.php'))), '/');
        return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
    }
}
