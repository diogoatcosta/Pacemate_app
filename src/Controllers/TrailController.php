<?php
declare(strict_types=1);

namespace PaceMate\Controllers;

use Closure;
use PaceMate\Core\Request;
use PaceMate\Services\ActivityService;
use PaceMate\Services\AuthService;
use PaceMate\Services\TrailService;

/** Assignment 3: the screens' side of the TrailSense integration (session-authenticated, like the rest of the app). */
final class TrailController extends Controller
{
    public function __construct(
        AuthService $auth,
        Closure $clock,
        private readonly ActivityService $activities,
        private readonly TrailService $trails,
    ) {
        parent::__construct($auth, $clock);
    }

    /** GET /trailsense/trails?q= — trail picker in the organizer's run form. */
    public function search(Request $req): array
    {
        $this->user('organizer');
        return $this->trails->search(is_string($req->query['q'] ?? null) ? $req->query['q'] : '');
    }

    /** GET /activities/{id}/conditions — TrailSense risk verdict for an upcoming trail run. */
    public function conditions(Request $req, array $p): array
    {
        $user = $this->user();
        $activity = $this->activities->details($user, $this->id($p), $this->now());
        return ['conditions' => $this->trails->conditions($activity, $this->now())];
    }

    /** POST /activities/{id}/trail-report {condition, note} — send (or re-send) the trail report to TrailSense. */
    public function report(Request $req, array $p): array
    {
        $user = $this->user();
        $activity = $this->activities->details($user, $this->id($p), $this->now());
        $result = $this->trails->report($activity, $user, $req->json, $this->now());
        return $result + ['activity' => $this->activities->details($user, $this->id($p), $this->now())];
    }
}
