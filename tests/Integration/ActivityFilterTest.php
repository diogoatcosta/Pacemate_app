<?php
declare(strict_types=1);

namespace Tests\Integration;

use Tests\Env;
use Tests\Fixtures;
use Tests\TestCase;

/** US01 + US02: browsing and filtering, against the real database. */
final class ActivityFilterTest extends TestCase
{
    private Env $env;
    private array $runner;
    private int $club;

    public function setUp(): void
    {
        $this->env = new Env();
        $this->runner = Fixtures::user('Ana Runner');
        $org = Fixtures::user('Sofia Org', 'organizer');
        $this->club = Fixtures::club($org);
    }

    /** @return list<string> titles, in the order the API returns them */
    private function titles(array $query = []): array
    {
        $r = $this->env->activities->discover($this->runner, $query, Fixtures::now());
        return array_column($r['items'], 'title');
    }

    public function testListsOnlyPublishedUpcomingRunsSoonestFirst(): void
    {
        Fixtures::activity($this->club, ['title' => 'Later', 'at' => '2026-11-14 09:00 Europe/Lisbon']);
        Fixtures::activity($this->club, ['title' => 'Sooner', 'at' => '2026-11-11 09:00 Europe/Lisbon']);
        Fixtures::activity($this->club, ['title' => 'Past', 'at' => '2026-11-09 09:00 Europe/Lisbon']);
        Fixtures::activity($this->club, ['title' => 'Cancelled', 'status' => 'cancelled']);
        Fixtures::activity($this->club, ['title' => 'Draft', 'status' => 'draft']);
        $this->assertSame(['Sooner', 'Later'], $this->titles());
    }

    public function testEmptyWhenNothingIsPublished(): void
    {
        $this->assertSame([], $this->titles());
    }

    public function testFilterByCity(): void
    {
        Fixtures::activity($this->club, ['title' => 'In Porto', 'city' => 'Porto']);
        Fixtures::activity($this->club, ['title' => 'In Gaia', 'city' => 'Gaia']);
        $this->assertSame(['In Gaia'], $this->titles(['city' => 'Gaia']));
    }

    public function testFilterByLevel(): void
    {
        Fixtures::activity($this->club, ['title' => 'Easy', 'level' => 'beginner']);
        Fixtures::activity($this->club, ['title' => 'Hard', 'level' => 'advanced']);
        $this->assertSame(['Hard'], $this->titles(['level' => 'advanced']));
    }

    public function testFilterByDistanceBands(): void
    {
        Fixtures::activity($this->club, ['title' => '5k', 'km' => 5.0]);
        Fixtures::activity($this->club, ['title' => '10k', 'km' => 10.0]);
        Fixtures::activity($this->club, ['title' => '14k', 'km' => 14.0]);
        $this->assertSame(['5k'], $this->titles(['distance' => 'short']), 'up to 5 km includes exactly 5');
        $this->assertSame(['10k'], $this->titles(['distance' => 'mid']), '5-10 km excludes 5 and includes 10');
        $this->assertSame(['14k'], $this->titles(['distance' => 'long']));
    }

    public function testFilterByPaceBands(): void
    {
        Fixtures::activity($this->club, ['title' => 'Fast', 'pmin' => 270, 'pmax' => 300]);    // mid 4:45
        Fixtures::activity($this->club, ['title' => 'Steady', 'pmin' => 330, 'pmax' => 390]);  // mid 6:00
        Fixtures::activity($this->club, ['title' => 'Easy', 'pmin' => 390, 'pmax' => 450]);    // mid 7:00
        $this->assertSame(['Fast'], $this->titles(['pace' => 'fast']));
        $this->assertSame(['Steady'], $this->titles(['pace' => 'steady']));
        $this->assertSame(['Easy'], $this->titles(['pace' => 'easy']));
    }

    public function testFilterByDate(): void
    {
        Fixtures::activity($this->club, ['title' => 'This evening', 'at' => '2026-11-10 19:00 Europe/Lisbon']);
        Fixtures::activity($this->club, ['title' => 'Saturday', 'at' => '2026-11-14 09:00 Europe/Lisbon']);
        Fixtures::activity($this->club, ['title' => 'Sunday', 'at' => '2026-11-15 09:00 Europe/Lisbon']);
        Fixtures::activity($this->club, ['title' => 'Next Monday', 'at' => '2026-11-16 19:00 Europe/Lisbon']);
        Fixtures::activity($this->club, ['title' => 'In two weeks', 'at' => '2026-11-24 09:00 Europe/Lisbon']);
        $this->assertSame(['This evening'], $this->titles(['date' => 'today']));
        $this->assertSame(['This evening', 'Saturday', 'Sunday', 'Next Monday'], $this->titles(['date' => 'week']));
        $this->assertSame(['Saturday', 'Sunday'], $this->titles(['date' => 'weekend']));
    }

    public function testFiltersCombine(): void
    {
        Fixtures::activity($this->club, ['title' => 'Match', 'city' => 'Porto', 'level' => 'beginner', 'km' => 5.0]);
        Fixtures::activity($this->club, ['title' => 'Wrong city', 'city' => 'Gaia', 'level' => 'beginner', 'km' => 5.0]);
        Fixtures::activity($this->club, ['title' => 'Wrong level', 'city' => 'Porto', 'level' => 'advanced', 'km' => 5.0]);
        Fixtures::activity($this->club, ['title' => 'Wrong distance', 'city' => 'Porto', 'level' => 'beginner', 'km' => 12.0]);
        $this->assertSame(['Match'], $this->titles(['city' => 'Porto', 'level' => 'beginner', 'distance' => 'short']));
    }

    public function testClearingFiltersRestoresEverything(): void
    {
        Fixtures::activity($this->club, ['title' => 'A', 'city' => 'Porto']);
        Fixtures::activity($this->club, ['title' => 'B', 'city' => 'Gaia']);
        $this->assertCount(1, $this->titles(['city' => 'Gaia']));
        $this->assertCount(2, $this->titles(['city' => '']), 'empty value = no filter');
        $this->assertCount(2, $this->titles([]));
    }

    public function testInvalidFilterValuesAreIgnoredSafely(): void
    {
        Fixtures::activity($this->club, ['title' => 'A']);
        $evil = ['city' => "'; DROP TABLE activities; --", 'level' => ['x'], 'pace' => 'warp', 'date' => '../../etc', 'distance' => 99];
        $this->assertSame(['A'], $this->titles($evil));
        $this->assertSame(1, (int)Fixtures::scalar('SELECT COUNT(*) FROM activities'), 'table still exists');
    }

    public function testCitiesListComesFromUpcomingRuns(): void
    {
        Fixtures::activity($this->club, ['city' => 'Porto']);
        Fixtures::activity($this->club, ['city' => 'Gaia']);
        Fixtures::activity($this->club, ['city' => 'Matosinhos', 'status' => 'cancelled']);
        $r = $this->env->activities->discover($this->runner, [], Fixtures::now());
        $this->assertSame(['Gaia', 'Porto'], $r['cities']);
    }

    public function testAvailablePlacesAreCountedFromActiveRegistrationsOnly(): void
    {
        $id = Fixtures::activity($this->club, ['cap' => 5]);
        Fixtures::register($id, Fixtures::user('One'));
        Fixtures::register($id, Fixtures::user('Two'));
        Fixtures::register($id, Fixtures::user('Gone'), 'cancelled');
        $item = $this->env->activities->discover($this->runner, [], Fixtures::now())['items'][0];
        $this->assertSame(2, $item['registered']);
        $this->assertSame(3, $item['spotsLeft']);
    }

    public function testBestFitSortPutsTheBestMatchFirst(): void
    {
        $this->env->profiles->save($this->runner['id'], ['paceSec' => 360, 'level' => 'intermediate', 'preferredKm' => 8]);
        Fixtures::activity($this->club, ['title' => 'Poor fit', 'at' => '2026-11-11 09:00 Europe/Lisbon', 'level' => 'advanced', 'pmin' => 240, 'pmax' => 270, 'km' => 21.0]);
        Fixtures::activity($this->club, ['title' => 'Great fit', 'at' => '2026-11-13 09:00 Europe/Lisbon']);
        $this->assertSame(['Poor fit', 'Great fit'], $this->titles());
        $this->assertSame(['Great fit', 'Poor fit'], $this->titles(['sort' => 'match']));
    }

    public function testDetailsOfAnUnknownRunAreNotFound(): void
    {
        $this->assertAppError(404, fn() => $this->env->activities->details($this->runner, 99999, Fixtures::now()));
    }

    public function testDraftRunsAreHiddenFromRunners(): void
    {
        $id = Fixtures::activity($this->club, ['status' => 'draft']);
        $this->assertAppError(404, fn() => $this->env->activities->details($this->runner, $id, Fixtures::now()));
    }

    public function testAuthenticatedUsersSeeParticipantNamesOnRunDetails(): void
    {
        $id = Fixtures::activity($this->club);
        Fixtures::register($id, Fixtures::user('Miguel Costa'));
        $view = $this->env->activities->details($this->runner, $id, Fixtures::now());
        $this->assertSame(['Miguel Costa'], $view['going']);
    }
}
