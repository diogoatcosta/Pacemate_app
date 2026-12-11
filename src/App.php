<?php
declare(strict_types=1);

namespace PaceMate;

use Closure;
use DateTimeImmutable;
use PaceMate\Controllers\ActivityController;
use PaceMate\Controllers\AuthController;
use PaceMate\Controllers\OrganizerController;
use PaceMate\Controllers\PartnerController;
use PaceMate\Controllers\TrailController;
use PaceMate\Integrations\TrailSenseClient;
use PaceMate\Controllers\RunnerController;
use PaceMate\Core\Router;
use PaceMate\Repositories\ActivityRepository;
use PaceMate\Repositories\AttendanceRepository;
use PaceMate\Repositories\ProfileRepository;
use PaceMate\Repositories\RegistrationRepository;
use PaceMate\Repositories\TrailReportRepository;
use PaceMate\Repositories\UserRepository;
use PaceMate\Services\ActivityService;
use PaceMate\Services\AttendanceService;
use PaceMate\Services\AuthService;
use PaceMate\Services\ProfileService;
use PaceMate\Services\ProgressService;
use PaceMate\Services\RegistrationService;
use PaceMate\Services\TrailService;
use PDO;

/** Composition root: builds the layers and declares every API route in one readable place. */
final class App
{
    /**
     * @param (Closure():DateTimeImmutable)|null $clock
     * @param TrailSenseClient|null $trailsense injected by tests (fake TrailSense); default from config
     */
    public static function router(PDO $db, ?Closure $clock = null, ?TrailSenseClient $trailsense = null): Router
    {
        $clock ??= static fn() => new DateTimeImmutable('now');
        $trailsense ??= TrailSenseClient::fromConfig();

        // Repositories (SQL) -> Services (business rules) -> Controllers (HTTP)
        $users = new UserRepository($db);
        $activitiesRepo = new ActivityRepository($db);
        $registrationsRepo = new RegistrationRepository($db);
        $attendanceRepo = new AttendanceRepository($db);
        $profilesRepo = new ProfileRepository($db);

        $auth = new AuthService($users);
        $profiles = new ProfileService($profilesRepo);
        $trails = new TrailService($trailsense, $registrationsRepo, new TrailReportRepository($db));
        $activities = new ActivityService($activitiesRepo, $registrationsRepo, $users, $profiles, $trails);
        $registrations = new RegistrationService($db, $activitiesRepo, $registrationsRepo);
        $attendance = new AttendanceService($db, $activitiesRepo, $registrationsRepo, $attendanceRepo);
        $progress = new ProgressService($registrationsRepo);

        $authC = new AuthController($auth, $clock);
        $activityC = new ActivityController($auth, $clock, $activities, $registrations);
        $runnerC = new RunnerController($auth, $clock, $progress, $profiles);
        $organizerC = new OrganizerController($auth, $clock, $activities, $attendance);
        $trailC = new TrailController($auth, $clock, $activities, $trails);
        $partnerC = new PartnerController($activitiesRepo, $clock);

        $r = new Router();
        // Authentication
        $r->add('GET', '/auth/me', [$authC, 'me']);
        $r->add('POST', '/auth/login', [$authC, 'login']);
        $r->add('POST', '/auth/register', [$authC, 'register']);
        $r->add('POST', '/auth/logout', [$authC, 'logout']);
        // Activities (any logged-in user)
        $r->add('GET', '/activities', [$activityC, 'index']);
        $r->add('GET', '/activities/{id}', [$activityC, 'show']);
        // Runner
        $r->add('POST', '/activities/{id}/registrations', [$activityC, 'register']);
        $r->add('DELETE', '/activities/{id}/registrations/me', [$activityC, 'cancelRegistration']);
        $r->add('GET', '/me/running', [$runnerC, 'running']);
        $r->add('GET', '/me/profile', [$runnerC, 'profile']);
        $r->add('PUT', '/me/profile', [$runnerC, 'saveProfile']);
        // Organizer
        $r->add('GET', '/organizer/club', [$organizerC, 'club']);
        $r->add('POST', '/activities', [$organizerC, 'create']);
        $r->add('PATCH', '/activities/{id}', [$organizerC, 'update']);
        $r->add('POST', '/activities/{id}/cancel', [$organizerC, 'cancel']);
        $r->add('GET', '/activities/{id}/participants', [$organizerC, 'participants']);
        $r->add('PUT', '/activities/{id}/attendance', [$organizerC, 'recordAttendance']);
        $r->add('DELETE', '/activities/{id}/participants/{userId}', [$organizerC, 'removeParticipant']);
        // Assignment 3 — integration with TrailSense (screens, session login)
        $r->add('GET', '/trailsense/trails', [$trailC, 'search']);
        $r->add('GET', '/activities/{id}/conditions', [$trailC, 'conditions']);
        $r->add('POST', '/activities/{id}/trail-report', [$trailC, 'report']);
        // Assignment 3 — Partner API v1 for other systems (API key, no session)
        $r->add('GET', '/partner/v1/trail-runs', [$partnerC, 'trailRuns']);
        return $r;
    }
}
