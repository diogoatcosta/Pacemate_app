<?php
declare(strict_types=1);

namespace Tests\Unit;

use DateTimeImmutable;
use PaceMate\Domain\DateRange;
use Tests\TestCase;

/** US02: the Date filter. */
final class DateRangeTest extends TestCase
{
    private DateTimeImmutable $tuesday;

    public function setUp(): void { $this->tuesday = new DateTimeImmutable('2026-11-10 12:00:00'); }

    public function testTodayEndsAtMidnight(): void
    {
        [$from, $to, $weekendOnly] = DateRange::for('today', $this->tuesday);
        $this->assertSame('2026-11-10 12:00', $from->format('Y-m-d H:i'));
        $this->assertSame('2026-11-11 00:00', $to->format('Y-m-d H:i'));
        $this->assertFalse($weekendOnly);
    }

    public function testWeekIsTheNextSevenDays(): void
    {
        [, $to] = DateRange::for('week', $this->tuesday);
        $this->assertSame('2026-11-17 12:00', $to->format('Y-m-d H:i'));
    }

    public function testWeekendWindowOnlyCountsSaturdayAndSunday(): void
    {
        [, $to, $weekendOnly] = DateRange::for('weekend', $this->tuesday);
        $this->assertTrue($weekendOnly);
        $this->assertSame('2026-11-18 12:00', $to->format('Y-m-d H:i'));
    }

    public function testUnknownFilterGivesNoRange(): void
    {
        $this->assertNull(DateRange::for('someday', $this->tuesday));
        $this->assertNull(DateRange::for('', $this->tuesday));
    }
}
