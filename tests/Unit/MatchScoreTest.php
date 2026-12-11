<?php
declare(strict_types=1);

namespace Tests\Unit;

use PaceMate\Domain\MatchScore;
use Tests\TestCase;

/** "Pace fit": 50 points pace + 30 level + 20 distance. */
final class MatchScoreTest extends TestCase
{
    public function testPerfectFitScores100(): void
    {
        $this->assertSame(100, MatchScore::score(360, 'intermediate', 8, 330, 390, 'intermediate', 8.0));
    }

    public function testPaceOutsideTheRangeLosesPoints(): void
    {
        $inside = MatchScore::score(360, 'intermediate', 8, 330, 390, 'intermediate', 8.0);
        $slightlyOff = MatchScore::score(420, 'intermediate', 8, 330, 390, 'intermediate', 8.0); // 30 s slower than range
        $farOff = MatchScore::score(500, 'intermediate', 8, 330, 390, 'intermediate', 8.0);      // 110 s slower
        $this->assertTrue($inside > $slightlyOff && $slightlyOff > $farOff, 'score should fall as the pace gap grows');
        $this->assertSame(100 - 17, $slightlyOff, '30 s gap = 1/3 of 50 points lost');
        $this->assertSame(50, $farOff, 'pace points bottom out at zero');
    }

    public function testLevelDistance(): void
    {
        $this->assertSame(100 - 18, MatchScore::score(360, 'intermediate', 8, 330, 390, 'beginner', 8.0));
        $this->assertSame(100 - 30, MatchScore::score(360, 'beginner', 8, 330, 390, 'advanced', 8.0));
    }

    public function testDistanceLosesUpToTwentyPoints(): void
    {
        $this->assertSame(90, MatchScore::score(360, 'intermediate', 8, 330, 390, 'intermediate', 13.0));
        $this->assertSame(80, MatchScore::score(360, 'intermediate', 8, 330, 390, 'intermediate', 40.0));
    }

    public function testScoreStaysBetween0And100(): void
    {
        $worst = MatchScore::score(900, 'beginner', 3, 240, 270, 'advanced', 42.0);
        $this->assertTrue($worst >= 0 && $worst <= 100);
        $this->assertSame(0, $worst);
    }

    public function testLabels(): void
    {
        $this->assertSame('Great fit', MatchScore::label(80));
        $this->assertSame('Good stretch', MatchScore::label(79));
        $this->assertSame('Good stretch', MatchScore::label(55));
        $this->assertSame('Challenging', MatchScore::label(54));
    }
}
