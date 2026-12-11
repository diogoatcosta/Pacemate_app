<?php
declare(strict_types=1);

namespace PaceMate\Core;

/** Thin wrapper over the PHP request, so controllers and tests do not touch superglobals. */
final class Request
{
    /** @param array<string,mixed> $query @param array<string,mixed> $json */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $json = [],
        public readonly string $contentType = 'application/json',
        /** @var array<string,string> request headers the app reads (lower-case names) */
        public readonly array $headers = [],
    ) {}

    /** Assignment 3: partner API key from "Authorization: Bearer <key>" or "X-API-Key: <key>". */
    public function apiKey(): string
    {
        if (preg_match('/^Bearer\s+(\S+)$/i', trim($this->headers['authorization'] ?? ''), $m)) {
            return $m[1];
        }
        return trim($this->headers['x-api-key'] ?? '');
    }

    /** Path comes from ?route=/activities/5 so it works on any Apache setup (no rewrite rules needed). */
    public static function fromGlobals(): self
    {
        $raw = file_get_contents('php://input') ?: '';
        $decoded = json_decode($raw, true);
        $query = $_GET;
        $route = '/' . trim((string)($query['route'] ?? '/'), '/');
        unset($query['route']);

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $route,
            $query,
            is_array($decoded) ? $decoded : [],
            (string)($_SERVER['CONTENT_TYPE'] ?? ''),
            [
                'authorization' => (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''),
                'x-api-key' => (string)($_SERVER['HTTP_X_API_KEY'] ?? ''),
            ],
        );
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->json[$key] ?? $default;
    }
}
