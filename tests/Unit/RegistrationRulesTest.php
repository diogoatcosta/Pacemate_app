<?php
declare(strict_types=1);

namespace Tests\Unit;

use DateTimeImmutable;
use PaceMate\Domain\RegistrationRules;
use Tests\TestCase;

/** US04: when can a runner join? */
final class RegistrationRulesTest extends TestCase
{
    private function check(string $status = 'published', string $start = '+2 days', int $cap = 10, int $reg = 3, bool $already = false): ?array
    {
        $now = new DateTimeImmutable('2026-11-10 12:00:00');
        return RegistrationRules::blockReason($status, $now->modify($start), $cap, $reg, $already, $now);
    }

    public function testOpenRunWithPlacesCanBeJoined(): void
    {
        $this->assertNull($this->check());
    }

    public function testLastPlaceCanStillBeTaken(): void
    {
        $this->assertNull($this->check(cap: 10, reg: 9));
    }

    public function testFullRunIsRejected(): void
    {
        $this->assertSame([409, 'This run is full.'], $this->check(cap: 10, reg: 10));
        $this->assertSame(409, $this->check(cap: 10, reg: 11)[0], 'over capacity is also blocked');
    }

    public function testCancelledRunIsRejected(): void
    {
        $this->assertSame([409, 'This run was cancelled.'], $this->check(status: 'cancelled'));
    }

    public function testDraftRunIsRejected(): void
    {
        $this->assertSame(409, $this->check(status: 'draft')[0]);
    }

    public function testRunThatAlreadyStartedIsRejected(): void
    {
        $this->assertSame([409, 'This run has already started.'], $this->check(start: '-1 minute'));
        $this->assertSame(409, $this->check(start: '+0 seconds')[0], 'starting exactly now counts as started');
    }

    public function testDuplicateRegistrationIsRejected(): void
    {
        $this->assertSame([409, 'You are already registered.'], $this->check(already: true));
    }
}
