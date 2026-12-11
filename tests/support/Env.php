<?php
declare(strict_types=1);

namespace Tests;

use PaceMate\Repositories\ActivityRepository;
use PaceMate\Repositories\AttendanceRepository;
use PaceMate\Repositories\ProfileRepository;
use PaceMate\Repositories\RegistrationRepository;
use PaceMate\Repositories\UserRepository;
use PaceMate\Services\ActivityService;
use PaceMate\Services\AttendanceService;
use PaceMate\Services\AuthService;
use PaceMate\Services\ProfileService;
use PaceMate\Services\ProgressService;
use PaceMate\Services\RegistrationService;
use PaceMate\Services\TrailService;
use PaceMate\Repositories\TrailReportRepository;

/** Wires the real services to the test database, the same way src/App.php does. */
final class Env
{
    public ActivityService $activities;
    public RegistrationService $registrations;
    public AttendanceService $attendance;
    public ProgressService $progress;
    public ProfileService $profiles;
    public AuthService $auth;
    public TrailService $trails;
    public FakeTrailSense $trailsense;   // Assignment 3: the fake TrailSense behind $trails

    public function __construct()
    {
        $db = Fixtures::pdo();
        $users = new UserRepository($db);
        $acts = new ActivityRepository($db);
        $regs = new RegistrationRepository($db);
        $this->profiles = new ProfileService(new ProfileRepository($db));
        $this->auth = new AuthService($users);
        $this->trailsense = new FakeTrailSense();
        $this->trails = new TrailService($this->trailsense->client(), $regs, new TrailReportRepository($db));
        $this->activities = new ActivityService($acts, $regs, $users, $this->profiles, $this->trails);
        $this->registrations = new RegistrationService($db, $acts, $regs);
        $this->attendance = new AttendanceService($db, $acts, $regs, new AttendanceRepository($db));
        $this->progress = new ProgressService($regs);
    }
}
