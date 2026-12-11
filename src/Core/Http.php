<?php
declare(strict_types=1);

namespace PaceMate\Core;

final class Http
{
    /** Headers for every page and API answer. The CSP only allows our own files: no third-party scripts. */
    public static function securityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; "
            . "script-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
    }
}
