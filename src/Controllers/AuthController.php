<?php
declare(strict_types=1);

namespace PaceMate\Controllers;

use PaceMate\Core\AppException;
use PaceMate\Core\Request;
use PaceMate\Core\Result;
use PaceMate\Core\Session;

final class AuthController extends Controller
{
    private const MAX_FAILURES = 5;
    private const LOCK_SECONDS = 60;

    /** @return array<string,mixed> */
    public function me(): array
    {
        $id = Session::userId();
        return ['user' => $id === null ? null : $this->auth->userById($id)];
    }

    /** @return array<string,mixed> */
    public function login(Request $req): array
    {
        if ((int)Session::get('locked_until', 0) > time()) {
            throw new AppException('Too many attempts. Try again in a minute.', 429);
        }
        $user = $this->auth->login((string)$req->input('email', ''), (string)$req->input('password', ''));
        if ($user === null) {
            $fails = (int)Session::get('failures', 0) + 1;
            Session::set('failures', $fails >= self::MAX_FAILURES ? 0 : $fails);
            if ($fails >= self::MAX_FAILURES) {
                Session::set('locked_until', time() + self::LOCK_SECONDS);
            }
            // One message for "no such email" and "wrong password": do not reveal which accounts exist.
            throw new AppException('Invalid email or password.', 401);
        }
        Session::login((int)$user['id']);
        return ['user' => $user];
    }

    public function register(Request $req): Result
    {
        $user = $this->auth->register(
            (string)$req->input('name', ''), (string)$req->input('email', ''), (string)$req->input('password', ''),
            (string)$req->input('role', 'runner'), (string)$req->input('clubName', '')
        );
        Session::login((int)$user['id']);
        return new Result(['user' => $user], 201);
    }

    /** @return array<string,mixed> */
    public function logout(): array
    {
        Session::logout();
        return ['ok' => true];
    }
}
