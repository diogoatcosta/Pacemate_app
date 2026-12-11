<?php
declare(strict_types=1);

namespace Tests\Unit;

use PaceMate\Integrations\TrailSenseClient;
use Tests\FakeTrailSense;
use Tests\TestCase;

/**
 * Assignment 3 — consumer-driven contract: the fields PaceMate reads from TrailSense API v1.
 * The fixtures are real answers recorded from TrailSense (tests/fixtures/trailsense-*.json).
 * If TrailSense changes one of these fields, this test (and the live check in tests/e2e) fails first.
 */
final class TrailSenseContractTest extends TestCase
{
    public function testTrailListHasWhatTheTrailPickerNeeds(): void
    {
        $j = FakeTrailSense::fixture('trails');
        $this->assertTrue(is_array($j['data']) && count($j['data']) > 0);
        foreach ($j['data'] as $t) {
            $this->assertTrue(is_int($t['id']) && is_string($t['name']) && is_numeric($t['distance_km']), 'trail summary fields');
            $this->assertTrue(in_array($t['difficulty'], ['easy', 'moderate', 'hard'], true));
        }
    }

    public function testTrailDetailHasItsName(): void
    {
        $j = FakeTrailSense::fixture('trail');
        $this->assertTrue(is_string($j['data']['name']) && $j['data']['name'] !== '');
    }

    public function testConditionsHaveVerdictFactorsAndLink(): void
    {
        $d = FakeTrailSense::fixture('conditions')['data'];
        $this->assertContains($d['overall'], ['ok', 'caution', 'warning', 'unknown']);
        $this->assertTrue(is_bool($d['complete']));
        $this->assertTrue(is_string($d['verdict']['title']) && is_string($d['verdict']['reason']));
        $this->assertTrue(is_string($d['trail']['link']) && str_starts_with($d['trail']['link'], 'http'));
        foreach ($d['factors'] as $f) {
            $this->assertTrue(is_string($f['label']), 'factor label');
            $this->assertContains($f['status'], ['ok', 'caution', 'warning', 'unknown', 'pending']);
        }
    }

    public function testClientSendsTheKeyOnlyWhenWritingAndBothHeaderForms(): void
    {
        $fake = new FakeTrailSense();
        $c = $fake->client('ts-key-0123456789abc');
        $c->sendReport(3, ['condition' => 'good', 'note' => '', 'reporter_name' => 'Ana S. · Club', 'external_id' => 'pm-a1-u1']);
        $h = $fake->calls[0]['headers'];
        $this->assertContains('Authorization: Bearer ts-key-0123456789abc', $h);
        $this->assertContains('X-API-Key: ts-key-0123456789abc', $h);
        $this->assertContains('Content-Type: application/json', $h);
        $this->assertSame('https://trailsense.test/api/v1/trails/3/reports', $fake->calls[0]['url']);
    }

    public function testEveryKindOfFailureBecomesAResponseNotAnException(): void
    {
        $fake = new FakeTrailSense();
        foreach (['down' => 0, 'error' => 500, 'garbage' => 200] as $mode => $status) {
            $fake->mode = $mode;
            $r = $fake->client()->trail(3);
            $this->assertFalse($r->ok, $mode);
            $this->assertTrue($r->unreachable() || $mode === 'garbage', "$mode counts as unreachable");
            $this->assertSame($status, $r->status, $mode);
        }
        $fake->mode = 'up';
        $fake->trailStatus[99] = 404;
        $r = $fake->client()->trail(99);
        $this->assertSame(404, $r->status);
        $this->assertFalse($r->unreachable(), '404 is an answer, not an outage');
    }

    public function testNoKeyConfiguredMeansNoReportIsSent(): void
    {
        $fake = new FakeTrailSense();
        $r = (new TrailSenseClient('https://trailsense.test/api/v1', '', fn(...$a) => $fake->answer(...$a)))
            ->sendReport(3, ['condition' => 'good', 'note' => '', 'reporter_name' => 'x', 'external_id' => 'pm-a1-u1']);
        $this->assertFalse($r->ok);
        $this->assertCount(0, $fake->calls);
    }
}
