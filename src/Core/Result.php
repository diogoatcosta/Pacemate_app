<?php
declare(strict_types=1);

namespace PaceMate\Core;

/** Lets a controller answer with a status other than 200 (for example 201 Created). */
final class Result
{
    /** @param array<string,mixed> $body */
    public function __construct(public readonly array $body, public readonly int $status = 200) {}
}
