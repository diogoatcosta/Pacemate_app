<?php
declare(strict_types=1);

namespace Tests\Unit;

use DateTimeImmutable;
use PaceMate\Core\AppException;
use PaceMate\Services\ActivityValidator;
use Tests\TestCase;

/** US07 / US08 / US11: server-side validation of the activity form. */
final class ActivityValidatorTest extends TestCase
{
    private DateTimeImmutable $now;

    public function setUp(): void { $this->now = new DateTimeImmutable('2026-11-10 12:00:00'); }

    private function valid(array $override = []): array
    {
        return $override + [
            'title' => 'Sunset Run', 'description' => 'Easy', 'scheduledAt' => '2026-11-12T18:30:00+00:00', 'city' => 'Porto',
            'location' => 'Park gate', 'distanceKm' => 7.5, 'paceMin' => '5:45', 'paceMax' => '6:15', 'level' => 'beginner', 'capacity' => 20,
        ];
    }

    private function errorsOf(array $input, bool $future = true, int $min = 0): array
    {
        try {
            ActivityValidator::validate($input, $this->now, $future, $min);
        } catch (AppException $e) {
            $this->assertSame(422, $e->status());
            return $e->fields();
        }
        return [];
    }

    public function testValidInputIsCleaned(): void
    {
        $clean = ActivityValidator::validate($this->valid(['title' => '  Sunset Run  ', 'capacity' => '20']), $this->now, true);
        $this->assertSame('Sunset Run', $clean['title']);
        $this->assertSame(345, $clean['paceMin']);
        $this->assertSame(375, $clean['paceMax']);
        $this->assertSame(20, $clean['capacity']);
        $this->assertSame(7.5, $clean['distanceKm']);
    }

    public function testEveryRequiredFieldIsChecked(): void
    {
        $errors = $this->errorsOf([]);
        foreach (['title', 'scheduledAt', 'city', 'location', 'distanceKm', 'paceMin', 'paceMax', 'level', 'capacity'] as $field) {
            $this->assertTrue(isset($errors[$field]), "missing error for $field");
        }
    }

    public function testDistanceMustBePositive(): void
    {
        foreach ([0, -3, '0', 'abc', 101] as $bad) {
            $this->assertTrue(isset($this->errorsOf($this->valid(['distanceKm' => $bad]))['distanceKm']), 'distance ' . json_encode($bad));
        }
    }

    public function testCapacityMustBeAPositiveWholeNumber(): void
    {
        foreach ([0, -1, 2.5, 'ten', '', 1001, null] as $bad) {
            $this->assertTrue(isset($this->errorsOf($this->valid(['capacity' => $bad]))['capacity']), 'capacity ' . json_encode($bad));
        }
        $this->assertSame([], $this->errorsOf($this->valid(['capacity' => 1])));
    }

    public function testDateMustBeValidAndInTheFuture(): void
    {
        $this->assertTrue(isset($this->errorsOf($this->valid(['scheduledAt' => 'not a date']))['scheduledAt']));
        $this->assertTrue(isset($this->errorsOf($this->valid(['scheduledAt' => '2026-11-09T10:00:00+00:00']))['scheduledAt']), 'past date');
        $this->assertSame([], $this->errorsOf($this->valid(['scheduledAt' => '2026-11-09T10:00:00+00:00']), future: false), 'edits may keep an old date');
    }

    public function testPaceFormatAndOrder(): void
    {
        $this->assertTrue(isset($this->errorsOf($this->valid(['paceMin' => '5.45']))['paceMin']));
        $this->assertTrue(isset($this->errorsOf($this->valid(['paceMax' => '9:99']))['paceMax']));
        $this->assertTrue(isset($this->errorsOf($this->valid(['paceMin' => '7:00', 'paceMax' => '6:00']))['paceMin']), 'fastest slower than slowest');
        $this->assertSame([], $this->errorsOf($this->valid(['paceMin' => '6:00', 'paceMax' => '6:00'])), 'equal paces are fine');
    }

    public function testLevelAndCityMustBeKnownValues(): void
    {
        $this->assertTrue(isset($this->errorsOf($this->valid(['level' => 'expert']))['level']));
        $this->assertTrue(isset($this->errorsOf($this->valid(['city' => 'Atlantis']))['city']));
    }

    public function testCapacityCannotDropBelowRegisteredRunners(): void
    {
        $errors = $this->errorsOf($this->valid(['capacity' => 4]), min: 6);
        $this->assertStringContains('6 runners already registered', $errors['capacity']);
        $this->assertSame([], $this->errorsOf($this->valid(['capacity' => 6]), min: 6));
    }

    public function testTooLongTextIsRejected(): void
    {
        $this->assertTrue(isset($this->errorsOf($this->valid(['title' => str_repeat('a', 151)]))['title']));
        $this->assertTrue(isset($this->errorsOf($this->valid(['description' => str_repeat('a', 1001)]))['description']));
    }
}
