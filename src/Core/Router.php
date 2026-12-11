<?php
declare(strict_types=1);

namespace PaceMate\Core;

use Throwable;

/**
 * Minimal router. Routes look like '/activities/{id}/registrations'.
 * Handlers return an array (sent as JSON) and may throw AppException.
 */
final class Router
{
    /** @var list<array{string,string,callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [$method, $regex, $handler];
    }

    /** @return array{int, array<string,mixed>} status and JSON body */
    public function dispatch(Request $request): array
    {
        try {
            // CSRF protection: state-changing requests must be JSON. A <form> on another
            // site cannot send JSON, and the browser would block a cross-site fetch (no CORS).
            if ($request->method !== 'GET' && stripos($request->contentType, 'application/json') === false) {
                throw new AppException('Unsupported request.', 415);
            }

            $pathExists = false;
            foreach ($this->routes as [$method, $regex, $handler]) {
                if (!preg_match($regex, $request->path, $m)) {
                    continue;
                }
                $pathExists = true;
                if ($method !== $request->method) {
                    continue;
                }
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                $result = $handler($request, $params);
                return $result instanceof Result ? [$result->status, $result->body] : [200, $result];
            }
            throw $pathExists ? new AppException('Method not allowed.', 405) : AppException::notFound('Endpoint not found.');
        } catch (AppException $e) {
            if (str_starts_with($request->path, '/partner/')) {   // Partner API error shape (Assignment 3)
                return [$e->status(), ['error' => ['status' => $e->status(), 'message' => $e->getMessage()]]];
            }
            $body = ['message' => $e->getMessage()];
            if ($e->fields()) {
                $body['errors'] = $e->fields();
            }
            return [$e->status(), $body];
        } catch (Throwable $e) {
            error_log((string)$e);   // full detail only in the server log
            $down = str_contains($e->getMessage(), 'Database connection failed');
            return [500, ['message' => $down
                ? 'Cannot connect to the database. Check config/config.local.php.'
                : 'Something went wrong. Please try again.']];
        }
    }
}
