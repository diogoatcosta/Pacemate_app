<?php
declare(strict_types=1);

namespace Tests;

/** A tiny HTTP client with a cookie jar (each instance = one browser), built on PHP streams. */
final class HttpClient
{
    /** @var array<string,string> */
    private array $cookies = [];

    public function __construct(private readonly string $base) {}

    /** @return array{status:int,body:array<string,mixed>,headers:array<string,string>,raw:string} */
    public function request(string $method, string $route, ?array $json = null, ?string $rawBody = null, string $contentType = 'application/json'): array
    {
        $headers = ["Content-Type: $contentType", 'Accept: application/json'];
        if ($this->cookies) {
            $headers[] = 'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies));
        }
        $content = $rawBody ?? ($json !== null ? json_encode($json) : '');
        $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers),
            'content' => $content, 'ignore_errors' => true, 'timeout' => 15]]);
        $raw = (string)@file_get_contents($this->base . '/api.php?route=' . $route, false, $context);

        $status = 0;
        $resp = [];
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m)) $status = (int)$m[1];
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $resp[strtolower(trim($k))] = trim($v);
                if (strtolower(trim($k)) === 'set-cookie' && preg_match('/^([^=]+)=([^;]*)/', trim($v), $c)) $this->cookies[$c[1]] = $c[2];
            }
        }
        return ['status' => $status, 'body' => json_decode($raw, true) ?? [], 'headers' => $resp, 'raw' => $raw];
    }

    public function get(string $route): array { return $this->request('GET', $route); }
    public function post(string $route, array $json = []): array { return $this->request('POST', $route, $json); }
    public function put(string $route, array $json = []): array { return $this->request('PUT', $route, $json); }
    public function patch(string $route, array $json = []): array { return $this->request('PATCH', $route, $json); }
    public function delete(string $route): array { return $this->request('DELETE', $route); }

    public function login(string $email, string $password = 'secret123'): array
    {
        return $this->post('/auth/login', ['email' => $email, 'password' => $password]);
    }
}
