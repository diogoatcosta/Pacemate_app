<?php
declare(strict_types=1);

namespace Tests\Unit;

use DateTimeImmutable;
use PaceMate\Domain\TrailRunWindow;
use Tests\TestCase;

/** Assignment 3: the run window sent to TrailSense, the report window, and the privacy-safe reporter name. */
final class TrailRunWindowTest extends TestCase
{
    public function testDurationUsesTheSlowestPacePlusFifteenPercentRoundedUpToFiveMinutes(): void
    {
        // 5.8 km × 450 s/km × 1.15 = 50.03 min → rounded up to 55
        $this->assertSame(55, TrailRunWindow::durationMin(5.8, 450));
        // 10 km × 360 × 1.15 = 69 min → 70
        $this->assertSame(70, TrailRunWindow::durationMin(10, 360));
    }

    public function testDurationStaysInsideTheRangeTrailSenseAccepts(): void
    {
        $this->assertSame(30, TrailRunWindow::durationMin(1, 300), 'short runs: TrailSense minimum is 30');
        $this->assertSame(720, TrailRunWindow::durationMin(100, 900), 'TrailSense maximum is 720');
    }

    public function testWindowIsInTheRunsLocalTime(): void
    {
        $w = TrailRunWindow::for(new DateTimeImmutable('2026-12-13 09:00 Europe/Lisbon'), 5.8, 450);
        $this->assertSame(['date' => '2026-12-13', 'start' => '09:00', 'duration' => 55], $w);
    }

    public function testReportsAreAcceptedFromTheStartUntilSevenDaysLater(): void
    {
        $start = new DateTimeImmutable('2026-12-13 09:00 Europe/Lisbon');
        $this->assertFalse(TrailRunWindow::canReport($start, $start->modify('-1 minute')), 'before the run');
        $this->assertTrue(TrailRunWindow::canReport($start, $start));
        $this->assertTrue(TrailRunWindow::canReport($start, $start->modify('+7 days')));
        $this->assertFalse(TrailRunWindow::canReport($start, $start->modify('+7 days +1 minute')), 'too late to be useful');
    }

    public function testReporterNameNeverSendsTheFullName(): void
    {
        $this->assertSame('Ana S. · Porto Running Community', TrailRunWindow::reporterName('Ana Maria Silva', 'Porto Running Community'));
        $this->assertSame('Ana · Club', TrailRunWindow::reporterName('Ana', 'Club'));
        $this->assertTrue(mb_strlen(TrailRunWindow::reporterName('Ana Silva', str_repeat('x', 200))) <= 100, 'TrailSense limit');
    }
}
