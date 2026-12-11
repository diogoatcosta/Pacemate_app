<?php
declare(strict_types=1);

namespace PaceMate\Core;

use RuntimeException;

/**
 * An error the user can understand (validation, permission, conflict...).
 * Carries the HTTP status so controllers/router can turn it into a clean JSON answer.
 */
final class AppException extends RuntimeException
{
    /** @param array<string,string> $fields field => message, for form validation */
    public function __construct(
        string $message,
        private readonly int $status = 400,
        private readonly array $fields = [],
    ) {
        parent::__construct($message);
    }

    public function status(): int { return $this->status; }

    /** @return array<string,string> */
    public function fields(): array { return $this->fields; }

    public static function validation(array $fields): self
    {
        return new self((string)reset($fields), 422, $fields);
    }
    public static function unauthorized(string $m = 'Please log in to continue.'): self { return new self($m, 401); }
    public static function forbidden(string $m = 'You are not allowed to do this.'): self { return new self($m, 403); }
    public static function notFound(string $m = 'Not found.'): self { return new self($m, 404); }
    public static function conflict(string $m): self { return new self($m, 409); }
}
