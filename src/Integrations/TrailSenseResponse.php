<?php
declare(strict_types=1);

namespace PaceMate\Integrations;

/** Result of one TrailSense call. status 0 = no answer (timeout, network, not configured). */
final class TrailSenseResponse
{
    /** @param array<string,mixed> $data decoded JSON body */
    public function __construct(
        public readonly bool $ok,
        public readonly int $status,
        public readonly array $data = [],
        public readonly string $message = '',
        public readonly bool $fromCache = false,
    ) {}

    public static function failed(string $message, int $status): self
    {
        return new self(false, $status, [], $message);
    }

    /** TrailSense could not be reached or broke (as opposed to answering "no" with a 4xx). */
    public function unreachable(): bool
    {
        return !$this->ok && ($this->status === 0 || $this->status >= 500);
    }
}
