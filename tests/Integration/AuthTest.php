<?php
declare(strict_types=1);

namespace Tests\Integration;

use Tests\Env;
use Tests\Fixtures;
use Tests\TestCase;

/** Accounts: sign up, log in, passwords. */
final class AuthTest extends TestCase
{
    private Env $env;

    public function setUp(): void { $this->env = new Env(); }

    public function testRegisterCreatesARunnerWithAHashedPassword(): void
    {
        $user = $this->env->auth->register('  Ana Silva ', 'Ana@Example.com', 'supersecret');
        $this->assertSame('runner', $user['role']);
        $this->assertSame('Ana Silva', $user['name']);
        $this->assertSame('ana@example.com', $user['email'], 'email is normalised');
        $hash = (string)Fixtures::scalar('SELECT password_hash FROM users WHERE id = :i', ['i' => $user['id']]);
        $this->assertTrue($hash !== 'supersecret' && password_verify('supersecret', $hash), 'bcrypt hash, never plain text');
        $this->assertFalse(isset($user['password_hash']), 'the hash is never returned');
    }

    public function testOrganizerSignupCreatesTheOrganizerAndOwnedClub(): void
    {
        $user = $this->env->auth->register('Morgan', 'm@example.com', 'supersecret', 'organizer', 'River Runners');
        $this->assertSame('organizer', $user['role']);
        $this->assertSame('River Runners', $user['club']['name']);
        $this->assertSame($user['id'], (int)Fixtures::scalar('SELECT organizer_user_id FROM clubs WHERE name = :n', ['n' => 'River Runners']));
    }

    public function testOrganizerSignupRequiresAClubName(): void
    {
        $e = $this->assertAppError(422, fn() => $this->env->auth->register('Morgan', 'm@example.com', 'supersecret', 'organizer'));
        $this->assertTrue(isset($e->fields()['clubName']));
        $this->assertSame(0, (int)Fixtures::scalar('SELECT COUNT(*) FROM users'));
    }

    public function testRegistrationValidation(): void
    {
        $e = $this->assertAppError(422, fn() => $this->env->auth->register('', 'not-an-email', 'short'));
        $this->assertTrue(isset($e->fields()['name'], $e->fields()['email'], $e->fields()['password']));
        $this->assertAppError(422, fn() => $this->env->auth->register('A', 'a@b.pt', str_repeat('x', 73)));
        $this->assertSame(0, (int)Fixtures::scalar('SELECT COUNT(*) FROM users'));
    }

    public function testDuplicateEmailIsRejectedIgnoringCase(): void
    {
        $this->env->auth->register('Ana', 'ana@example.com', 'supersecret');
        $this->assertAppError(409, fn() => $this->env->auth->register('Ana 2', 'ANA@example.com', 'supersecret'));
        $this->assertSame(1, (int)Fixtures::scalar('SELECT COUNT(*) FROM users'));
    }

    public function testLoginWithRightAndWrongCredentials(): void
    {
        $this->env->auth->register('Ana', 'ana@example.com', 'supersecret');
        $this->assertSame('Ana', $this->env->auth->login('ANA@example.com', 'supersecret')['name']);
        $this->assertNull($this->env->auth->login('ana@example.com', 'wrong-password'));
        $this->assertNull($this->env->auth->login('nobody@example.com', 'supersecret'));
    }

    public function testOrganizerLoginIncludesTheClub(): void
    {
        $org = Fixtures::user('Sofia Org', 'organizer', 'sofia@test.local');
        Fixtures::club($org, 'Porto Running Community');
        $user = $this->env->auth->login('sofia@test.local', 'secret123');
        $this->assertSame('Porto Running Community', $user['club']['name']);
    }

    public function testProfilePreferencesAreSavedAndValidated(): void
    {
        $ana = Fixtures::user('Ana Runner');
        $this->assertTrue($this->env->profiles->get($ana['id'])['isDefault']);
        $saved = $this->env->profiles->save($ana['id'], ['paceSec' => 330, 'level' => 'advanced', 'preferredKm' => 10]);
        $this->assertSame(330, $saved['paceSec']);
        $this->assertFalse($saved['isDefault']);
        $this->env->profiles->save($ana['id'], ['paceSec' => 400, 'level' => 'beginner', 'preferredKm' => 5]);
        $this->assertSame(1, (int)Fixtures::scalar('SELECT COUNT(*) FROM runner_profiles'), 'saving again updates, never duplicates');
        $this->assertAppError(422, fn() => $this->env->profiles->save($ana['id'], ['paceSec' => 10, 'level' => 'god', 'preferredKm' => 0]));
    }
}
