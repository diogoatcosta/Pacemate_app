<?php
declare(strict_types=1);

namespace Tests;

use PaceMate\Integrations\TrailSenseClient;

/**
 * Assignment 3: a programmable TrailSense for service tests (no network).
 * Answers with the JSON recorded from the real TrailSense API (tests/fixtures/trailsense-*.json),
 * and can be switched to fail: 'down' (no answer), 'error' (HTTP 500), 'garbage' (HTML), or a fixed status.
 */
final class FakeTrailSense
{
    public string $mode = 'up';
    /** @var list<array{method:string,url:string,headers:array,body:?string}> */
    public array $calls = [];
    /** @var array<int,int> trail id => HTTP status to force for that trail (e.g. 404) */
    public array $trailStatus = [];
    /** Report ids already stored, by external_id (TrailSense is idempotent). */
    private array $stored = [];

    public function client(string $key = 'ts-key-0123456789abc'): TrailSenseClient
    {
        return new TrailSenseClient('https://trailsense.test/api/v1', $key, fn(...$a) => $this->answer(...$a));
    }

    public static function fixture(string $name): array
    {
        return json_decode((string)file_get_contents(__DIR__ . "/../fixtures/trailsense-$name.json"), true);
    }

    /** @return array{0:int,1:string}|null */
    public function answer(string $method, string $url, array $headers, ?string $body, int $timeout): ?array
    {
        $this->calls[] = compact('method', 'url', 'headers', 'body');
        if ($this->mode === 'down') return null;
        if ($this->mode === 'error') return [500, '{"error":{"status":500,"message":"Internal error."}}'];
        if ($this->mode === 'garbage') return [200, '<b>Fatal error</b>'];
        $path = (string)parse_url($url, PHP_URL_PATH);
        if (preg_match('#/trails/(\d+)#', $path, $m) && isset($this->trailStatus[(int)$m[1]])) {
            $st = $this->trailStatus[(int)$m[1]];
            return [$st, json_encode(['error' => ['status' => $st, 'message' => $st === 404 ? 'Trail not found.' : 'Refused.']])];
        }
        if ($method === 'POST' && preg_match('#/trails/(\d+)/reports$#', $path, $m)) {
            $in = json_decode((string)$body, true);
            $replay = isset($this->stored[$in['external_id']]);
            $this->stored[$in['external_id']] ??= count($this->stored) + 100;
            return [$replay ? 200 : 201, json_encode(['data' => ['id' => $this->stored[$in['external_id']], 'source' => 'pacemate',
                'external_id' => $in['external_id'], 'condition' => $in['condition'], 'replayed' => $replay]])];
        }
        if (preg_match('#/trails/(\d+)/conditions$#', $path)) return [200, json_encode(self::fixture('conditions'))];
        if (preg_match('#/trails/(\d+)$#', $path, $m)) {
            $t = self::fixture('trail');
            $t['data']['id'] = (int)$m[1];
            return [200, json_encode($t)];
        }
        if (str_ends_with($path, '/trails')) return [200, json_encode(self::fixture('trails'))];
        return [404, '{"error":{"status":404,"message":"Unknown endpoint."}}'];
    }
}
