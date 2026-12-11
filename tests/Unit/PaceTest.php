<?php
declare(strict_types=1);

namespace Tests\Unit;

use PaceMate\Domain\Pace;
use Tests\TestCase;

/** Pace is stored in seconds per km and typed as m:ss. */
final class PaceTest extends TestCase
{
    public function testFormatsSecondsAsMinutesAndSeconds(): void
    {
        $this->assertSame('5:45', Pace::format(345));
        $this->assertSame('6:00', Pace::format(360));
        $this->assertSame('4:05', Pace::format(245));
    }

    public function testParsesValidText(): void
    {
        $this->assertSame(345, Pace::parse('5:45'));
        $this->assertSame(345, Pace::parse(' 5:45 '));
        $this->assertSame(360, Pace::parse(360), 'plain seconds are accepted');
    }

    public function testRejectsInvalidPaces(): void
    {
        foreach (['abc', '5:75', '5.45', '', '1:00', '16:00', 50, null, [], '5:6'] as $bad) {
            $this->assertNull(Pace::parse($bad), 'should reject ' . json_encode($bad));
        }
    }
}
