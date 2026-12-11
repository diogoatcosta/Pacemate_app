<?php
declare(strict_types=1);

namespace PaceMate\Controllers;

use Closure;
use PaceMate\Core\Request;
use PaceMate\Services\ActivityService;
use PaceMate\Services\AuthService;
use PaceMate\Services\RegistrationService;

/** What every logged-in user can do with activities: browse, open, join, leave. */
final class ActivityController extends Controller
{
    public function __construct(
        AuthService $auth,
        Closure $clock,
        private readonly ActivityService $activities,
        private readonly RegistrationService $registrations,
    ) {
        parent::__construct($auth, $clock);
    }

    /** @return array<string,mixed> */
    public function index(Request $req): array
    {
        return $this->activities->discover($this->user(), $req->query, $this->now());
    }

    /** @param array<string,string> $p @return array<string,mixed> */
    public function show(Request $req, array $p): array
    {
        return ['activity' => $this->activities->details($this->user(), $this->id($p), $this->now())];
    }

    /** @param array<string,string> $p @return array<string,mixed> */
    public function register(Request $req, array $p): array
    {
        $user = $this->user('runner');
        $this->registrations->register($user, $this->id($p), $this->now());
        return ['activity' => $this->activities->details($user, $this->id($p), $this->now())];
    }

    /** @param array<string,string> $p @return array<string,mixed> */
    public function cancelRegistration(Request $req, array $p): array
    {
        $user = $this->user('runner');
        $this->registrations->cancel($user, $this->id($p), $this->now());
        return ['activity' => $this->activities->details($user, $this->id($p), $this->now())];
    }
}
