<?php
declare(strict_types=1);
/** Friendly page when the database is unreachable. No internal details are shown. */
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>PaceMate · Unavailable</title><link rel="stylesheet" href="assets/css/app.css"></head>
<body class="plain"><main class="plain__box">
  <h1>We cannot reach the database</h1>
  <p>Check that PostgreSQL is running and that <code>config/config.local.php</code> has the right credentials, then reload.</p>
</main></body></html>
