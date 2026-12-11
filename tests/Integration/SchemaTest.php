<?php
declare(strict_types=1);

namespace Tests\Integration;

use PaceMate\Core\Database;
use PDOException;
use Tests\Fixtures;
use Tests\TestCase;

/** The database protects itself: even buggy code cannot store inconsistent data. */
final class SchemaTest extends TestCase
{
    private array $org;
    private array $ana;
    private int $club;

    public function setUp(): void
    {
        $this->org = Fixtures::user('Sofia Org', 'organizer');
        $this->club = Fixtures::club($this->org);
        $this->ana = Fixtures::user('Ana Runner');
    }

    private function assertRejected(callable $code, string $why): void
    {
        try { $code(); } catch (PDOException) { $this->assertTrue(true); return; }
        $this->fail("The database accepted: $why");
    }

    public function testExpectedTablesExist(): void
    {
        $tables = Fixtures::pdo()->query("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' ORDER BY 1")->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame(['activities', 'attendance', 'clubs', 'registrations', 'runner_profiles', 'trail_reports', 'users'], $tables);
    }

    /** Assignment 3: a trail run always has both the TrailSense id and the name snapshot, or neither. */
    public function testTrailIdAndNameGoTogether(): void
    {
        $id = Fixtures::activity($this->club, ['trail_id' => 3, 'trail_name' => 'Trilho do Castelo']);
        $this->assertSame(3, (int)Fixtures::scalar('SELECT trail_id FROM activities WHERE id = :id', ['id' => $id]));
        $this->assertRejected(fn() => Fixtures::pdo()->exec("UPDATE activities SET trail_name = NULL WHERE id = $id"), 'trail id without name');
        $this->assertRejected(fn() => Fixtures::pdo()->exec("UPDATE activities SET trail_id = 0, trail_name = 'x' WHERE id = $id"), 'trail id 0');
    }

    /** Assignment 3: one trail report per person and run; status 'sent' needs sent_at. */
    public function testOneTrailReportPerPersonAndRun(): void
    {
        $id = Fixtures::activity($this->club, ['trail_id' => 3, 'trail_name' => 'Trilho do Castelo']);
        $ins = "INSERT INTO trail_reports (activity_id, user_id, trail_id, condition, external_id) VALUES ($id, {$this->ana['id']}, 3, 'good', ";
        Fixtures::pdo()->exec($ins . "'pm-a$id-u1')");
        $this->assertRejected(fn() => Fixtures::pdo()->exec($ins . "'other-id')"), 'second report by the same runner');
        $this->assertRejected(fn() => Fixtures::pdo()->exec("UPDATE trail_reports SET status = 'sent'"), 'sent without sent_at');
    }

    public function testConfiguredSchemaIsUsedAsSearchPath(): void
    {
        $admin = Fixtures::pdo();
        $schema = 'PaceMate_test_' . bin2hex(random_bytes(5));
        $admin->exec('CREATE SCHEMA "' . $schema . '"');
        $previousSchema = getenv('DB_SCHEMA');
        putenv("DB_SCHEMA=$schema");
        Database::reset();

        try {
            $currentSchema = Database::connect()->query('SELECT current_schema()')->fetchColumn();
            $this->assertSame($schema, $currentSchema);
        } finally {
            if ($previousSchema === false) {
                putenv('DB_SCHEMA');
            } else {
                putenv("DB_SCHEMA=$previousSchema");
            }
            Database::reset();
            $admin->exec('DROP SCHEMA "' . $schema . '" CASCADE');
        }
    }

    public function testEmailIsUniqueIgnoringCase(): void
    {
        Fixtures::user('One', 'runner', 'same@test.local');
        $this->assertRejected(fn() => Fixtures::user('Two', 'runner', 'SAME@test.local'), 'duplicate email');
    }

    public function testRoleMustBeKnown(): void
    {
        $this->assertRejected(fn() => Fixtures::user('X', 'admin'), 'unknown role');
    }

    public function testTwoActiveRegistrationsForTheSameRunnerAreImpossible(): void
    {
        $a = Fixtures::activity($this->club);
        Fixtures::register($a, $this->ana);
        $this->assertRejected(fn() => Fixtures::register($a, $this->ana), 'duplicate active registration');
    }

    public function testCancelledRegistrationsMayRepeat(): void
    {
        $a = Fixtures::activity($this->club);
        Fixtures::register($a, $this->ana, 'cancelled');
        Fixtures::register($a, $this->ana, 'cancelled');
        Fixtures::register($a, $this->ana);
        $this->assertSame(3, (int)Fixtures::scalar('SELECT COUNT(*) FROM registrations'));
    }

    public function testAttendanceIsUniquePerRegistration(): void
    {
        $reg = Fixtures::register(Fixtures::activity($this->club), $this->ana);
        Fixtures::attend($reg, true, $this->org);
        $this->assertRejected(fn() => Fixtures::attend($reg, false, $this->org), 'second attendance row');
    }

    public function testActivityValueRules(): void
    {
        foreach ([['cap' => 0], ['km' => 0], ['pmin' => 400, 'pmax' => 300], ['level' => 'expert'], ['status' => 'weird'], ['pmin' => 60]] as $bad) {
            $this->assertRejected(fn() => Fixtures::activity($this->club, $bad), json_encode($bad));
        }
    }

    public function testForeignKeysAreEnforced(): void
    {
        $this->assertRejected(fn() => Fixtures::activity(99999), 'activity for a missing club');
        $this->assertRejected(fn() => Fixtures::pdo()->exec('INSERT INTO registrations (activity_id, runner_user_id) VALUES (999, 999)'), 'registration for missing rows');
    }

    public function testUsersWithHistoryCannotBeDeleted(): void
    {
        Fixtures::register(Fixtures::activity($this->club), $this->ana);
        $this->assertRejected(fn() => Fixtures::pdo()->exec('DELETE FROM users WHERE id = ' . $this->ana['id']), 'deleting a runner with registrations');
    }

    public function testOneClubPerOrganizer(): void
    {
        $this->assertRejected(fn() => Fixtures::club($this->org, 'Second club'), 'second club for one organizer');
    }
}
