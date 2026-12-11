<?php
declare(strict_types=1);

namespace PaceMate\Controllers;

use Closure;
use PaceMate\Core\Request;
use PaceMate\Services\AuthService;
use PaceMate\Services\ProfileService;
use PaceMate\Services\ProgressService;

/** The runner's own pages: My Running and the Pace fit preferences. */
final class RunnerController extends Controller
{
    public function __construct(
        AuthService $auth,
        Closure $clock,
        private readonly ProgressService $progress,
        private readonly ProfileService $profiles,
    ) {
        parent::__construct($auth, $clock);
    }

    /** @return array<string,mixed> */
    public function running(): array
    {
        return $this->progress->forRunner($this->user('runner'), $this->now());
    }

    /** @return array<string,mixed> */
    public function profile(): array
    {
        return ['profile' => $this->profiles->get((int)$this->user('runner')['id'])];
    }

    /** @return array<string,mixed> */
    public function saveProfile(Request $req): array
    {
        return ['profile' => $this->profiles->save((int)$this->user('runner')['id'], $req->json)];
    }
}
