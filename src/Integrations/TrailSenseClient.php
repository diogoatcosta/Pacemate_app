<?php
declare(strict_types=1);

namespace PaceMate\Integrations;

use PaceMate\Core\Config;

/**
 * Assignment 3 — PaceMate consumes the TrailSense API v1 (https://<trailsense>/api/v1):
 *   GET  /trails?q=            trail picker for organizers (public)
 *   GET  /trails/{id}          check that a trail exists + its name (public)
 *   GET  /trails/{id}/conditions?date=&start=&duration=   weather/risk verdict for the run window (public)
 *   POST /trails/{id}/reports  trail condition report after a run (partner key: Authorization: Bearer <key>)
 *
 * Every call returns a TrailSenseResponse and never throws: the callers decide what a failure means for the user.
 * Short timeouts (connect 2 s, total 5 s). GET answers are cached (trails 1 h, conditions 15 min).
 */
final class TrailSenseClient
{
    /** @var callable(string,string,array,?string,int):?array{0:int,1:string} */
    private $transport;

    public function __construct(
        private readonly string $apiUrl,
        private readonly string $apiKey = '',
        ?callable $transport = null,
        private readonly ?string $cacheDir = null,
        private readonly int $timeout = 5,
    ) {
        $this->transport = $transport ?? [self::class, 'http'];
    }

    /** TRAILSENSE_API_URL (default: the live TrailSense; "off" disables) and TRAILSENSE_API_KEY from env or config.local.php. */
    public static function fromConfig(): self
    {
        $url = rtrim(Config::get('TRAILSENSE_API_URL', 'https://amanesenx.alwaysdata.net/api/v1'), '/');
        if ($url === 'off') {
            $url = '';                                   // integration switched off (tests, or a server without network)
        }
        return new self($url, Config::get('TRAILSENSE_API_KEY', ''), null, sys_get_temp_dir() . '/pacemate-trailsense-cache');
    }

    public function enabled(): bool { return $this->apiUrl !== ''; }

    /** Web page of a trail on TrailSense (the API sends links too; this one works even when TrailSense is down). */
    public function trailWebUrl(int $trailId): string
    {
        $web = preg_replace('#/api/v1$#', '', $this->apiUrl);
        return $web . '/index.php?r=trail&id=' . $trailId;
    }

    public function searchTrails(string $q): TrailSenseResponse
    {
        return $this->get('/trails?' . http_build_query(['q' => mb_substr($q, 0, 60)]), 3600);
    }

    public function trail(int $id): TrailSenseResponse
    {
        return $this->get('/trails/' . $id, 3600);
    }

    public function conditions(int $trailId, string $date, string $start, int $durationMin): TrailSenseResponse
    {
        return $this->get('/trails/' . $trailId . '/conditions?'
            . http_build_query(['date' => $date, 'start' => $start, 'duration' => $durationMin]), 900);
    }

    /** @param array{condition:string,note:string,reporter_name:string,external_id:string} $report */
    public function sendReport(int $trailId, array $report): TrailSenseResponse
    {
        if ($this->apiKey === '') {
            return TrailSenseResponse::failed('TrailSense key is not configured on this server.', 0);
        }
        return $this->call('POST', '/trails/' . $trailId . '/reports', json_encode($report, JSON_UNESCAPED_UNICODE));
    }

    private function get(string $path, int $ttl): TrailSenseResponse
    {
        $file = $this->cacheDir ? $this->cacheDir . '/' . md5($this->apiUrl . $path) . '.json' : null;
        if ($file && is_file($file) && filemtime($file) > time() - $ttl) {
            $cached = json_decode((string)@file_get_contents($file), true);
            if (is_array($cached)) {
                return new TrailSenseResponse(true, 200, $cached, '', true);
            }
        }
        $r = $this->call('GET', $path);
        if ($r->ok && $file) {
            @mkdir(dirname($file), 0775, true);
            @file_put_contents($file, json_encode($r->data), LOCK_EX);
        }
        return $r;
    }

    private function call(string $method, string $path, ?string $body = null): TrailSenseResponse
    {
        if (!$this->enabled()) {
            return TrailSenseResponse::failed('TrailSense is not configured on this server.', 0);
        }
        $headers = ['Accept: application/json', 'User-Agent: PaceMate/1 (+partner integration)'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($this->apiKey !== '') {
            // Both forms: some Apache/PHP setups drop the Authorization header.
            $headers[] = 'Authorization: Bearer ' . $this->apiKey;
            $headers[] = 'X-API-Key: ' . $this->apiKey;
        }
        $answer = ($this->transport)($method, $this->apiUrl . $path, $headers, $body, $this->timeout);
        if ($answer === null) {
            error_log("[PaceMate] TrailSense did not answer: $method $path");
            return TrailSenseResponse::failed('TrailSense did not answer in time.', 0);
        }
        [$status, $raw] = $answer;
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            error_log("[PaceMate] TrailSense sent something that is not JSON ($status): $method $path");
            return TrailSenseResponse::failed('TrailSense sent an answer PaceMate cannot read.', $status);
        }
        if ($status < 200 || $status >= 300) {
            $msg = is_string($json['error']['message'] ?? null) ? $json['error']['message'] : 'TrailSense refused the request.';
            return new TrailSenseResponse(false, $status, $json, $msg);
        }
        return new TrailSenseResponse(true, $status, $json);
    }

    /** @return array{0:int,1:string}|null */
    public static function http(string $method, string $url, array $headers, ?string $body, int $timeout): ?array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => min(2, $timeout), CURLOPT_FOLLOWLOCATION => false,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $raw === false ? null : [$status, (string)$raw];
    }
}
