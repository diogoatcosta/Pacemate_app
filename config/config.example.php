<?php
// Copy to config/config.local.php (git-ignored) and fill in. Environment variables with the same names win.
// Never put real passwords in this example file: it is committed.
return [
    'DB_HOST' => 'localhost',          // FEUP: db.fe.up.pt
    'DB_PORT' => '5432',
    'DB_NAME' => 'pacemate',           // FEUP: your upXXXXXXXXX database
    'DB_SCHEMA' => 'public',           // FEUP: PaceMate
    'DB_USER' => '',
    'DB_PASSWORD' => '',

    // Assignment 3 — integration with TrailSense (docs/INTEGRATION.md §6)
    'TRAILSENSE_API_URL' => 'https://amanesenx.alwaysdata.net/api/v1',   // 'off' switches the integration off
    'TRAILSENSE_API_KEY' => '',        // key A: TrailSense gave it to us (TrailSense PARTNER_KEY_PACEMATE)
    'PARTNER_KEY_TRAILSENSE' => '',    // key B: TrailSense sends it to call our Partner API (≥ 16 chars)
    'APP_PUBLIC_URL' => '',            // e.g. https://gnomo.fe.up.pt/~upXXXXXXXXX/PaceMate/public (links sent to TrailSense)
];
