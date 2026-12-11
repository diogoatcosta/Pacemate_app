<?php
declare(strict_types=1);
/**
 * App shell. Only markup: no SQL here. $user comes from public/index.php.
 * The screens themselves are drawn by assets/js/ (one module per screen).
 */
$boot = json_encode(['user' => $user], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#C8401F">
  <title>PaceMate</title>
  <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="assets/css/app.css">
  <link rel="stylesheet" href="assets/css/redesign.css">
</head>
<body>
<div class="app" id="app" data-role="<?= htmlspecialchars($user['role'], ENT_QUOTES) ?>">
  <header class="topbar">
    <div class="brand"><span class="brand__logo" aria-hidden="true">P</span><span class="brand__name">Pace<strong>Mate</strong></span></div>
    <button class="icon-btn" id="helpBtn" type="button" aria-label="Help and pace fit guide"><span aria-hidden="true">i</span></button>
  </header>

  <main class="views" id="views" tabindex="-1">
    <section class="view" id="view-discover" aria-label="Discover"></section>
    <section class="view" id="view-running" aria-label="My Running"></section>
    <section class="view" id="view-club" aria-label="My Club"></section>
    <section class="view" id="view-profile" aria-label="Profile"></section>
  </main>

  <nav class="nav" id="nav" aria-label="Main"></nav>

  <div class="backdrop" id="backdrop" hidden></div>
  <div class="sheet" id="sheet" role="dialog" aria-modal="true" aria-hidden="true" hidden>
    <div class="sheet__grab" aria-hidden="true"></div>
    <div class="sheet__body" id="sheetBody"></div>
  </div>
  <div class="toasts" id="toasts" aria-live="polite"></div>
</div>

<script type="application/json" id="boot-data"><?= $boot ?></script>
<script type="module" src="assets/js/main.js"></script>
</body>
</html>
