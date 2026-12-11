<?php
declare(strict_types=1);

namespace Tests;

use Throwable;

final class AssertionFailed extends \RuntimeException {}

/** A tiny assertion toolkit, so the suite needs no Composer or PHPUnit install. */
abstract class TestCase
{
    public function setUp(): void {}

    protected function fail(string $message): never { throw new AssertionFailed($message); }

    protected function assertTrue(mixed $actual, string $message = ''): void
    {
        if ($actual !== true) $this->fail($message ?: 'Expected true, got ' . var_export($actual, true));
    }
    protected function assertFalse(mixed $actual, string $message = ''): void
    {
        if ($actual !== false) $this->fail($message ?: 'Expected false, got ' . var_export($actual, true));
    }
    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            $this->fail(($message ? "$message: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }
    protected function assertNull(mixed $actual, string $message = ''): void { $this->assertSame(null, $actual, $message); }
    protected function assertCount(int $n, array $items, string $message = ''): void
    {
        $this->assertSame($n, count($items), $message ?: 'item count');
    }
    protected function assertContains(mixed $needle, array $haystack, string $message = ''): void
    {
        if (!in_array($needle, $haystack, true)) $this->fail($message ?: var_export($needle, true) . ' not found in ' . json_encode($haystack));
    }
    protected function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        if (!str_contains($haystack, $needle)) $this->fail($message ?: "'$needle' not found in '$haystack'");
    }

    /** The code must throw an AppException with this HTTP status. Returns the exception for further checks. */
    protected function assertAppError(int $status, callable $code, string $message = ''): \PaceMate\Core\AppException
    {
        try {
            $code();
        } catch (\PaceMate\Core\AppException $e) {
            $this->assertSame($status, $e->status(), ($message ?: 'status') . " (message: {$e->getMessage()})");
            return $e;
        } catch (Throwable $e) {
            $this->fail('Expected AppException but got ' . get_class($e) . ': ' . $e->getMessage());
        }
        $this->fail($message ?: "Expected an AppException with status $status, nothing was thrown");
    }
}
